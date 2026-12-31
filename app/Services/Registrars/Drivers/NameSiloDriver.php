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
 * NameSilo API (https://www.namesilo.com/api-reference): GET https://www.namesilo.com/api/{operation}?version=1
 * &type=json&key=…; sandbox https://sandbox.namesilo.com/api/ with sandbox credentials from NameSilo support.
 * Answers are {"request": {...}, "reply": {"code": 300, "detail": "success", ...}}; 300, 301 and 302 mean success.
 *
 * The official reference is a JavaScript app that could not be read. The request format and operation names
 * (getAccountBalance, changeNameServers ns1-ns13, getDomainInfo, domainLock, domainUnlock, retrieveAuthCode,
 * dnsListRecords, dnsAddRecord rrtype/rrhost/rrvalue/rrdistance/rrttl, dnsDeleteRecord rrid, registerDomain,
 * renewDomain, transferDomain) are confirmed by the public request-format page and two maintained client
 * libraries. Unverified: the exact JSON shape of getDomainInfo.nameservers and dnsListRecords.resource_record
 * (both shapes are accepted). NameSilo does not return the EPP code: retrieveAuthCode emails it to the
 * administrative contact.
 */
class NameSiloDriver implements ManagesDns, RegistrarDriver
{
    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $reply = $this->call('getAccountBalance');

            return ['ok' => true, 'message' => 'Connected to NameSilo'.($this->registrar->sandbox ? ' sandbox' : '').(isset($reply['balance']) ? ". Balance USD {$reply['balance']}." : '.')];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        $this->call('registerDomain', ['domain' => $domain->name, 'years' => $years, 'private' => 1, 'auto_renew' => 0] + $this->nsParams($nameservers));
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        $this->call('transferDomain', ['domain' => $domain->name, 'auth' => $eppCode, 'private' => 1, 'auto_renew' => 0]);
    }

    public function renew(Domain $domain, int $years): void
    {
        $this->call('renewDomain', ['domain' => $domain->name, 'years' => $years]);
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        $this->call('changeNameServers', ['domain' => $domain->name] + $this->nsParams($nameservers));
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        $this->call($locked ? 'domainLock' : 'domainUnlock', ['domain' => $domain->name]);
    }

    public function eppCode(Domain $domain): string
    {
        $this->call('retrieveAuthCode', ['domain' => $domain->name]);

        throw new RegistrarException('NameSilo emailed the EPP code to the domain\'s administrative contact. Check that inbox.');
    }

    public function info(Domain $domain): array
    {
        $reply = $this->call('getDomainInfo', ['domain' => $domain->name]);
        $ns = $reply['nameservers']['nameserver'] ?? $reply['nameservers'] ?? [];
        $ns = is_array($ns) && (isset($ns['nameserver']) || isset($ns['position'])) ? [$ns] : (array) $ns;
        $names = array_values(array_filter(array_map(fn ($n) => strtolower(is_array($n) ? (string) ($n['nameserver'] ?? '') : (string) $n), $ns)));

        return [
            'expires_at' => ! empty($reply['expires']) ? Carbon::parse($reply['expires']) : null,
            'locked' => isset($reply['locked']) ? strtolower((string) $reply['locked']) === 'yes' : null,
            'nameservers' => $names ?: null,
        ];
    }

    /** NameSilo has no "replace zone" call: delete the listed records, then add ours. */
    public function setDnsRecords(Domain $domain, Collection $records): void
    {
        $existing = $this->call('dnsListRecords', ['domain' => $domain->name])['resource_record'] ?? [];
        $existing = isset($existing['record_id']) ? [$existing] : (array) $existing;
        foreach ($existing as $record) {
            if (! empty($record['record_id'])) {
                $this->call('dnsDeleteRecord', ['domain' => $domain->name, 'rrid' => $record['record_id']]);
            }
        }

        foreach ($records->values() as $record) {
            $params = [
                'domain' => $domain->name,
                'rrtype' => $record->type,
                'rrhost' => $record->name === '@' ? '' : (string) $record->name,
                'rrvalue' => (string) $record->content,
                'rrttl' => $record->ttl > 1 ? max(3600, (int) $record->ttl) : 7207,   // NameSilo minimum TTL is 3600
            ];
            if (in_array($record->type, ['MX', 'SRV'], true)) {
                $params['rrdistance'] = (int) ($record->priority ?? 10);
            }
            $this->call('dnsAddRecord', $params);
        }
    }

    private function nsParams(array $nameservers): array
    {
        $out = [];
        foreach (array_values(array_slice($nameservers, 0, 13)) as $i => $ns) {
            $out['ns'.($i + 1)] = $ns;
        }

        return $out;
    }

    private function call(string $operation, array $params = []): array
    {
        $base = $this->registrar->sandbox ? 'https://sandbox.namesilo.com/api/' : 'https://www.namesilo.com/api/';
        try {
            $response = Http::acceptJson()->timeout(60)->connectTimeout(10)
                ->get($base.$operation, ['version' => 1, 'type' => 'json', 'key' => (string) $this->registrar->credential('api_key')] + $params);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach NameSilo: '.\App\Support\ErrorText::of($e));
        }

        $reply = (array) data_get($response->json(), 'reply', []);
        if (! $response->successful() || ! in_array((int) ($reply['code'] ?? 0), [300, 301, 302], true)) {
            throw new RegistrarException("NameSilo {$operation} failed: ".($reply['detail'] ?? "HTTP {$response->status()}"));
        }

        return $reply;
    }
}
