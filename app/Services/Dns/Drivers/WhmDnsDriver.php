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
        if (! ($existed = $this->zoneExists($zone))) {
            $this->call('adddns', [
                'domain' => $zone,
                'ip' => (string) config('dns.default_ip', '127.0.0.1'),
            ]);
        }

        return ['id' => $zone, 'nameservers' => $ns, 'existed' => $existed]; // a new WHM zone holds only the WHM template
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

        // Only the differences are written, new records before old ones go: when WHM refuses one, the live zone keeps answering.
        $current = $this->managed($zone);
        $wanted = array_map(fn ($r) => $this->identity($r), $records);
        $have = array_map(fn ($r) => $this->identity($r), $current);
        $add = $this->without($records, $wanted, $have);
        $stale = $this->without($current, $have, $wanted);

        // An alias cannot stand beside another record, and a new TTL cannot stand beside the old one: those old records go first.
        $first = array_filter($stale, fn ($old) => array_filter($add, fn ($new) => $new['name'] === $old['name']
            && ($new['type'] === 'CNAME' || $old['type'] === 'CNAME' || $this->identity($new, ttl: false) === $this->identity($old, ttl: false))));
        $this->removeLines($zone, $first);
        try {
            foreach ($add as $record) {
                $this->call('addzonerecord', $this->buildAddParams($zone, $record));
            }
        } catch (DnsException $e) {
            foreach ($first as $record) {
                try {
                    $this->call('addzonerecord', $this->buildAddParams($zone, $record)); // back as it was
                } catch (DnsException) {
                    // the first error is the one staff need
                }
            }
            throw $e;
        }

        // Read again: line numbers move when records are added or removed.
        $current = $this->managed($zone);
        $this->removeLines($zone, $this->without($current, array_map(fn ($r) => $this->identity($r), $current), $wanted));

        return array_fill_keys(array_keys($records), null);
    }

    public function supportsProxy(): bool
    {
        return false;
    }

    /** @return list<array> records of the zone that we manage, each with its line number */
    private function managed(string $zone): array
    {
        return array_values(array_filter($this->records($zone, $zone), fn ($r) => (int) $r['remote_id'] > 0));
    }

    private function identity(array $r, bool $ttl = true): string
    {
        $content = trim((string) $r['content']);
        if (in_array($r['type'], ['CNAME', 'MX', 'NS', 'AAAA', 'SRV'], true)) {
            $content = strtolower(rtrim($content, '.'));
        } elseif ($r['type'] === 'CAA') {
            $content = str_replace('"', '', $content);
        }

        return implode('|', [$r['type'], strtolower((string) $r['name']), $content, in_array($r['type'], ['MX', 'SRV'], true) ? (int) $r['priority'] : '',
            $ttl ? ((int) $r['ttl'] > 1 ? (int) $r['ttl'] : 3600) : '']);
    }

    /** The items whose key is not among $others; each of $others covers one item, so a doubled record is noticed. */
    private function without(array $items, array $keys, array $others): array
    {
        $count = array_count_values($others);

        return array_values(array_filter($items, function ($i) use ($keys, &$count) {
            $key = $keys[$i];
            if (($count[$key] ?? 0) > 0) {
                $count[$key]--;

                return false;
            }

            return true;
        }, ARRAY_FILTER_USE_KEY));
    }

    /** Highest line first, so the numbers of the others do not move. */
    private function removeLines(string $zone, array $records): void
    {
        $lines = array_map(fn ($r) => (int) $r['remote_id'], $records);
        rsort($lines, SORT_NUMERIC);
        foreach ($lines as $line) {
            $this->call('removezonerecord', ['zone' => $zone, 'line' => $line]);
        }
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
            'TXT' => [trim(\App\Services\Dns\RecordRules::joinTxt(trim((string) ($r['txtdata'] ?? ($r['record'] ?? '')))), '" '), null],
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
            throw new DnsException('Could not reach WHM DNS server: '.\App\Support\ErrorText::of($e));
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
