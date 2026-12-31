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
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Spaceship API (https://docs.spaceship.dev/), base https://spaceship.dev/api/v1, headers X-Api-Key + X-Api-Secret
 * (create the key in Spaceship > API Manager with scopes domains:read, domains:write, domains:transfer,
 * dnsrecords:read, dnsrecords:write, contacts:write; domains:billing only if you ever automate register / renew).
 * Spaceship has no sandbox. Endpoints verified against the published OpenAPI spec (2026-12-09):
 *   GET    /domains?take&skip                       connection test
 *   GET    /domains/{domain}                        expirationDate, eppStatuses, nameservers.hosts
 *   PUT    /domains/{domain}/nameservers            {provider: custom, hosts}
 *   PUT    /domains/{domain}/transfer/lock          {isLocked}
 *   GET    /domains/{domain}/transfer/auth-code     {authCode, expires}
 *   GET|PUT|DELETE /dns/records/{domain}            custom records (PUT adds/updates only, so stale ones are deleted first)
 *   PUT    /contacts, POST /domains/{domain}, POST /domains/{domain}/transfer, POST /domains/{domain}/renew (async, 202)
 */
class SpaceshipDriver implements ManagesDns, RegistrarDriver
{
    use SetsNameserversAfterwards;

    private const API = 'https://spaceship.dev/api/v1';

    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $this->call('get', 'domains', ['take' => 1, 'skip' => 0]);

            return ['ok' => true, 'message' => 'Connected to Spaceship.'];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        $this->call('post', 'domains/'.$this->name($domain), [
            'autoRenew' => false,
            'years' => $years,
            'privacyProtection' => ['level' => 'high', 'userConsent' => true],
            'contacts' => $this->contacts($contact),
        ]);
        // The order takes no nameservers and is placed in the background: too early = a task for the domain team, not a failure.
        $this->afterRegistration(fn () => $nameservers && $this->setNameservers($domain, $nameservers));
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        $this->call('post', 'domains/'.$this->name($domain).'/transfer', [
            'autoRenew' => false,
            'privacyProtection' => ['level' => 'high', 'userConsent' => true],
            'contacts' => $this->contacts($contact),
            'authCode' => $eppCode,
        ]);
    }

    public function renew(Domain $domain, int $years): void
    {
        $current = $this->call('get', 'domains/'.$this->name($domain))['expirationDate'] ?? null;
        if (! $current) {
            throw new RegistrarException('Spaceship did not return the current expiry date, so the renewal was not sent.');
        }
        $this->call('post', 'domains/'.$this->name($domain).'/renew', ['years' => $years, 'currentExpirationDate' => $current]);
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        $this->call('put', 'domains/'.$this->name($domain).'/nameservers', [
            'provider' => 'custom',
            'hosts' => array_values(array_map(fn ($ns) => strtolower(rtrim(trim($ns), '.')), $nameservers)),
        ]);
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        $this->call('put', 'domains/'.$this->name($domain).'/transfer/lock', ['isLocked' => $locked]);
    }

    public function eppCode(Domain $domain): string
    {
        $code = $this->call('get', 'domains/'.$this->name($domain).'/transfer/auth-code')['authCode'] ?? null;
        if (! is_string($code) || $code === '') {
            throw new RegistrarException('Spaceship did not return an EPP code.');
        }

        return $code;
    }

    public function info(Domain $domain): array
    {
        $data = $this->call('get', 'domains/'.$this->name($domain));
        $statuses = (array) ($data['eppStatuses'] ?? []);

        return [
            'expires_at' => ! empty($data['expirationDate']) ? Carbon::parse($data['expirationDate']) : null,
            'locked' => isset($data['eppStatuses']) ? in_array('clientTransferProhibited', $statuses, true) : null,
            'nameservers' => ($data['nameservers']['hosts'] ?? null) ?: null,
        ];
    }

    public function setDnsRecords(Domain $domain, Collection $records): void
    {
        $path = 'dns/records/'.$this->name($domain);

        $existing = [];
        for ($skip = 0; $skip < 5000; $skip += 500) {
            $page = $this->call('get', $path, ['take' => 500, 'skip' => $skip]);
            $items = (array) ($page['items'] ?? []);
            $existing = array_merge($existing, $items);
            if (count($items) < 500 || count($existing) >= (int) ($page['total'] ?? 0)) {
                break;
            }
        }
        $stale = array_values(array_map(
            fn (array $r) => array_diff_key($r, ['ttl' => 1, 'group' => 1]),
            array_filter($existing, fn ($r) => is_array($r) && ($r['group']['type'] ?? 'custom') === 'custom'),
        ));
        if ($stale !== []) {
            $this->call('delete', $path, $stale);
        }

        $items = $records->values()->map(fn (DnsRecord $r) => $this->toItem($r))->all();
        if ($items !== []) {
            $this->call('put', $path, ['force' => true, 'items' => $items]);
        }
    }

    private function toItem(DnsRecord $record): array
    {
        $item = ['type' => $record->type, 'name' => $record->name ?: '@', 'ttl' => RecordParts::ttl($record, 60, 3600)];

        if ($record->type === 'SRV') {
            $srv = RecordParts::srv($record);

            return array_merge($item, ['name' => $srv['host']], array_diff_key($srv, ['host' => 1]));
        }

        return $item + match ($record->type) {
            'A', 'AAAA' => ['address' => trim((string) $record->content)],
            'CNAME' => ['cname' => RecordParts::host($record)],
            'MX' => ['exchange' => RecordParts::host($record), 'preference' => (int) ($record->priority ?? 10)],
            'NS' => ['nameserver' => RecordParts::host($record)],
            'TXT' => ['value' => (string) $record->content],
            'CAA' => RecordParts::caa($record),
            default => throw new RegistrarException("Spaceship does not accept {$record->type} records through this module."),
        };
    }

    /** One contact for registrant / admin / tech / billing. */
    private function contacts(User $user): array
    {
        $c = Contact::from($user);
        $id = $this->call('put', 'contacts', array_filter([
            'firstName' => $c['first_name'], 'lastName' => $c['last_name'], 'organization' => $c['company'],
            'email' => $c['email'], 'address1' => $c['address1'], 'address2' => $c['address2'], 'city' => $c['city'],
            'country' => $c['country'], 'stateProvince' => $c['state'], 'postalCode' => $c['postcode'], 'phone' => $c['phone'],
        ], fn ($v) => $v !== null && $v !== ''))['contactId'] ?? null;
        if (! $id) {
            throw new RegistrarException('Spaceship did not return a contact ID.');
        }

        return ['registrant' => $id, 'admin' => $id, 'tech' => $id, 'billing' => $id];
    }

    private function name(Domain $domain): string
    {
        return rawurlencode(strtolower($domain->name));
    }

    private function call(string $method, string $path, array $data = []): array
    {
        $key = $this->registrar->credential('api_key');
        $secret = $this->registrar->credential('api_secret');
        if (! $key || ! $secret) {
            throw new RegistrarException('Save the Spaceship API key and API secret at /admin/registrars.');
        }

        try {
            $http = Http::withHeaders(['X-Api-Key' => $key, 'X-Api-Secret' => $secret])->acceptJson()->timeout(60)->connectTimeout(10);
            /** @var Response $response */
            $response = $method === 'get' ? $http->get(self::API.'/'.$path, $data) : $http->asJson()->{$method}(self::API.'/'.$path, $data);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach Spaceship: '.\App\Support\ErrorText::of($e));
        }
        if (! $response->successful()) {
            $detail = data_get($response->json(), 'detail') ?: data_get($response->json(), 'title') ?: "HTTP {$response->status()}";
            throw new RegistrarException("Spaceship {$method} {$path} failed: {$detail}");
        }

        return (array) ($response->json() ?? []);
    }
}
