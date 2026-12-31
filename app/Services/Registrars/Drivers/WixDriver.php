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
 * Wix account-level Domains APIs (https://dev.wix.com/docs/api-reference/account-level/domains). EXPERIMENTAL: test on
 * one domain first. Headers: "Authorization: {account-level API key}" (no Bearer prefix) + "wix-account-id: {account ID}";
 * the key needs the Manage Domains permission. Verified from the Wix reference (2026-12-09):
 *   GET   /domains/v1/connected-domains?paging.limit=1          connection test
 *   GET   /domains/v1/dns-zones/{domain}                        {dnsZone: {records: [{type, hostName, ttl, values}]}}
 *   PATCH /domains/v1/dns-zones/{domain}                        {additions, deletions} (one record per type + host, max 50 each)
 * UNVERIFIED (documented only in Wix's "Change Domain Nameservers" agent skill, which says it runs as a signed-in user,
 * so an API key may be refused):
 *   GET   /domains/v1/registered-domains/{domain}               nameServers (expiry field name not documented)
 *   PATCH /domains/v1/registered-domains/{domain}               {registeredDomain: {id: "", domain, nameServers}}
 * Wix publishes no API for transfer lock, EPP code, register, transfer or renew: those throw RegistrarException.
 */
class WixDriver implements ManagesDns, RegistrarDriver
{
    private const API = 'https://www.wixapis.com/domains/v1';

    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $this->call('get', '/connected-domains', ['paging.limit' => 1]);

            return ['ok' => true, 'message' => 'Connected to Wix (experimental module: test on one domain first).'];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        throw new RegistrarException('Wix domain registration is done by hand in the Wix dashboard.');
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        throw new RegistrarException('Transfers into Wix are done by hand in the Wix dashboard.');
    }

    public function renew(Domain $domain, int $years): void
    {
        throw new RegistrarException('Wix renewals are done by hand in the Wix dashboard.');
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        $name = strtolower($domain->name);
        $this->call('patch', '/registered-domains/'.rawurlencode($name), [
            'registeredDomain' => ['id' => '', 'domain' => $name, 'nameServers' => array_values(array_map(fn ($ns) => strtolower(rtrim(trim($ns), '.')), $nameservers))],
        ]);
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        throw new RegistrarException('Wix has no API for the transfer lock. Change it in the Wix dashboard (Domains > Advanced).');
    }

    public function eppCode(Domain $domain): string
    {
        throw new RegistrarException('Wix has no API for the EPP code. Request the transfer code in the Wix dashboard (Domains > Transfer away from Wix).');
    }

    public function info(Domain $domain): array
    {
        $data = (array) ($this->call('get', '/registered-domains/'.rawurlencode(strtolower($domain->name)))['registeredDomain'] ?? []);
        $expiry = $data['expirationDate'] ?? $data['expiresAt'] ?? $data['expirationTime'] ?? null;

        return [
            'expires_at' => $expiry ? Carbon::parse($expiry) : null,
            'locked' => null,
            'nameservers' => ! empty($data['nameServers']) ? array_map('strtolower', $data['nameServers']) : null,
        ];
    }

    /** Wix holds one record per type + host with all values; replace every non-NS/SOA record set in one PATCH. */
    public function setDnsRecords(Domain $domain, Collection $records): void
    {
        $zone = strtolower($domain->name);
        $path = '/dns-zones/'.rawurlencode($zone);
        $current = (array) ($this->call('get', $path)['dnsZone']['records'] ?? []);
        $deletions = array_values(array_filter($current, fn ($r) => is_array($r) && ! in_array($r['type'] ?? '', ['NS', 'SOA'], true)));

        $additions = [];
        foreach ($records->values() as $record) {
            $key = $record->type.' '.$record->fqdn($zone);
            $additions[$key] ??= ['type' => $record->type, 'hostName' => $record->fqdn($zone), 'ttl' => RecordParts::ttl($record, 60, 86400), 'values' => []];
            $additions[$key]['values'][] = $this->value($record);
        }
        $additions = array_values($additions);
        // Our NS rows replace Wix's NS set for that host; the apex NS / SOA are never removed unless we send our own.
        foreach ($additions as $add) {
            if ($add['type'] === 'NS') {
                foreach ($current as $r) {
                    if (($r['type'] ?? '') === 'NS' && strtolower((string) ($r['hostName'] ?? '')) === strtolower($add['hostName'])) {
                        $deletions[] = $r;
                    }
                }
            }
        }
        if (count($additions) > 50 || count($deletions) > 50) {
            throw new RegistrarException('Wix accepts at most 50 record sets per change; reduce the zone or edit it in the Wix dashboard.');
        }
        if ($additions === [] && $deletions === []) {
            return;
        }

        $this->call('patch', $path, ['additions' => $additions, 'deletions' => $deletions]);
    }

    private function value(DnsRecord $record): string
    {
        return match ($record->type) {
            'MX' => (int) ($record->priority ?? 10).' '.RecordParts::host($record),
            'SRV' => (int) ($record->priority ?? 0).' '.trim((string) $record->content),   // "priority weight port target"
            'CNAME', 'NS' => RecordParts::host($record),
            default => (string) $record->content,
        };
    }

    private function call(string $method, string $path, array $data = []): array
    {
        $key = $this->registrar->credential('api_key');
        $account = $this->registrar->credential('account_id');
        if (! $key || ! $account) {
            throw new RegistrarException('Save the Wix account-level API key and account ID at /admin/registrars.');
        }

        try {
            $http = Http::withHeaders(['Authorization' => $key, 'wix-account-id' => $account])->acceptJson()->timeout(30)->connectTimeout(10);
            $response = $method === 'get' ? $http->get(self::API.$path, $data) : $http->asJson()->{$method}(self::API.$path, $data);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach Wix: '.\App\Support\ErrorText::of($e));
        }
        if (! $response->successful()) {
            $message = data_get($response->json(), 'message') ?: data_get($response->json(), 'details.applicationError.description') ?: "HTTP {$response->status()}";
            throw new RegistrarException('Wix '.strtoupper($method).' '.strtok(ltrim($path, '/'), '/').' failed: '.$message);
        }

        return (array) ($response->json() ?? []);
    }
}
