<?php

namespace App\Services\Dns\Drivers;

use App\Models\DnsProvider;
use App\Services\Dns\DnsDriver;
use App\Services\Dns\DnsException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * WHM / cPanel DNS-Only Zone Editor (WHM API 1 on port 2087).
 *
 * Uses `adddns`, `dumpzone`, `addzonerecord`, `removezonerecord`, and `killdns` so client domains NEVER get added as
 * cPanel accounts or addon domains — zones live strictly in WHM's Zone Manager under the configured nameservers.
 */
class WhmDnsDriver implements DnsDriver
{
    private const MANAGED_TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA', 'NS'];

    public function __construct(private readonly DnsProvider $provider) {}

    public function test(): array
    {
        $data = $this->call('version');

        return [
            'ok' => true,
            'message' => 'Connected to WHM '.($data['version'] ?? 'unknown').' (DNS Zone Manager only).',
        ];
    }

    public function createZone(string $zone): array
    {
        $ns = $this->nameservers();
        if (count($ns) < 2) {
            throw new DnsException('Add at least two nameservers to '.$this->provider->name.' first.');
        }

        $zone = $this->cleanZone($zone);
        if (! $this->zoneExists($zone)) {
            $this->call('adddns', [
                'domain' => $zone,
                'ip' => (string) config('dns.default_ip', '127.0.0.1'),
            ]);
        }

        return ['id' => $zone, 'nameservers' => $ns];
    }

    public function deleteZone(string $zoneId, string $zone): void
    {
        $this->call('killdns', ['domain' => $this->cleanZone($zone ?: $zoneId)]);
    }

    public function records(string $zoneId, string $zone): array
    {
        $zone = $this->cleanZone($zone ?: $zoneId);
        $out = [];

        foreach ($this->rawRecords($zone) as $r) {
            $type = strtoupper((string) ($r['type'] ?? ''));
            if (! in_array($type, self::MANAGED_TYPES, true)) {
                continue;
            }
            $rel = $this->relativeName((string) ($r['name'] ?? ''), $zone);
            if ($type === 'NS' && $rel === '@') {
                continue;
            }

            $line = $r['Line'] ?? ($r['line'] ?? null);
            $ttl = (int) ($r['ttl'] ?? 3600);
            [$content, $priority] = $this->extractValue($type, $r);

            if ($content === '') {
                continue;
            }

            $out[] = [
                'type' => $type,
                'name' => $rel,
                'content' => $content,
                'ttl' => $ttl > 0 ? $ttl : 3600,
                'priority' => $priority,
                'proxied' => false,
                'remote_id' => $line !== null ? (string) $line : null,
            ];
        }

        return $out;
    }

    public function push(string $zoneId, string $zone, array $records): array
    {
        $zone = $this->cleanZone($zone ?: $zoneId);

        // Remove user-managed records in descending line order so earlier line numbers never shift.
        $lines = [];
        foreach ($this->rawRecords($zone) as $r) {
            $type = strtoupper((string) ($r['type'] ?? ''));
            if (! in_array($type, self::MANAGED_TYPES, true)) {
                continue;
            }
            if ($type === 'NS' && $this->relativeName((string) ($r['name'] ?? ''), $zone) === '@') {
                continue;
            }
            $line = (int) ($r['Line'] ?? ($r['line'] ?? 0));
            if ($line > 0) {
                $lines[] = $line;
            }
        }
        rsort($lines, SORT_NUMERIC);

        foreach ($lines as $line) {
            $this->call('removezonerecord', ['zone' => $zone, 'line' => $line]);
        }

        foreach ($records as $record) {
            $this->call('addzonerecord', $this->buildAddParams($zone, $record));
        }

        return array_fill_keys(array_keys($records), null);
    }

    public function supportsProxy(): bool
    {
        return false;
    }

    private function zoneExists(string $zone): bool
    {
        try {
            $this->rawRecords($zone);

            return true;
        } catch (DnsException) {
            return false;
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function rawRecords(string $zone): array
    {
        $data = $this->call('dumpzone', ['domain' => $zone]);

        return array_values(array_filter((array) data_get($data, 'zone.0.record', []), 'is_array'));
    }

    private function relativeName(string $rawName, string $zone): string
    {
        $name = rtrim(strtolower(trim($rawName)), '.');
        if ($name === '' || $name === $zone) {
            return '@';
        }
        if (str_ends_with($name, '.'.$zone)) {
            return substr($name, 0, -strlen($zone) - 1) ?: '@';
        }

        return $name;
    }

    private function fqdn(string $name, string $zone): string
    {
        $name = trim(strtolower($name));
        if ($name === '' || $name === '@') {
            return $zone.'.';
        }
        $name = rtrim($name, '.');

        return (str_ends_with($name, '.'.$zone) || $name === $zone ? $name : $name.'.'.$zone).'.';
    }

    /** @return array{0: string, 1: ?int} [content, priority] */
    private function extractValue(string $type, array $r): array
    {
        return match ($type) {
            'A', 'AAAA' => [trim((string) ($r['address'] ?? ($r['record'] ?? ''))), null],
            'CNAME' => [rtrim(trim((string) ($r['cname'] ?? ($r['record'] ?? ''))), '.'), null],
            'MX' => [
                rtrim(trim((string) ($r['exchange'] ?? ($r['record'] ?? ''))), '.'),
                isset($r['preference']) ? (int) $r['preference'] : null,
            ],
            'TXT' => [trim((string) ($r['txtdata'] ?? ($r['record'] ?? '')), '" '), null],
            'NS' => [rtrim(trim((string) ($r['nsdname'] ?? ($r['record'] ?? ''))), '.'), null],
            'SRV' => [
                trim(((int) ($r['weight'] ?? 0)).' '.((int) ($r['port'] ?? 0)).' '.rtrim((string) ($r['target'] ?? ''), '.')),
                isset($r['priority']) ? (int) $r['priority'] : null,
            ],
            'CAA' => [
                trim(((int) ($r['flag'] ?? 0)).' '.trim((string) ($r['tag'] ?? 'issue')).' "'.trim((string) ($r['value'] ?? ''), '" ').'"'),
                null,
            ],
            default => [trim((string) ($r['record'] ?? '')), null],
        };
    }

    private function buildAddParams(string $zone, array $r): array
    {
        $type = strtoupper((string) $r['type']);
        $base = [
            'domain' => $zone,
            'name' => $this->fqdn((string) $r['name'], $zone),
            'class' => 'IN',
            'type' => $type,
            'ttl' => (int) ($r['ttl'] > 1 ? $r['ttl'] : 3600),
        ];
        $content = trim((string) $r['content']);
        $dot = fn (string $v) => str_ends_with($v, '.') ? $v : $v.'.';

        return $base + match ($type) {
            'A', 'AAAA' => ['address' => $content],
            'CNAME' => ['cname' => $dot($content)],
            'MX' => ['preference' => (int) ($r['priority'] ?? 10), 'exchange' => $dot($content)],
            'TXT' => ['txtdata' => $content],
            'NS' => ['nsdname' => $dot($content)],
            'SRV' => (function () use ($r, $content, $dot) {
                [$weight, $port, $target] = array_pad(preg_split('/\s+/', $content, 3), 3, '.');

                return [
                    'priority' => (int) ($r['priority'] ?? 0),
                    'weight' => (int) $weight,
                    'port' => (int) $port,
                    'target' => $dot($target),
                ];
            })(),
            'CAA' => (function () use ($content) {
                [$flag, $tag, $value] = array_pad(preg_split('/\s+/', $content, 3), 3, '');

                return [
                    'flag' => (int) $flag,
                    'tag' => trim((string) $tag),
                    'value' => trim((string) $value, '" '),
                ];
            })(),
            default => ['record' => $content],
        };
    }

    private function cleanZone(string $zone): string
    {
        return rtrim(strtolower(trim($zone)), '.');
    }

    private function nameservers(): array
    {
        return array_values(array_filter($this->provider->nameservers ?: config('billing.nameservers')));
    }

    /** @return array<string, mixed> */
    private function call(string $function, array $params = []): array
    {
        if (blank($this->provider->api_url) || blank($this->provider->credentials)) {
            throw new DnsException('Add the WHM URL and API token for '.$this->provider->name.' first.');
        }

        try {
            $response = $this->http()->get('/json-api/'.$function, ['api.version' => 1] + $params);
        } catch (Throwable $e) {
            throw new DnsException('Could not reach WHM DNS server: '.$e->getMessage());
        }
        if (! $response->successful()) {
            throw new DnsException("WHM answered HTTP {$response->status()} to {$function}.");
        }
        $json = $response->json();
        if ((int) data_get($json, 'metadata.result') !== 1) {
            throw new DnsException("WHM {$function} failed: ".(data_get($json, 'metadata.reason') ?: 'no reason given'));
        }

        return (array) data_get($json, 'data', []);
    }

    private function http(): PendingRequest
    {
        $user = trim((string) ($this->provider->account_id ?: 'root'));
        $secret = (string) $this->provider->credentials;
        $base = rtrim((string) $this->provider->api_url, '/');
        if (! preg_match('/:\d+$/', $base)) {
            $base .= ':2087';
        }

        $http = Http::baseUrl($base);
        $http = str_starts_with($secret, 'password:')
            ? $http->withBasicAuth($user, substr($secret, 9))
            : $http->withHeaders(['Authorization' => "whm {$user}:{$secret}"]);

        return $http->acceptJson()->timeout(25)->connectTimeout(10);
    }
}
