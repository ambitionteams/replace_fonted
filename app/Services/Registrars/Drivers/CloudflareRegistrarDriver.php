<?php

namespace App\Services\Registrars\Drivers;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Registrar;
use App\Models\User;
use App\Services\Registrars\ManagesDns;
use App\Services\Registrars\RecordParts;
use App\Services\Registrars\RegistrarDriver;
use App\Services\Registrars\RegistrarException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cloudflare Registrar (https://developers.cloudflare.com/registrar/registrar-api/, API beta) + the zone's DNS records.
 * Bearer API token with Account > Registrar (edit) and Zone > DNS (edit) + Zone (read) for the zones, plus the account ID.
 * Limits of Cloudflare Registrar itself: a Cloudflare-registered domain must use Cloudflare's nameservers (no custom NS),
 * lock and EPP code are dashboard-only, and renewals / contact updates are "not yet available through the API".
 * Endpoints verified from the Cloudflare docs (2026-12-09):
 *   GET  /accounts/{account}/registrar/registrations?per_page=1      connection test
 *   GET  /accounts/{account}/registrar/registrations/{domain}        expires_at, locked
 *   POST /accounts/{account}/registrar/registrations                 {domain_name} (beta, subset of TLDs)
 *   GET  /zones?name={domain}                                        zone id + name_servers
 *   GET  /zones/{zone}/dns_records, POST /zones/{zone}/dns_records/batch {deletes, posts} (one transaction)
 */
class CloudflareRegistrarDriver implements ManagesDns, RegistrarDriver
{
    private const API = 'https://api.cloudflare.com/client/v4';

    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $this->call('get', $this->account().'/registrations', ['per_page' => 1]);

            return ['ok' => true, 'message' => 'Connected to Cloudflare Registrar.'];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        if ($years > 1) {
            throw new RegistrarException("Cloudflare registers for one year only and this order is paid for {$years} years. Register it at another registrar, or by hand and add the years there.");
        }
        // Cloudflare registers for one year with the account's default registrant contact and its own nameservers.
        $this->call('post', $this->account().'/registrations', ['domain_name' => strtolower($domain->name)]);
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        throw new RegistrarException('Transfers into Cloudflare Registrar are done by hand in the Cloudflare dashboard.');
    }

    public function renew(Domain $domain, int $years): void
    {
        throw new RegistrarException('Cloudflare Registrar renewals are done by hand (auto-renew or the Cloudflare dashboard); the API does not offer renewals yet.');
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        throw new RegistrarException('Cloudflare Registrar domains must use Cloudflare nameservers; manage the DNS records instead, or transfer the domain out to use other nameservers.');
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        throw new RegistrarException('Cloudflare does not offer a lock change over its API. Lock or unlock the domain in the Cloudflare dashboard (Domain Registration > Manage > Configuration).');
    }

    public function eppCode(Domain $domain): string
    {
        throw new RegistrarException('Cloudflare does not return EPP codes over its API. Unlock the domain and get the authorization code in the Cloudflare dashboard.');
    }

    public function info(Domain $domain): array
    {
        $reg = (array) ($this->call('get', $this->account().'/registrations/'.rawurlencode(strtolower($domain->name)))['result'] ?? []);
        $zone = $this->zone($domain, required: false);

        return [
            'expires_at' => ! empty($reg['expires_at']) ? Carbon::parse($reg['expires_at']) : null,
            'locked' => isset($reg['locked']) ? (bool) $reg['locked'] : null,
            'nameservers' => ($zone['name_servers'] ?? null) ?: null,
        ];
    }

    public function setDnsRecords(Domain $domain, Collection $records): void
    {
        $zoneId = (string) $this->zone($domain)['id'];
        $existing = [];
        $page = 1;
        do {
            $body = $this->call('get', "/zones/{$zoneId}/dns_records", ['per_page' => 500, 'page' => $page]);
            $existing = array_merge($existing, (array) ($body['result'] ?? []));
            $pages = (int) ($body['result_info']['total_pages'] ?? 1);
        } while ($page++ < $pages && $page <= 20);

        $this->call('post', "/zones/{$zoneId}/dns_records/batch", [
            'deletes' => array_values(array_map(fn ($r) => ['id' => (string) $r['id']], array_filter($existing, fn ($r) => isset($r['id'])))),
            'posts' => $records->values()->map(fn (DnsRecord $r) => $this->toRemote($r, strtolower($domain->name)))->all(),
        ]);
    }

    private function toRemote(DnsRecord $record, string $zone): array
    {
        $payload = ['type' => $record->type, 'name' => $record->fqdn($zone), 'ttl' => RecordParts::ttl($record, 1, 86400, 1)];
        if (in_array($record->type, DnsRecord::PROXYABLE, true)) {
            $payload['proxied'] = (bool) $record->proxied;
            if ($payload['proxied']) {
                $payload['ttl'] = 1;
            }
        }

        switch ($record->type) {
            case 'SRV':
                $srv = RecordParts::srv($record);
                $payload['data'] = ['priority' => $srv['priority'], 'weight' => $srv['weight'], 'port' => $srv['port'], 'target' => $srv['target']];

                return $payload;
            case 'CAA':
                $caa = RecordParts::caa($record);
                $payload['data'] = ['flags' => $caa['flag'], 'tag' => $caa['tag'], 'value' => $caa['value']];

                return $payload;
            case 'MX':
                return $payload + ['content' => RecordParts::host($record), 'priority' => (int) ($record->priority ?? 10)];
            case 'CNAME':
            case 'NS':
                return $payload + ['content' => RecordParts::host($record)];
            default:
                return $payload + ['content' => (string) $record->content];
        }
    }

    private function zone(Domain $domain, bool $required = true): ?array
    {
        $zone = $this->call('get', '/zones', ['name' => strtolower($domain->name), 'account.id' => $this->registrar->credential('account_id')])['result'][0] ?? null;
        if (! $zone && $required) {
            throw new RegistrarException("No Cloudflare zone named {$domain->name} is visible to this API token.");
        }

        return $zone;
    }

    private function account(): string
    {
        $account = $this->registrar->credential('account_id');
        if (! $account) {
            throw new RegistrarException('Save the Cloudflare account ID at /admin/registrars.');
        }

        return '/accounts/'.rawurlencode($account).'/registrar';
    }

    private function call(string $method, string $path, array $data = []): array
    {
        $token = $this->registrar->credential('api_token');
        if (! $token) {
            throw new RegistrarException('Save the Cloudflare API token at /admin/registrars.');
        }

        try {
            $http = Http::withToken($token)->acceptJson()->timeout(30)->connectTimeout(10);
            $response = $method === 'get' ? $http->get(self::API.$path, $data) : $http->asJson()->{$method}(self::API.$path, $data);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach Cloudflare: '.\App\Support\ErrorText::of($e));
        }
        $body = (array) ($response->json() ?? []);
        if (! $response->successful() || ($body['success'] ?? true) === false) {
            throw new RegistrarException('Cloudflare: '.($body['errors'][0]['message'] ?? "HTTP {$response->status()}"));
        }

        return $body;
    }
}
