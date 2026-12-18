<?php

namespace App\Services\Mcp;

use App\Models\User;

/**
 * Minimal MCP server (JSON-RPC 2.0, Streamable HTTP with plain JSON responses), no extra package so the cPanel
 * server needs only `git pull`. Methods: initialize, ping, tools/list, tools/call; notifications get no reply.
 */
class McpServer
{
    public const PROTOCOLS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    public function __construct(private readonly User $user) {}

    /** @return array<string, mixed>|null the JSON-RPC response, or null for a notification */
    public function handle(mixed $message): ?array
    {
        if (! is_array($message) || array_is_list($message) || ($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($message['method'] ?? null)) {
            return self::error(null, -32600, 'Invalid request.');
        }
        $hasId = array_key_exists('id', $message);
        $id = $message['id'] ?? null;
        if ($hasId && ! is_string($id) && ! is_int($id)) {
            return self::error(null, -32600, 'Invalid request id.');
        }
        if (! $hasId) {
            return null; // notifications/initialized, notifications/cancelled, ...
        }
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        return match ($message['method']) {
            'initialize' => self::result($id, [
                'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::PROTOCOLS, true) ? $params['protocolVersion'] : self::PROTOCOLS[0],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => config('ambition.brand').' client account', 'version' => '1.0.0'],
                'instructions' => 'Read-only access to the signed-in '.config('ambition.brand').' client account: services, domains, invoices, orders, tickets and wallet. Payments, orders and changes are made in the client area, not here.',
            ]),
            'ping' => self::result($id, new \stdClass),
            'tools/list' => self::result($id, ['tools' => ClientTools::definitions()]),
            'tools/call' => $this->call($id, $params),
            default => self::error($id, -32601, 'Method not found.'),
        };
    }

    private function call(string|int $id, array $params): array
    {
        $name = $params['name'] ?? null;
        $args = $params['arguments'] ?? [];
        if (! is_string($name) || ! ClientTools::exists($name)) {
            return self::error($id, -32602, 'Unknown tool.');
        }
        if (! is_array($args)) {
            return self::error($id, -32602, 'Arguments must be an object.');
        }
        try {
            $data = (new ClientTools($this->user))->call($name, $args);

            return self::result($id, [
                'content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)]],
                'structuredContent' => $data,
                'isError' => false,
            ]);
        } catch (ToolError $e) {
            return self::result($id, ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true]);
        } catch (\Throwable $e) {
            report($e);

            return self::result($id, ['content' => [['type' => 'text', 'text' => 'Something went wrong on our side. Please try again later.']], 'isError' => true]);
        }
    }

    public static function result(string|int $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    public static function error(string|int|null $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
