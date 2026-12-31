<?php

namespace App\Services\Registrars\Drivers;

use App\Models\Domain;
use App\Models\Registrar;
use App\Models\User;
use App\Services\Registrars\Contact;
use App\Services\Registrars\ManagesDns;
use App\Services\Registrars\RegistrarDriver;
use App\Services\Registrars\RegistrarException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Epik Domains API v2 (https://docs-userapi.epik.com/v2/, OpenAPI 3.1): https://usersapiv2.epik.com/v2 with
 * "Authorization: Bearer {api key}" (the ?SIGNATURE= query key is deprecated and stops working on 2027-04-27).
 * The calling server's IP must be added under Profile > API Settings, where the key is shown. No sandbox host.
 * Failures answer {"errors": [{code, message, description}]}; registry errors on lock/unlock/name_servers come back
 * inside a 200 with an EPP result code (1000-1999 = ok, Epik's code 3 = already in that state).
 *
 * Verified from the spec: GET users/balance, PUT domains/{d}/name_servers {nses: {ns1..ns10}},
 * PUT domains/{d}/lock | unlock, GET domains/{d}/authcode, GET domains/{d}/info, PUT domains/{d}/records
 * {set_host_records_payload: [{HOST, TYPE, DATA, AUX, TTL}]} (replaces the whole zone; types A, AAAA, CNAME, MX,
 * SRV, TXT, CAA, …: NS is not accepted), POST domains/{d}/create, PUT domains/{d}/renew, POST domains/{d}/transfers_in.
 * Purchases are charged to the Epik account balance.
 */
class EpikDriver implements ManagesDns, RegistrarDriver
{
    private const BASE = 'https://usersapiv2.epik.com/v2/';

    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $balance = $this->call('GET', 'users/balance')['balance']['in-store'] ?? null;

            return ['ok' => true, 'message' => 'Connected to Epik'.($balance !== null ? ". Balance {$balance}." : '.')];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        $c = Contact::from($contact);
        $body = [
            'PERIOD' => $years,
            'idprotection' => true,
            'CONTACTS' => [
                'name' => trim($c['first_name'].' '.$c['last_name']), 'companyname' => (string) $c['company'], 'email' => $c['email'],
                'address1' => $c['address1'], 'city' => $c['city'], 'state' => $c['state'], 'zipcode' => $c['postcode'],
                'country' => $c['country'], 'phonenumber' => $c['phone'],
            ],
        ];
        if (count($nameservers) >= 2) {
            $body['NSES'] = array_values(array_slice($nameservers, 0, 10));
        }
        $this->call('POST', 'domains/'.$domain->name.'/create', $body);
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        $this->call('POST', 'domains/'.$domain->name.'/transfers_in', ['AUTHCODE' => $eppCode, 'PERIOD' => 1]);
    }

    public function renew(Domain $domain, int $years): void
    {
        $this->call('PUT', 'domains/'.$domain->name.'/renew', ['PERIOD' => $years]);
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        $nses = [];
        foreach (array_values(array_slice($nameservers, 0, 10)) as $i => $ns) {
            $nses['ns'.($i + 1)] = $ns;
        }
        $data = $this->call('PUT', 'domains/'.$domain->name.'/name_servers', ['nses' => $nses]);
        $this->assertRegistryOk('name_servers', [$data['data'] ?? []]);
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        $data = $this->call('PUT', 'domains/'.$domain->name.'/'.($locked ? 'lock' : 'unlock'));
        $this->assertRegistryOk($locked ? 'lock' : 'unlock', (array) ($data['data'] ?? []));
    }

    public function eppCode(Domain $domain): string
    {
        $code = $this->call('GET', 'domains/'.$domain->name.'/authcode')['data']['auth_code'] ?? null;
        if (! is_string($code) || $code === '') {
            throw new RegistrarException('Epik did not return an EPP code.');
        }

        return $code;
    }

    public function info(Domain $domain): array
    {
        $data = (array) ($this->call('GET', 'domains/'.$domain->name.'/info')['data'] ?? []);
        $ns = trim((string) ($data['name_servers'] ?? ''));

        return [
            'expires_at' => ! empty($data['expiration_date']) ? Carbon::parse($data['expiration_date']) : null,
            'locked' => isset($data['locked']) ? (bool) $data['locked'] : null,
            'nameservers' => $ns !== '' ? array_map('strtolower', preg_split('/\s+/', $ns)) : null,
        ];
    }

    public function setDnsRecords(Domain $domain, Collection $records): void
    {
        if ($records->contains('type', 'NS')) {
            throw new RegistrarException('Epik DNS does not accept NS records. Remove them or use a DNS provider (Cloudflare / PowerDNS).');
        }
        $payload = $records->values()->map(fn ($r) => [
            'HOST' => $r->name === '' ? '@' : (string) $r->name,
            'TYPE' => $r->type,
            'DATA' => (string) $r->content,
            'AUX' => in_array($r->type, ['MX', 'SRV'], true) ? (int) ($r->priority ?? 10) : 0,
            'TTL' => $r->ttl > 1 ? (int) $r->ttl : 3600,
        ])->all();
        $this->call('PUT', 'domains/'.$domain->name.'/records', ['set_host_records_payload' => $payload]);
    }

    /** @param array<array-key, mixed> $results registry results ({code, message}), possibly keyed by domain */
    private function assertRegistryOk(string $action, array $results): void
    {
        foreach ($results as $result) {
            $code = is_array($result) ? ($result['code'] ?? null) : null;
            if (is_numeric($code) && (int) $code !== 3 && ((int) $code < 1000 || (int) $code >= 2000)) {
                throw new RegistrarException("Epik {$action} failed: ".($result['message'] ?? "registry code {$code}"));
            }
        }
    }

    private function call(string $method, string $path, array $body = []): array
    {
        try {
            $http = Http::withToken((string) $this->registrar->credential('api_key'))->acceptJson()->timeout(60)->connectTimeout(10);
            $response = $method === 'GET' ? $http->get(self::BASE.$path) : $http->asJson()->send($method, self::BASE.$path, ['json' => (object) $body]);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach Epik: '.\App\Support\ErrorText::of($e));
        }

        $json = (array) ($response->json() ?? []);
        if (! $response->successful() || ! empty($json['errors'])) {
            $error = (array) ($json['errors'][0] ?? []);
            $why = trim(($error['message'] ?? '').(! empty($error['description']) ? ': '.$error['description'] : ''));
            throw new RegistrarException('Epik '.$method.' '.preg_replace('#^domains/[^/]+/#', '', $path).' failed: '.($why !== '' ? $why : "HTTP {$response->status()}"));
        }

        return $json;
    }
}
