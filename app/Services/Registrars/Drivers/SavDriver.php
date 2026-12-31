<?php

namespace App\Services\Registrars\Drivers;

use App\Models\Domain;
use App\Models\Registrar;
use App\Models\User;
use App\Services\Registrars\RegistrarDriver;
use App\Services\Registrars\RegistrarException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sav.com "Sav Domain APIs v1" (Postman collection https://documenter.getpostman.com/view/9688716/TzzANHFJ):
 * GET https://api.sav.com/domains_api_v1/{command} with the key in an "APIKEY" header. Sav issues keys and
 * whitelists the calling server's IP on request (support@sav.com). HTTP 200 = ok, 400 = failed (error_message),
 * 401 = bad key or IP not whitelisted. No sandbox.
 *
 * The collection only offers: get_active_domains_in_account, update_domain_nameservers (domain_name, ns_1, ns_2, …),
 * update_domain_auto_renewal, update_domain_privacy, update_domain_whois_contacts, submit_auth_code_for_pending_transfer_in,
 * get_domain_pricing and marketplace calls. There is no DNS record, registrar lock, EPP code, register, renew or
 * transfer call, so those are refused with a "do it in the Sav panel" message (Sav does not implement ManagesDns).
 * Unverified: the collection has no example responses, so the fields of get_active_domains_in_account used by info()
 * (domain_name, expiration date, nameservers, lock) are guesses that accept several spellings.
 */
class SavDriver implements RegistrarDriver
{
    private const BASE = 'https://api.sav.com/domains_api_v1/';

    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $this->call('get_active_domains_in_account');

            return ['ok' => true, 'message' => 'Connected to Sav.'];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        throw new RegistrarException('Sav registrations are done by hand at sav.com (the API has no register call). Then press "Mark active".');
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        throw new RegistrarException('Sav transfers are done by hand at sav.com (the API has no transfer call). Then press "Mark active".');
    }

    public function renew(Domain $domain, int $years): void
    {
        throw new RegistrarException('Sav renewals are done by hand at sav.com (the API has no renew call). Then press "Mark renewed".');
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        $params = ['domain_name' => $domain->name];
        foreach (array_values($nameservers) as $i => $ns) {
            $params['ns_'.($i + 1)] = $ns;
        }
        $this->call('update_domain_nameservers', $params);
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        throw new RegistrarException('The Sav API has no registrar lock call. Change the lock in the Sav panel.');
    }

    public function eppCode(Domain $domain): string
    {
        throw new RegistrarException('The Sav API has no EPP code call. Unlock the domain and copy the code from the Sav panel.');
    }

    public function info(Domain $domain): array
    {
        $data = $this->call('get_active_domains_in_account');
        $list = $data['domains'] ?? $data['data'] ?? $data['response'] ?? $data;
        $row = collect(is_array($list) ? $list : [])->first(fn ($d) => is_array($d) && strtolower((string) ($d['domain_name'] ?? $d['domain'] ?? $d['name'] ?? '')) === strtolower($domain->name));
        if (! $row) {
            throw new RegistrarException("Sav does not list {$domain->name} as an active domain in this account.");
        }
        $expiry = $row['expiration_date'] ?? $row['expires_at'] ?? $row['expiry_date'] ?? $row['expiration'] ?? null;
        $ns = $row['nameservers'] ?? array_values(array_filter(array_map(fn ($i) => $row['ns_'.$i] ?? null, range(1, 13))));
        $lock = $row['locked'] ?? $row['transfer_lock'] ?? $row['registrar_lock'] ?? null;

        return [
            'expires_at' => $expiry ? Carbon::parse($expiry) : null,
            'locked' => $lock === null ? null : filter_var($lock, FILTER_VALIDATE_BOOLEAN),
            'nameservers' => is_array($ns) && $ns ? array_map(fn ($n) => strtolower((string) $n), $ns) : null,
        ];
    }

    private function call(string $command, array $params = []): array
    {
        try {
            $response = Http::withHeaders(['APIKEY' => (string) $this->registrar->credential('api_key')])
                ->acceptJson()->timeout(60)->connectTimeout(10)->get(self::BASE.$command, $params);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach Sav: '.\App\Support\ErrorText::of($e));
        }
        $json = (array) ($response->json() ?? []);
        if (! $response->successful() || ! empty($json['error_message'])) {
            $why = $json['error_message'] ?? ($response->status() === 401 ? 'API key is invalid or this server\'s IP is not whitelisted' : "HTTP {$response->status()}");
            throw new RegistrarException("Sav {$command} failed: {$why}");
        }

        return $json;
    }
}
