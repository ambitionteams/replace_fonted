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
 * ConnectReseller reseller API (https://www.connectreseller.com/api-documentation/). GET requests with APIKey;
 * JSON answer {"responseMsg": {"statusCode": 200, "message": …}, "responseData": …}.
 * Orders are placed under one ConnectReseller customer (client_id in the credentials). Endpoint names follow the
 * public docs at the time of writing: test every action against the sandbox before going live.
 */
class ConnectResellerDriver implements RegistrarDriver
{
    private const BASE = 'https://api.connectreseller.com/ConnectReseller/ESHOP/';

    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $this->call('checkDomainAvailable', ['websiteName' => 'connection-test-'.random_int(1000, 9999).'.com']);

            return ['ok' => true, 'message' => 'Connected to ConnectReseller.'];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        $params = [
            'ProductType' => 1, 'Websitename' => $domain->name, 'Duration' => $years,
            'IsWhoisProtection' => 'false', 'Id' => $this->registrar->credential('client_id'),
        ];
        foreach (array_values($nameservers) as $i => $ns) {
            $params['ns'.($i + 1)] = $ns;
        }
        $this->call('domainorder', $params);
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        $this->call('TransferOrder', [
            'OrderType' => 4, 'Websitename' => $domain->name, 'IsWhoisProtection' => 'false',
            'AuthCode' => $eppCode, 'Id' => $this->registrar->credential('client_id'),
        ]);
    }

    public function renew(Domain $domain, int $years): void
    {
        $this->call('RenewalOrder', ['OrderType' => 2, 'Websitename' => $domain->name, 'Duration' => $years, 'IsWhoisProtection' => 'false']);
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        $params = ['domainNameId' => $this->domainId($domain), 'websiteName' => $domain->name];
        foreach (array_values($nameservers) as $i => $ns) {
            $params['nameServer'.($i + 1)] = $ns;
        }
        $this->call('UpdateNameServer', $params);
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        $this->call('ManageDomainLock', [
            'domainNameId' => $this->domainId($domain), 'websiteName' => $domain->name, 'isDomainLocked' => $locked ? 'true' : 'false',
        ]);
    }

    public function eppCode(Domain $domain): string
    {
        $data = $this->call('ViewEPPCode', ['domainNameId' => $this->domainId($domain), 'websiteName' => $domain->name]);
        $code = is_array($data) ? ($data['authCode'] ?? $data['eppCode'] ?? null) : $data;
        if (! is_string($code) || $code === '') {
            throw new RegistrarException('ConnectReseller did not return an EPP code.');
        }

        return $code;
    }

    public function info(Domain $domain): array
    {
        $data = (array) $this->call('ViewDomain', ['websiteName' => $domain->name]);
        $expiry = $data['expirationDate'] ?? null;

        return [
            'expires_at' => is_numeric($expiry) ? Carbon::createFromTimestampMs((int) $expiry) : (is_string($expiry) ? Carbon::parse($expiry) : null),
            'locked' => isset($data['isDomainLocked']) ? filter_var($data['isDomainLocked'], FILTER_VALIDATE_BOOLEAN) : null,
            'nameservers' => array_values(array_filter([
                $data['nameserver1'] ?? null, $data['nameserver2'] ?? null, $data['nameserver3'] ?? null, $data['nameserver4'] ?? null,
            ])) ?: null,
        ];
    }

    private function domainId(Domain $domain): string
    {
        $data = (array) $this->call('ViewDomain', ['websiteName' => $domain->name]);
        $id = $data['domainNameId'] ?? null;
        if (! $id) {
            throw new RegistrarException("{$domain->name} was not found in the ConnectReseller account.");
        }

        return (string) $id;
    }

    private function call(string $endpoint, array $params): mixed
    {
        try {
            $response = Http::timeout(60)->connectTimeout(10)->acceptJson()
                ->get(self::BASE.$endpoint, ['APIKey' => $this->registrar->credential('api_key')] + $params);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach ConnectReseller: '.$e->getMessage());
        }
        $json = $response->json();
        $status = (int) data_get($json, 'responseMsg.statusCode', $response->status());
        if (! $response->successful() || $status !== 200) {
            throw new RegistrarException("ConnectReseller {$endpoint} failed: ".(data_get($json, 'responseMsg.message') ?: "HTTP {$response->status()}"));
        }

        return data_get($json, 'responseData');
    }
}
