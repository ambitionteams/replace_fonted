<?php

namespace App\Services\Dns\Drivers;

use App\Models\DnsProvider;
use App\Services\Dns\DnsDriver;
use App\Services\Dns\DnsException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Cloudflare API v4 with a scoped API token. Zones are created in the configured account; Cloudflare assigns the NS. */
class CloudflareDriver implements DnsDriver
{
    private const API = 'https://api.cloudflare.com/client/v4';

    public function __construct(private readonly DnsProvider $provider) {}

    public function test(): array
    {
        $body = $this->call('get', '/user/tokens/verify');

        return ['ok' => true, 'message' => 'Connected. Token status: '.($body['result']['status'] ?? 'active').'.'];
    }

    public function createZone(string $zone): array
    {
        $found = $this->call('get', '/zones', ['name' => $zone])['result'][0] ?? null;
        $result = $found ?? $this->call('post', '/zones', array_filter([
            'name' => $zone,
            'type' => 'full',
            'account' => $this->provider->account_id ? ['id' => $this->provider->account_id] : null,
        ]))['result'];

        return ['id' => (string) $result['id'], 'nameservers' => array_values($result['name_servers'] ?? []), 'existed' => $found !== null];
    }

    public function deleteZone(string $zoneId, string $zone): void
    {
        $this->call('delete', "/zones/{$zoneId}");
    }

    public function records(string $zoneId, string $zone): array
    {
        $out = [];
        foreach ($this->remote($zoneId) as $r) {
            if ($r['type'] === 'SOA' || ($r['type'] === 'NS' && $r['name'] === $zone)) {
                continue;
            }
            $out[] = $this->fromRemote($r, $zone);
        }

        return $out;
    }

    public function push(string $zoneId, string $zone, array $records): array
    {
        $remote = collect($this->remote($zoneId))
            // Types we do not manage here (HTTPS, SVCB...) are not ours to delete.
            ->reject(fn ($r) => ! in_array($r['type'], \App\Models\DnsRecord::TYPES, true) || ($r['type'] === 'NS' && $r['name'] === $zone))
            ->keyBy('id');
        $ids = [];
        $kept = [];

        foreach ($records as $i => $record) {
            $payload = $this->toRemote($record, $zone);
            $id = $record['remote_id'] ?? null;
            if ($id && $remote->has($id)) {
                $this->call('put', "/zones/{$zoneId}/dns_records/{$id}", $payload);
            } else {
                // Adopt an identical record that already exists (e.g. created by Cloudflare's scan) instead of duplicating it.
                $twin = $remote->first(fn ($r) => ! isset($kept[$r['id']]) && $r['type'] === $payload['type']
                    && $r['name'] === $payload['name'] && $this->sameContent($r, $payload));
                $id = $twin ? $twin['id'] : $this->call('post', "/zones/{$zoneId}/dns_records", $payload)['result']['id'];
                if ($twin) {
                    $this->call('put', "/zones/{$zoneId}/dns_records/{$id}", $payload);
                }
            }
            $kept[$id] = true;
            $ids[$i] = (string) $id;
        }

        foreach ($remote->keys()->diff(array_keys($kept)) as $stale) {
            $this->call('delete', "/zones/{$zoneId}/dns_records/{$stale}");
        }

        return $ids;
    }

    public function supportsProxy(): bool
    {
        return true;
    }

    private function remote(string $zoneId): array
    {
        $all = [];
        $page = 1;
        do {
            $body = $this->call('get', "/zones/{$zoneId}/dns_records", ['per_page' => 500, 'page' => $page]);
            $all = array_merge($all, $body['result'] ?? []);
            $pages = (int) ($body['result_info']['total_pages'] ?? 1);
        } while ($page++ < $pages && $page <= 20);

        return $all;
    }

    private function toRemote(array $record, string $zone): array
    {
        $name = $record['name'] === '@' ? $zone : $record['name'].'.'.$zone;
        $payload = [
            'type' => $record['type'],
            'name' => $name,
            'ttl' => (int) ($record['ttl'] ?: 1),
        ];
        if (in_array($record['type'], ['A', 'AAAA', 'CNAME'], true)) {
            $payload['proxied'] = (bool) ($record['proxied'] ?? false);
        }
        if ($payload['proxied'] ?? false) {
            $payload['ttl'] = 1; // proxied records always use automatic TTL
        }

        switch ($record['type']) {
            case 'SRV':
                [$weight, $port, $target] = array_pad(preg_split('/\s+/', trim($record['content']), 3), 3, '');
                $payload['data'] = ['priority' => (int) $record['priority'], 'weight' => (int) $weight, 'port' => (int) $port, 'target' => rtrim($target, '.')];
                break;
            case 'CAA':
                preg_match('/^(\d+)\s+(\S+)\s+"?(.*?)"?$/', trim($record['content']), $m);
                $payload['data'] = ['flags' => (int) ($m[1] ?? 0), 'tag' => $m[2] ?? 'issue', 'value' => $m[3] ?? ''];
                break;
            case 'MX':
                $payload['priority'] = (int) $record['priority'];
                $payload['content'] = rtrim($record['content'], '.');
                break;
            default:
                $payload['content'] = in_array($record['type'], ['CNAME', 'NS'], true) ? rtrim($record['content'], '.') : $record['content'];
        }

        return $payload;
    }

    private function fromRemote(array $r, string $zone): array
    {
        $name = $r['name'] === $zone ? '@' : preg_replace('/\.'.preg_quote($zone, '/').'$/', '', $r['name']);
        $content = $r['content'] ?? '';
        $priority = $r['priority'] ?? null;
        if ($r['type'] === 'SRV' && isset($r['data'])) {
            $priority = $r['data']['priority'] ?? 0;
            $content = ($r['data']['weight'] ?? 0).' '.($r['data']['port'] ?? 0).' '.($r['data']['target'] ?? '');
        }
        if ($r['type'] === 'CAA' && isset($r['data'])) {
            $content = ($r['data']['flags'] ?? 0).' '.($r['data']['tag'] ?? 'issue').' "'.($r['data']['value'] ?? '').'"';
        }

        return ['type' => $r['type'], 'name' => $name, 'content' => $content, 'ttl' => (int) ($r['ttl'] ?? 1),
            'priority' => $priority, 'proxied' => (bool) ($r['proxied'] ?? false), 'remote_id' => (string) $r['id']];
    }

    private function sameContent(array $remote, array $payload): bool
    {
        if (isset($payload['data'])) {
            return ($remote['data'] ?? null) == $payload['data'];
        }

        return strtolower(rtrim((string) ($remote['content'] ?? ''), '.')) === strtolower(rtrim((string) $payload['content'], '.'));
    }

    private function call(string $method, string $path, array $data = []): array
    {
        if (blank($this->provider->credentials)) {
            throw new DnsException('No Cloudflare API token is saved for '.$this->provider->name.'.');
        }

        try {
            $response = $this->http()->{$method}(self::API.$path, $data);
        } catch (\Throwable $e) {
            throw new DnsException('Could not reach Cloudflare: '.\App\Support\ErrorText::of($e));
        }
        $body = (array) $response->json();
        if (! $response->successful() || ! ($body['success'] ?? false)) {
            $error = $body['errors'][0]['message'] ?? ('HTTP '.$response->status());
            throw new DnsException('Cloudflare: '.$error);
        }

        return $body;
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->provider->credentials)->acceptJson()->asJson()->timeout(20)->retry(2, 300, throw: false);
    }
}
