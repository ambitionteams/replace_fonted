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
use SimpleXMLElement;
use Throwable;

/**
 * Namecheap XML API (https://www.namecheap.com/support/api/methods/). GET .../xml.response?ApiUser&ApiKey&UserName&ClientIp&Command.
 * The calling server's IP must be whitelisted in the Namecheap panel. Namecheap does not return EPP codes over the API:
 * it emails them to the registrant, so eppCode() asks the client to check that inbox.
 */
class NamecheapDriver implements ManagesDns, RegistrarDriver
{
    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $xml = $this->call('namecheap.users.getBalances');
            $balance = (string) ($xml->CommandResponse->UserGetBalancesResult['AvailableBalance'] ?? '');

            return ['ok' => true, 'message' => 'Connected to Namecheap'.($this->registrar->sandbox ? ' sandbox' : '').($balance !== '' ? ". Balance {$balance}." : '.')];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        $this->call('namecheap.domains.create', [
            'DomainName' => $domain->name,
            'Years' => $years,
            'Nameservers' => implode(',', $nameservers),
            'AddFreeWhoisguard' => 'yes',
            'WGEnabled' => 'yes',
        ] + $this->contacts($contact));
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        $this->call('namecheap.domains.transfer.create', ['DomainName' => $domain->name, 'Years' => $years, 'EPPCode' => $eppCode]);
    }

    public function renew(Domain $domain, int $years): void
    {
        $this->call('namecheap.domains.renew', ['DomainName' => $domain->name, 'Years' => $years]);
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        [$sld, $tld] = $domain->parts();
        $this->call('namecheap.domains.dns.setCustom', ['SLD' => $sld, 'TLD' => $tld, 'Nameservers' => implode(',', $nameservers)]);
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        $this->call('namecheap.domains.setRegistrarLock', ['DomainName' => $domain->name, 'LockAction' => $locked ? 'LOCK' : 'UNLOCK']);
    }

    public function eppCode(Domain $domain): string
    {
        throw new RegistrarException('Namecheap emails the EPP code to the registrant email address. Unlock the domain, then check that inbox.');
    }

    public function info(Domain $domain): array
    {
        $xml = $this->call('namecheap.domains.getInfo', ['DomainName' => $domain->name]);
        $result = $xml->CommandResponse->DomainGetInfoResult;
        $expires = (string) ($result->DomainDetails->ExpiredDate ?? '');

        return [
            'expires_at' => $expires !== '' ? Carbon::createFromFormat('m/d/Y', $expires)->startOfDay() : null,
            'nameservers' => array_map('strval', iterator_to_array($result->DnsDetails->Nameserver ?? [], false)) ?: null,
        ];
    }

    public function setDnsRecords(Domain $domain, Collection $records): void
    {
        [$sld, $tld] = $domain->parts();
        $params = ['SLD' => $sld, 'TLD' => $tld];
        foreach ($records->values() as $i => $record) {
            $n = $i + 1;
            $params["HostName{$n}"] = $record->name;
            $params["RecordType{$n}"] = $record->type;
            $params["Address{$n}"] = $record->content;
            $params["TTL{$n}"] = $record->ttl;
            if ($record->type === 'MX') {
                $params["MXPref{$n}"] = $record->priority ?? 10;
                $params['EmailType'] = 'MX';
            }
        }
        $this->call('namecheap.domains.dns.setHosts', $params, post: true);
    }

    private function contacts(User $user): array
    {
        $c = Contact::from($user);
        $out = [];
        foreach (['Registrant', 'Tech', 'Admin', 'AuxBilling'] as $type) {
            $out += [
                "{$type}FirstName" => $c['first_name'], "{$type}LastName" => $c['last_name'],
                "{$type}OrganizationName" => $c['company'], "{$type}Address1" => $c['address1'],
                "{$type}Address2" => $c['address2'], "{$type}City" => $c['city'],
                "{$type}StateProvince" => $c['state'], "{$type}PostalCode" => $c['postcode'],
                "{$type}Country" => $c['country'], "{$type}Phone" => $c['phone'], "{$type}EmailAddress" => $c['email'],
            ];
        }

        return array_filter($out, fn ($v) => $v !== null && $v !== '');
    }

    private function call(string $command, array $params = [], bool $post = false): SimpleXMLElement
    {
        $base = $this->registrar->sandbox ? 'https://api.sandbox.namecheap.com/xml.response' : 'https://api.namecheap.com/xml.response';
        $auth = [
            'ApiUser' => $this->registrar->credential('api_user'),
            'ApiKey' => $this->registrar->credential('api_key'),
            'UserName' => $this->registrar->credential('username') ?? $this->registrar->credential('api_user'),
            'ClientIp' => $this->registrar->credential('client_ip'),
            'Command' => $command,
        ];
        try {
            $http = Http::timeout(60)->connectTimeout(10);
            $response = $post ? $http->asForm()->post($base, $auth + $params) : $http->get($base, $auth + $params);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach Namecheap: '.$e->getMessage());
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($response->body(), SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($previous);
        if (! $xml) {
            throw new RegistrarException("Namecheap answered HTTP {$response->status()} with an unreadable body.");
        }
        if (strtoupper((string) $xml['Status']) !== 'OK') {
            throw new RegistrarException("Namecheap {$command} failed: ".trim((string) ($xml->Errors->Error ?? 'unknown error')));
        }

        return $xml;
    }
}
