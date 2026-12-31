<?php

namespace App\Services\Dns\Drivers;

use App\Models\DnsProvider;
use App\Services\Dns\DnsDriver;
use App\Services\Dns\DnsException;
use Illuminate\Support\Facades\Http;

/**
 * PowerDNS Authoritative HTTP API on our own VPS (the DNS cluster behind ns1/ns2). Zones are Native, so database
 * replication or a secondary server can serve them; the zone NS are the provider's nameservers.
 */
class PowerDnsDriver implements DnsDriver
{
    public function __construct(private readonly DnsProvider $provider) {}

    public function test(): array
    {
        $body = $this->call('get', '');

        return ['ok' => true, 'message' => 'Connected to '.($body['daemon_type'] ?? 'PowerDNS').' '.($body['version'] ?? '').'.'];
    }

    public function createZone(string $zone): array
    {
        $ns = $this->nameservers();
        if (count($ns) < 2) {
            throw new DnsException('Add at least two nameservers to '.$this->provider->name.' first.');
        }
        $id = $this->fqdn($zone);
        $existing = $this->call('get', '/zones', ['zone' => $id]);
        if (! $existing) {
            $this->call('post', '/zones', [
                'name' => $id, 'kind' => 'Native', 'soa_edit_api' => 'INCEPTION-INCREMENT',
                'nameservers' => array_map(fn ($n) => $this->fqdn($n), $ns),
            ]);
        }

        return ['id' => $id, 'nameservers' => $ns, 'existed' => (bool) $existing];
    }

    public function deleteZone(string $zoneId, string $zone): void
    {
        $this->call('delete', '/zones/'.rawurlencode($zoneId));
    }

    public function records(string $zoneId, string $zone): array
    {
        $out = [];
        foreach ($this->call('get', '/zones/'.rawurlencode($zoneId))['rrsets'] ?? [] as $set) {
            $name = rtrim($set['name'], '.');
            if ($set['type'] === 'SOA' || ($set['type'] === 'NS' && $name === $zone)) {
                continue;
            }
            foreach ($set['records'] as $r) {
                $out[] = $this->fromContent($set['type'], $name === $zone ? '@' : substr($name, 0, -strlen($zone) - 1), $r['content'], (int) $set['ttl']);
            }
        }

        return $out;
    }

    public function push(string $zoneId, string $zone, array $records): array
    {
        $wanted = [];
        foreach ($records as $record) {
            $key = $this->fqdn($record['name'] === '@' ? $zone : $record['name'].'.'.$zone).'|'.$record['type'];
            $wanted[$key] ??= ['ttl' => (int) ($record['ttl'] > 1 ? $record['ttl'] : 3600), 'records' => []];
            $wanted[$key]['ttl'] = min($wanted[$key]['ttl'], (int) ($record['ttl'] > 1 ? $record['ttl'] : 3600)); // one TTL per RRset
            $wanted[$key]['records'][] = ['content' => $this->toContent($record), 'disabled' => false];
        }

        $rrsets = [];
        foreach ($this->call('get', '/zones/'.rawurlencode($zoneId))['rrsets'] ?? [] as $set) {
            $key = $set['name'].'|'.$set['type'];
            if ($set['type'] !== 'SOA' && ! ($set['type'] === 'NS' && rtrim($set['name'], '.') === $zone) && ! isset($wanted[$key])) {
                $rrsets[] = ['name' => $set['name'], 'type' => $set['type'], 'changetype' => 'DELETE'];
            }
        }
        foreach ($wanted as $key => $set) {
            [$name, $type] = explode('|', $key);
            $rrsets[] = ['name' => $name, 'type' => $type, 'ttl' => $set['ttl'], 'changetype' => 'REPLACE', 'records' => $set['records']];
        }
        if ($rrsets) {
            $this->call('patch', '/zones/'.rawurlencode($zoneId), ['rrsets' => $rrsets]);
        }

        return array_fill_keys(array_keys($records), null);
    }

    public function supportsProxy(): bool
    {
        return false;
    }

    private function toContent(array $r): string
    {
        $host = fn (string $v) => str_ends_with($v, '.') ? $v : $v.'.';

        return match ($r['type']) {
            'CNAME', 'NS' => $host(trim($r['content'])),
            'MX' => (int) $r['priority'].' '.$host(trim($r['content'])),
            'SRV' => (function () use ($r, $host) {
                [$weight, $port, $target] = array_pad(preg_split('/\s+/', trim($r['content']), 3), 3, '.');

                return (int) $r['priority'].' '.(int) $weight.' '.(int) $port.' '.$host($target);
            })(),
            'TXT' => \App\Services\Dns\RecordRules::quoteTxt(\App\Services\Dns\RecordRules::joinTxt(trim($r['content']))),
            default => trim($r['content']),
        };
    }

    private function fromContent(string $type, string $name, string $content, int $ttl): array
    {
        $priority = null;
        if ($type === 'MX' || $type === 'SRV') {
            [$priority, $content] = explode(' ', $content, 2);
        }
        if (in_array($type, ['CNAME', 'NS', 'MX', 'SRV'], true)) {
            $content = rtrim($content, '.');
        }
        if ($type === 'TXT') {
            $content = \App\Services\Dns\RecordRules::joinTxt(trim($content));
        }

        return ['type' => $type, 'name' => $name, 'content' => $content, 'ttl' => $ttl, 'priority' => $priority === null ? null : (int) $priority, 'proxied' => false, 'remote_id' => null];
    }

    private function nameservers(): array
    {
        return array_values(array_filter($this->provider->nameservers ?: config('billing.nameservers')));
    }

    private function fqdn(string $name): string
    {
        return rtrim(strtolower($name), '.').'.';
    }

    private function call(string $method, string $path, array $data = []): array
    {
        if (blank($this->provider->api_url) || blank($this->provider->credentials)) {
            throw new DnsException('Add the PowerDNS API URL and key for '.$this->provider->name.' first.');
        }
        $url = rtrim($this->provider->api_url, '/').'/api/v1/servers/'.rawurlencode($this->provider->account_id ?: 'localhost').$path;

        try {
            $response = Http::withHeaders(['X-API-Key' => $this->provider->credentials])->acceptJson()->asJson()->timeout(20)->{$method}($url, $data);
        } catch (\Throwable $e) {
            throw new DnsException('Could not reach PowerDNS: '.\App\Support\ErrorText::of($e));
        }
        if (! $response->successful()) {
            throw new DnsException('PowerDNS: '.($response->json('error') ?? 'HTTP '.$response->status()));
        }

        return (array) $response->json();
    }
}
