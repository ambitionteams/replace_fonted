<?php

namespace App\Services\Registrars\Drivers;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Registrar;
use App\Models\User;
use App\Services\Registrars\Contact;
use App\Services\Registrars\ManagesDns;
use App\Services\Registrars\RecordParts;
use App\Services\Registrars\RegistrarDriver;
use App\Services\Registrars\RegistrarException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * name.com CORE API (https://docs.name.com/, OpenAPI namecom.api.yaml v1.37). HTTP Basic with the account username and
 * an API token (Account Settings > Security > API Tokens). Production https://api.name.com, sandbox https://api.dev.name.com
 * (username gets "-test" and needs the separate sandbox token). With two-step verification on, switch
 * "name.com API Access" on in the same Security page. Endpoints verified against the spec (2026-12-09):
 *   GET  /core/v1/hello                                     connection test
 *   GET  /core/v1/domains/{domain}                          expireDate, locked, nameservers
 *   POST /core/v1/domains/{domain}:setNameservers           {nameservers}
 *   POST /core/v1/domains/{domain}:lock | :unlock           {}
 *   GET  /core/v1/domains/{domain}:getAuthCode              {authCode}
 *   GET|POST /core/v1/domains/{domain}/records, DELETE /core/v1/domains/{domain}/records/{id}
 *   POST /core/v1/domains, POST /core/v1/transfers, POST /core/v1/domains/{domain}:renew
 * Premium names need a purchasePrice from Get Pricing; this module sends standard-price orders only.
 */
class NameComDriver implements ManagesDns, RegistrarDriver
{
    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $hello = $this->call('get', 'hello');

            return ['ok' => true, 'message' => 'Connected to name.com'.($this->registrar->sandbox ? ' sandbox' : '').(isset($hello['username']) ? " as {$hello['username']}." : '.')];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        $this->call('post', 'domains', [
            'domain' => array_filter([
                'domainName' => $domain->name,
                'privacyEnabled' => true,
                'nameservers' => array_values($nameservers) ?: null,
                'contacts' => $this->contacts($contact),
            ], fn ($v) => $v !== null),
            'purchaseType' => 'registration',
            'years' => $years,
        ]);
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        $this->call('post', 'transfers', [
            'domainName' => $domain->name,
            'authCode' => $eppCode,
            'privacyEnabled' => true,
            'contacts' => $this->contacts($contact),
        ]);
    }

    public function renew(Domain $domain, int $years): void
    {
        $this->call('post', $this->path($domain).':renew', ['years' => $years]);
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        $this->call('post', $this->path($domain).':setNameservers', ['nameservers' => array_values($nameservers)]);
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        $this->call('post', $this->path($domain).($locked ? ':lock' : ':unlock'), []);
    }

    public function eppCode(Domain $domain): string
    {
        $code = $this->call('get', $this->path($domain).':getAuthCode')['authCode'] ?? null;
        if (! is_string($code) || $code === '') {
            throw new RegistrarException('name.com did not return an EPP code.');
        }

        return $code;
    }

    public function info(Domain $domain): array
    {
        $data = $this->call('get', $this->path($domain));

        return [
            'expires_at' => ! empty($data['expireDate']) ? Carbon::parse($data['expireDate']) : null,
            'locked' => isset($data['locked']) ? (bool) $data['locked'] : null,
            'nameservers' => ($data['nameservers'] ?? null) ?: null,
        ];
    }

    /** name.com has no bulk replace: delete every record in the zone, then create ours. */
    public function setDnsRecords(Domain $domain, Collection $records): void
    {
        $path = $this->path($domain).'/records';
        $existing = [];
        $page = 1;
        do {
            $body = $this->call('get', $path, ['perPage' => 1000, 'page' => $page]);
            $existing = array_merge($existing, (array) ($body['records'] ?? []));
            $page = (int) ($body['nextPage'] ?? 0);
        } while ($page > 1 && $page <= 20);

        foreach ($existing as $record) {
            if (isset($record['id']) && strtoupper((string) ($record['type'] ?? '')) !== 'SOA') {
                $this->call('delete', $path.'/'.(int) $record['id']);
            }
        }
        foreach ($records->values() as $record) {
            $this->call('post', $path, $this->toRecord($record));
        }
    }

    private function toRecord(DnsRecord $record): array
    {
        $out = ['host' => $record->name === '@' ? '' : (string) $record->name, 'type' => $record->type, 'ttl' => RecordParts::ttl($record, 300, 86400)];

        return $out + match ($record->type) {
            'MX' => ['answer' => RecordParts::host($record), 'priority' => (int) ($record->priority ?? 10)],
            'SRV' => ['answer' => trim((string) $record->content), 'priority' => (int) ($record->priority ?? 0)],   // "weight port target"
            'CNAME', 'NS' => ['answer' => RecordParts::host($record)],
            default => ['answer' => (string) $record->content],
        };
    }

    private function contacts(User $user): array
    {
        $c = Contact::from($user);
        $contact = array_filter([
            'firstName' => $c['first_name'], 'lastName' => $c['last_name'], 'companyName' => $c['company'],
            'address1' => $c['address1'], 'address2' => $c['address2'], 'city' => $c['city'], 'state' => $c['state'],
            'zip' => $c['postcode'], 'country' => $c['country'], 'email' => $c['email'], 'phone' => $c['phone'],
        ], fn ($v) => $v !== null && $v !== '');

        return ['registrant' => $contact, 'admin' => $contact, 'tech' => $contact, 'billing' => $contact];
    }

    private function path(Domain $domain): string
    {
        return 'domains/'.rawurlencode(strtolower($domain->name));
    }

    private function call(string $method, string $path, array $data = []): array
    {
        $username = (string) $this->registrar->credential('username');
        $token = (string) $this->registrar->credential('api_token');
        if ($username === '' || $token === '') {
            throw new RegistrarException('Save the name.com username and API token at /admin/registrars.');
        }
        if ($this->registrar->sandbox && ! str_ends_with($username, '-test')) {
            $username .= '-test';
        }
        $url = ($this->registrar->sandbox ? 'https://api.dev.name.com' : 'https://api.name.com').'/core/v1/'.$path;

        try {
            $http = Http::withBasicAuth($username, $token)->acceptJson()->timeout(60)->connectTimeout(10);
            $response = match ($method) {
                'get' => $http->get($url, $data),
                'delete' => $http->delete($url),
                default => $http->asJson()->{$method}($url, $data === [] ? new \stdClass : $data),   // :lock / :unlock take {}
            };
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach name.com: '.\App\Support\ErrorText::of($e));
        }
        if (! $response->successful()) {
            $message = data_get($response->json(), 'message') ?: "HTTP {$response->status()}";
            $details = data_get($response->json(), 'details');
            throw new RegistrarException('name.com '.strtok($path, '/').' request failed: '.$message.(is_string($details) && $details !== '' ? " ({$details})" : ''));
        }

        return (array) ($response->json() ?? []);
    }
}
