<?php

namespace App\Http\Controllers;

use App\Services\Mcp\McpServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** POST /mcp: one JSON-RPC message per request (AuthenticateMcp has checked the switch and the token). */
class McpController extends Controller
{
    public function handle(Request $request): JsonResponse|Response
    {
        if (strlen((string) $request->getContent()) > 65536) {
            return response()->json(McpServer::error(null, -32600, 'Request too large.'), 413);
        }
        $message = json_decode((string) $request->getContent(), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return response()->json(McpServer::error(null, -32700, 'Parse error.'), 400);
        }
        $reply = (new McpServer($request->user()))->handle($message);

        return $reply === null
            ? response('', 202)
            : response()->json($reply, 200, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** No server-to-client stream: GET / DELETE are not offered (MCP Streamable HTTP allows 405). */
    public function notAllowed(): Response
    {
        return response('', 405, ['Allow' => 'POST']);
    }
}
