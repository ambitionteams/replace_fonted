<?php

namespace App\Services\Registrars\Drivers;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Registrar;
use App\Models\User;
use App\Services\Registrars\Contact;
use App\Services\Registrars\ManagesDns;
use App\Services\Registrars\RecordParts;
use App\Services\Domains\ChecksAvailability;
use App\Services\Registrars\RegistrarDriver;
use App\Services\Registrars\RegistrarException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * GoDaddy Domains API v1 (https://developer.godaddy.com/doc, OpenAPI domains-v1.json). Production https://api.godaddy.com,
 * OTE https://api.ote-godaddy.com (OTE needs its own OTE key). Auth: the classic key + secret from
 * https://developer.godaddy.com/keys ("Authorization: sso-key KEY:SECRET"), or a Personal Access Token (Bearer) when
 * one is saved. ACCESS: GoDaddy limits the Domains / DNS management API by account (it has asked for 10+ or 50+ domains,
 * or a Discount Domain Club plan; the rule has changed several times). A key on a small account answers
 * 403 ACCESS_DENIED: testConnection() says so. Rate limit 60 requests a minute. Endpoints verified against the spec (2026-12-09):
 *   GET   /v1/domains?limit=1                   connection test
 *   GET   /v1/domains/{domain}                  expires, locked, nameServers, authCode (the EPP code)
 *   PATCH /v1/domains/{domain}                  {locked} / {nameServers}
 *   GET|PUT /v1/domains/{domain}/records        PUT replaces the whole set (we keep GoDaddy's apex NS records)
 *   GET /v1/domains/agreements, POST /v1/domains/purchase, POST /v1/domains/{domain}/transfer, POST /v1/domains/{domain}/renew
 */
class GoDaddyDriver implements ChecksAvailability, ManagesDns, RegistrarDriver
{
    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $this->call('get', 'domains', ['limit' => 1]);

            return ['ok' => true, 'message' => 'Connected to GoDaddy'.($this->registrar->sandbox ? ' OTE.' : '.')];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Domain search: POST /v1/domains/available?checkType=FAST with a JSON list of names (up to 500) ->
     * {"domains": [{"domain", "available"}], "errors": [...]}.
     */
    public function checkAvailability(array $domains): array
    {
        $out = array_fill_keys($domains, null);
        foreach ($this->call('post', 'domains/available?checkType=FAST', array_values($domains))['domains'] ?? [] as $row) {
            $name = strtolower((string) ($row['domain'] ?? ''));
            if (array_key_exists($name, $out) && isset($row['available'])) {
                $out[$name] = (bool) $row['available'];
            }
        }

        return $out;
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        [, $tld] = $domain->parts();
        $this->call('post', 'domains/purchase', array_filter([
            'domain' => $domain->name,
            'consent' => $this->consent(['tlds' => $tld, 'privacy' => 'false']),
            'period' => $years,
            'nameServers' => array_values($nameservers) ?: null,
            'renewAuto' => false,
            'privacy' => false,
        ] + $this->contacts($contact), fn ($v) => $v !== null));
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        [, $tld] = $domain->parts();
        $this->call('post', $this->path($domain).'/transfer', [
            'authCode' => $eppCode,
            'consent' => $this->consent(['tlds' => $tld, 'privacy' => 'false', 'forTransfer' => 'true']),
            'period' => $years,
            'renewAuto' => false,
            'privacy' => false,
        ] + $this->contacts($contact));
    }

    public function renew(Domain $domain, int $years): void
    {
        $this->call('post', $this->path($domain).'/renew', ['period' => $years]);
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        $this->call('patch', $this->path($domain), ['nameServers' => array_values($nameservers)]);
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        $this->call('patch', $this->path($domain), ['locked' => $locked]);
    }

    public function eppCode(Domain $domain): string
    {
        $code = $this->call('get', $this->path($domain))['authCode'] ?? null;
        if (! is_string($code) || $code === '') {
            throw new RegistrarException('GoDaddy did not return an EPP code.');
        }

        return $code;
    }

    public function info(Domain $domain): array
    {
        $data = $this->call('get', $this->path($domain));

        return [
            'expires_at' => ! empty($data['expires']) ? Carbon::parse($data['expires']) : null,
            'locked' => isset($data['locked']) ? (bool) $data['locked'] : null,
            'nameservers' => ($data['nameServers'] ?? null) ?: null,
        ];
    }

    public function setDnsRecords(Domain $domain, Collection $records): void
    {
        $path = $this->path($domain).'/records';
        $hasApexNs = $records->contains(fn (DnsRecord $r) => $r->type === 'NS' && in_array($r->name, ['@', ''], true));
        $keep = $hasApexNs ? [] : array_values(array_filter(
            (array) $this->call('get', $path, ['type' => 'NS']),
            fn ($r) => is_array($r) && ($r['type'] ?? null) === 'NS' && ($r['name'] ?? null) === '@',
        ));

        $this->call('put', $path, array_merge($keep, $records->values()->map(fn (DnsRecord $r) => $this->toRecord($r))->all()));
    }

    private function toRecord(DnsRecord $record): array
    {
        $out = ['type' => $record->type, 'name' => $record->name ?: '@', 'ttl' => RecordParts::ttl($record, 600, 604800)];

        switch ($record->type) {
            case 'MX':
                return $out + ['data' => RecordParts::host($record), 'priority' => (int) ($record->priority ?? 10)];
            case 'SRV':
                $srv = RecordParts::srv($record);

                return array_merge($out, ['name' => $srv['host'], 'data' => $srv['target'], 'service' => $srv['service'], 'protocol' => $srv['protocol'],
                    'priority' => $srv['priority'], 'weight' => $srv['weight'], 'port' => $srv['port']]);
            case 'CNAME':
            case 'NS':
                return $out + ['data' => RecordParts::host($record)];
            default:
                return $out + ['data' => (string) $record->content];
        }
    }

    /** GoDaddy wants the end user's consent to the registry agreements for the TLD. */
    private function consent(array $query): array
    {
        $keys = array_values(array_filter(array_map(fn ($a) => is_array($a) ? ($a['agreementKey'] ?? null) : null, (array) $this->call('get', 'domains/agreements', $query))));

        return ['agreementKeys' => $keys, 'agreedBy' => (string) (request()?->ip() ?: '127.0.0.1'), 'agreedAt' => now()->utc()->toIso8601ZuluString()];
    }

    private function contacts(User $user): array
    {
        $c = Contact::from($user);
        $contact = array_filter([
            'nameFirst' => $c['first_name'], 'nameLast' => $c['last_name'], 'organization' => $c['company'],
            'email' => $c['email'], 'phone' => $c['phone'],
            'addressMailing' => array_filter([
                'address1' => $c['address1'], 'address2' => $c['address2'], 'city' => $c['city'],
                'state' => $c['state'], 'postalCode' => $c['postcode'], 'country' => $c['country'],
            ], fn ($v) => $v !== null && $v !== ''),
        ], fn ($v) => $v !== null && $v !== '');

        return ['contactRegistrant' => $contact, 'contactAdmin' => $contact, 'contactTech' => $contact, 'contactBilling' => $contact];
    }

    private function path(Domain $domain): string
    {
        return 'domains/'.rawurlencode(strtolower($domain->name));
    }

    private function call(string $method, string $path, array $data = []): array
    {
        $token = $this->registrar->credential('api_token');
        $key = $this->registrar->credential('api_key');
        $secret = $this->registrar->credential('api_secret');
        if (! $token && (! $key || ! $secret)) {
            throw new RegistrarException('Save the GoDaddy API key and secret (or a Personal Access Token) at /admin/registrars.');
        }
        $url = ($this->registrar->sandbox ? 'https://api.ote-godaddy.com' : 'https://api.godaddy.com').'/v1/'.$path;
        $headers = ['Authorization' => $token ? 'Bearer '.$token : 'sso-key '.$key.':'.$secret];
        if ($shopper = $this->registrar->credential('shopper_id')) {
            $headers['X-Shopper-Id'] = $shopper;
        }

        try {
            $http = Http::withHeaders($headers)->acceptJson()->timeout(60)->connectTimeout(10);
            $response = $method === 'get' ? $http->get($url, $data) : $http->asJson()->{$method}($url, $data);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach GoDaddy: '.\App\Support\ErrorText::of($e));
        }
        if (! $response->successful()) {
            $code = (string) data_get($response->json(), 'code', '');
            $message = data_get($response->json(), 'message') ?: "HTTP {$response->status()}";
            if ($response->status() === 403 && in_array($code, ['ACCESS_DENIED', 'UNABLE_TO_AUTHENTICATE', ''], true)) {
                $message .= '. GoDaddy only opens the Domains API to qualifying accounts (enough domains or a Discount Domain Club plan); check the key, its environment (production / OTE) and the account eligibility.';
            }
            throw new RegistrarException('GoDaddy '.strtoupper($method).' '.strtok($path, '?').' failed: '.($code !== '' ? "{$code}: " : '').$message);
        }

        return (array) ($response->json() ?? []);
    }
}
