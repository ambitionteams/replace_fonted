<?php

namespace App\Services\Registrars\Drivers;

use App\Models\Domain;
use App\Models\Registrar;
use App\Models\User;
use App\Services\Domains\ChecksAvailability;
use App\Services\Registrars\ManagesDns;
use App\Services\Registrars\RegistrarDriver;
use App\Services\Registrars\RegistrarException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * ConnectReseller reseller API, checked against "API Documentation v11 (Updated) 04-11-2025"
 * (https://www.connectreseller.com/integration-options/#api -> cr-api-document-v12.pdf). Every call is a GET to
 * https://api.connectreseller.com/ConnectReseller/ESHOP/{command}?APIKey=…; the answer is
 * {"responseMsg": {"statusCode": 200, "message": …}, "responseData": …}. Orders are placed under one customer
 * (client_id in the credentials). The API key must be allowed for the server IP in the ConnectReseller panel.
 *
 * Verified commands and parameters (from the PDF):
 *  checkdomainavailable(websiteName) · domainorder(ProductType=1, Websitename, Duration, IsWhoisProtection, ns1-ns4, Id,
 *  isEnablePremium) · TransferOrder(OrderType=4, Websitename, IsWhoisProtection, AuthCode, Id) · RenewalOrder(OrderType=2,
 *  Websitename, Duration, Id, IsWhoisProtection) · ViewDomain(websiteName) -> domainNameId, expirationDate,
 *  nameserver1-13, isDomainLocked, Authcode, websiteId, dnszoneStatus, dnszoneId · UpdateNameServer(domainNameId,
 *  websiteName, nameServer1-13) · ManageDomainLock(domainNameId, websiteName, isDomainLocked) ·
 *  ViewEPPCode(domainNameId) · ManageDNSRecords(WebsiteId) to switch on DNS · ViewDNSRecord(WebsiteId) ·
 *  AddDNSRecord(DNSZoneID, RecordName, RecordType, RecordValue, RecordPriority, RecordTTL) ·
 *  addsrvrecord(DNSZoneID, RecordName, RecordValue, RecordPriority, RecordWeight, RecordPort, RecordTTL) ·
 *  DeleteDNSRecord(DNSZoneID, DNSZoneRecordID).
 * Unverified (the PDF gives no sample): the expirationDate format (epoch ms and date strings are both accepted), the
 * shape of ViewEPPCode's "DomainSecretKey" answer, and the field names of a ViewDNSRecord row (several spellings are
 * read; with no record id the push stops rather than duplicate records). Test against a live account first.
 */
class ConnectResellerDriver implements ChecksAvailability, ManagesDns, RegistrarDriver
{
    private const BASE = 'https://api.connectreseller.com/ConnectReseller/ESHOP/';

    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $this->call('checkdomainavailable', ['websiteName' => 'connection-test-'.bin2hex(random_bytes(6)).'.com']);

            return ['ok' => true, 'message' => 'Connected to ConnectReseller.'];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Domain search: checkdomainavailable(websiteName), one GET per name, sent concurrently. statusCode 200 means
     * available (testConnection relies on the same); any other answer whose message says the name is taken means
     * registered; everything else is no clear answer.
     */
    public function checkAvailability(array $domains): array
    {
        $key = $this->registrar->credential('api_key');
        if (! $key) {
            throw new RegistrarException('Save the ConnectReseller API key at /admin/registrars.');
        }
        $responses = Http::pool(fn (\Illuminate\Http\Client\Pool $pool) => array_map(
            fn (string $domain) => $pool->as($domain)->timeout((int) config('ambition.domains.timeout', 6))->acceptJson()
                ->get(self::BASE.'checkdomainavailable', ['APIKey' => $key, 'websiteName' => $domain]),
            $domains,
        ));

        $out = [];
        foreach ($domains as $domain) {
            $r = $responses[$domain] ?? null;
            $json = $r instanceof \Illuminate\Http\Client\Response ? $r->json() : null;
            $status = (int) data_get($json, 'responseMsg.statusCode', 0);
            $message = strtolower((string) data_get($json, 'responseMsg.message', ''));
            $out[$domain] = match (true) {
                $status === 200 => true,
                (bool) preg_match('/not available|unavailable|already (registered|taken|exists)|is registered|taken/', $message) => false,
                default => null,
            };
        }

        return $out;
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        $params = [
            'ProductType' => 1, 'Websitename' => $domain->name, 'Duration' => $years,
            'IsWhoisProtection' => 'false', 'Id' => $this->customerId(), 'isEnablePremium' => 0,
        ];
        foreach (array_slice(array_values($nameservers), 0, 4) as $i => $ns) {
            $params['ns'.($i + 1)] = $ns;
        }
        $this->call('domainorder', $params);
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        $this->call('TransferOrder', [
            'OrderType' => 4, 'Websitename' => $domain->name, 'IsWhoisProtection' => 'false',
            'AuthCode' => $eppCode, 'Id' => $this->customerId(),
        ]);
    }

    public function renew(Domain $domain, int $years): void
    {
        $this->call('RenewalOrder', [
            'OrderType' => 2, 'Websitename' => $domain->name, 'Duration' => $years, 'Id' => $this->customerId(), 'IsWhoisProtection' => 'false',
        ]);
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        $params = ['domainNameId' => $this->details($domain)['domainNameId'], 'websiteName' => $domain->name];
        foreach (array_slice(array_values($nameservers), 0, 13) as $i => $ns) {
            $params['nameServer'.($i + 1)] = $ns;
        }
        $this->call('UpdateNameServer', $params);
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        $this->call('ManageDomainLock', [
            'domainNameId' => $this->details($domain)['domainNameId'], 'websiteName' => $domain->name, 'isDomainLocked' => $locked ? 'true' : 'false',
        ]);
    }

    public function eppCode(Domain $domain): string
    {
        $details = $this->details($domain);
        $data = $this->call('ViewEPPCode', ['domainNameId' => $details['domainNameId']]);
        $code = is_array($data)
            ? ($data['DomainSecretKey'] ?? $data['domainSecretKey'] ?? $data['authCode'] ?? $data['Authcode'] ?? null)
            : $data;
        $code = is_string($code) && $code !== '' ? $code : ($details['Authcode'] ?? $details['authCode'] ?? null);
        if (! is_string($code) || $code === '') {
            throw new RegistrarException('ConnectReseller did not return an EPP code.');
        }

        return $code;
    }

    public function info(Domain $domain): array
    {
        $data = $this->details($domain);
        $expiry = $data['expirationDate'] ?? null;
        $ns = [];
        for ($i = 1; $i <= 13; $i++) {
            filled($data["nameserver{$i}"] ?? null) && $ns[] = strtolower((string) $data["nameserver{$i}"]);
        }

        return [
            'expires_at' => is_numeric($expiry) ? Carbon::createFromTimestampMs((int) $expiry) : (is_string($expiry) && $expiry !== '' ? Carbon::parse($expiry) : null),
            'locked' => isset($data['isDomainLocked']) ? filter_var($data['isDomainLocked'], FILTER_VALIDATE_BOOLEAN) : null,
            'nameservers' => $ns ?: null,
        ];
    }

    /** Reconciles the ConnectReseller DNS zone with our records: deletes what is gone, adds what is new. */
    public function setDnsRecords(Domain $domain, Collection $records): void
    {
        $details = $this->details($domain);
        $websiteId = $details['websiteId'] ?? null;
        if (! $websiteId) {
            throw new RegistrarException("ConnectReseller returned no websiteId for {$domain->name}.");
        }
        if (empty($details['dnszoneId'])) {
            $this->call('ManageDNSRecords', ['WebsiteId' => $websiteId]); // switch on ConnectReseller DNS for the domain
            $details = $this->details($domain);
        }
        $zoneId = $details['dnszoneId'] ?? null;
        if (! $zoneId) {
            throw new RegistrarException("ConnectReseller DNS is not active for {$domain->name}.");
        }

        $key = fn (string $name, string $type, string $value) => strtolower(rtrim($name, '.')).'|'.strtoupper($type).'|'.rtrim(trim($value, '"'), '.');
        $wanted = [];
        foreach ($records as $record) {
            $wanted[$key($record->fqdn($domain->name), $record->type, (string) $record->content)] = $record;
        }

        foreach ((array) $this->call('ViewDNSRecord', ['WebsiteId' => $websiteId]) as $row) {
            $row = (array) $row;
            $type = strtoupper((string) ($row['recordType'] ?? $row['RecordType'] ?? $row['type'] ?? ''));
            if ($type === '' || $type === 'SOA' || ($type === 'NS' && ! $this->ownsNs($records))) {
                continue; // keep the zone's SOA / default NS unless we manage NS records ourselves
            }
            $name = (string) ($row['recordName'] ?? $row['RecordName'] ?? $row['name'] ?? '');
            $name = $name === '' || $name === '@' ? $domain->name : (str_ends_with(strtolower(rtrim($name, '.')), strtolower($domain->name)) ? $name : "{$name}.{$domain->name}");
            $k = $key($name, $type, (string) ($row['recordValue'] ?? $row['RecordValue'] ?? $row['content'] ?? ''));
            if (isset($wanted[$k])) {
                unset($wanted[$k]); // already there
                continue;
            }
            $id = $row['dnsZoneRecordId'] ?? $row['DNSZoneRecordID'] ?? $row['dnszoneRecordId'] ?? $row['recordId'] ?? $row['id'] ?? null;
            if (! $id) {
                throw new RegistrarException('ConnectReseller listed a DNS record without an id; nothing was changed.');
            }
            $this->call('DeleteDNSRecord', ['DNSZoneID' => $zoneId, 'DNSZoneRecordID' => $id]);
        }

        foreach ($wanted as $record) {
            $ttl = $record->ttl > 1 ? (int) $record->ttl : 3600;
            if ($record->type === 'SRV') {
                [$weight, $port, $target] = array_pad(preg_split('/\s+/', trim((string) $record->content)), 3, '');
                $this->call('addsrvrecord', [
                    'DNSZoneID' => $zoneId, 'RecordName' => $record->fqdn($domain->name), 'RecordType' => 'SRV', 'RecordValue' => rtrim($target, '.'),
                    'RecordPriority' => (int) $record->priority, 'RecordWeight' => (int) $weight, 'RecordPort' => (int) $port, 'RecordTTL' => $ttl,
                ]);

                continue;
            }
            $this->call('AddDNSRecord', array_filter([
                'DNSZoneID' => $zoneId, 'RecordName' => $record->fqdn($domain->name), 'RecordType' => $record->type,
                'RecordValue' => (string) $record->content, 'RecordTTL' => $ttl,
                'RecordPriority' => $record->type === 'MX' ? (int) ($record->priority ?? 10) : null,
            ], fn ($v) => $v !== null));
        }
    }

    private function ownsNs(Collection $records): bool
    {
        return $records->contains(fn ($r) => $r->type === 'NS');
    }

    private function customerId(): string
    {
        $id = $this->registrar->credential('client_id');
        if (! $id) {
            throw new RegistrarException('Set the ConnectReseller customer ID at /admin/registrars.');
        }

        return $id;
    }

    /** ViewDomain: domainNameId, websiteId, dnszoneId, expiry, nameservers, lock. */
    private function details(Domain $domain): array
    {
        $data = (array) $this->call('ViewDomain', ['websiteName' => $domain->name]);
        if (empty($data['domainNameId'])) {
            throw new RegistrarException("{$domain->name} was not found in the ConnectReseller account.");
        }

        return $data;
    }

    private function call(string $endpoint, array $params): mixed
    {
        try {
            $response = Http::timeout(60)->connectTimeout(10)->acceptJson()
                ->get(self::BASE.$endpoint, ['APIKey' => $this->registrar->credential('api_key')] + $params);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach ConnectReseller: '.\App\Support\ErrorText::of($e));
        }
        $json = $response->json();
        $status = (int) data_get($json, 'responseMsg.statusCode', $response->status());
        if (! $response->successful() || $status !== 200) {
            throw new RegistrarException("ConnectReseller {$endpoint} failed: ".(data_get($json, 'responseMsg.message') ?: "HTTP {$response->status()}"));
        }

        return data_get($json, 'responseData');
    }
}
