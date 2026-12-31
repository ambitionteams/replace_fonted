<?php

namespace App\Services\Registrars\Drivers;

use App\Models\Domain;
use App\Models\Registrar;
use App\Models\User;
use App\Services\Registrars\ManagesDns;
use App\Services\Registrars\RegistrarDriver;
use App\Services\Registrars\RegistrarException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Porkbun JSON API v3 (https://porkbun.com/api/json/v3/documentation, OpenAPI at /api/json/v3/spec).
 * POST https://api.porkbun.com/api/json/v3/{path} with the X-API-Key + X-Secret-API-Key headers; answers carry
 * "status": "SUCCESS" | "ERROR" (+ "message", "code"). There is no separate sandbox host: a sandbox key
 * (pk1_sb_… / sk1_sb_…) on the same URL only sees simulated data, so the sandbox switch changes nothing here.
 * Each domain needs "API Access" turned on in the Porkbun panel (or "Opt in all domains").
 *
 * Verified from the spec: ping, domain/get, domain/getNs, domain/updateNs, dns/retrieve, dns/create, dns/delete,
 * domain/renew, domain/transfer, domain/create. The API has no registrar lock or outbound auth code call, so
 * setLock() and eppCode() ask staff to use the Porkbun panel. Buying (create / renew / transfer) needs the exact
 * price in pennies from domain/checkDomain and is done by hand under our policy.
 */
class PorkbunDriver implements ManagesDns, RegistrarDriver
{
    private const BASE = 'https://api.porkbun.com/api/json/v3/';

    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $data = $this->call('ping');

            return ['ok' => true, 'message' => 'Connected to Porkbun'.(isset($data['account']) ? ' as '.$data['account'] : '').(! empty($data['sandbox']) ? ' (sandbox key)' : '').'.'];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        throw new RegistrarException('Porkbun registrations are done by hand: the API needs the exact price from checkDomain and uses the account contact. Register at porkbun.com, then press "Mark active".');
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        throw new RegistrarException('Porkbun transfers are done by hand: start the transfer at porkbun.com, then press "Mark active".');
    }

    public function renew(Domain $domain, int $years): void
    {
        throw new RegistrarException('Porkbun renewals are done by hand: renew at porkbun.com, then press "Mark renewed".');
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        $this->call('domain/updateNs/'.$domain->name, ['ns' => array_values($nameservers)]);
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        throw new RegistrarException('Porkbun has no API call for the registrar lock. Change it in the Porkbun panel (Domain Management > Details).');
    }

    public function eppCode(Domain $domain): string
    {
        throw new RegistrarException('Porkbun has no API call for the EPP code. Unlock the domain and copy the code from the Porkbun panel.');
    }

    public function info(Domain $domain): array
    {
        $info = (array) ($this->call('domain/get/'.$domain->name, method: 'GET')['domain'] ?? []);
        $ns = $this->call('domain/getNs/'.$domain->name)['ns'] ?? null;

        return [
            'expires_at' => ! empty($info['expireDate']) ? Carbon::parse($info['expireDate'], 'UTC') : null,
            'locked' => isset($info['securityLock']) ? (bool) (int) $info['securityLock'] : null,
            'nameservers' => is_array($ns) ? array_values(array_map(fn ($n) => strtolower((string) $n), $ns)) : null,
        ];
    }

    /** Porkbun has no "replace zone" call: delete every editable record, then create ours. */
    public function setDnsRecords(Domain $domain, Collection $records): void
    {
        $existing = (array) ($this->call('dns/retrieve/'.$domain->name)['records'] ?? []);
        foreach ($existing as $record) {
            if (isset($record['id']) && strtoupper((string) ($record['type'] ?? '')) !== 'SOA') {
                $this->call('dns/delete/'.$domain->name.'/'.rawurlencode((string) $record['id']));
            }
        }

        foreach ($records->values() as $record) {
            $body = [
                'name' => $record->name === '@' ? '' : (string) $record->name,
                'type' => $record->type,
                'content' => (string) $record->content,
            ];
            if ($record->ttl > 1) {
                $body['ttl'] = max(600, (int) $record->ttl);   // Porkbun minimum is 600 (raised by the API anyway)
            }
            if (in_array($record->type, ['MX', 'SRV'], true)) {
                $body['prio'] = (int) ($record->priority ?? 10);
            }
            $this->call('dns/create/'.$domain->name, $body);
        }
    }

    private function call(string $path, array $body = [], string $method = 'POST'): array
    {
        try {
            $http = Http::withHeaders([
                'X-API-Key' => (string) $this->registrar->credential('api_key'),
                'X-Secret-API-Key' => (string) $this->registrar->credential('secret_api_key'),
            ])->acceptJson()->timeout(60)->connectTimeout(10);
            $response = $method === 'GET' ? $http->get(self::BASE.$path) : $http->asJson()->post(self::BASE.$path, (object) $body);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach Porkbun: '.\App\Support\ErrorText::of($e));
        }

        $json = (array) ($response->json() ?? []);
        if (! $response->successful() || strtoupper((string) ($json['status'] ?? '')) !== 'SUCCESS') {
            $action = strtok($path, '/').'/'.strtok('/');
            throw new RegistrarException("Porkbun {$action} failed: ".($json['message'] ?? $json['code'] ?? "HTTP {$response->status()}"));
        }

        return $json;
    }
}
