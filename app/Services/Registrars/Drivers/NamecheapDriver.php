<?php

namespace App\Services\Registrars\Drivers;

use App\Models\Domain;
use App\Models\Registrar;
use App\Models\User;
use App\Services\Domains\ChecksAvailability;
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
 * Namecheap XML API (https://www.namecheap.com/support/api/intro/).
 * POST application/x-www-form-urlencoded to https://api.namecheap.com/xml.response (sandbox:
 * https://api.sandbox.namecheap.com/xml.response) with ApiUser, ApiKey, UserName, ClientIp and Command, the way
 * Namecheap's own SDK (github.com/namecheap/go-namecheap-sdk) sends every call. The calling server's IP must be
 * whitelisted in Namecheap > Profile > Tools > API access (and the sandbox account separately).
 *
 * Verified against that SDK (namecheap.com blocks automated reads of its docs pages):
 *  - domains.dns.setCustom: SLD, TLD, Nameservers (comma-separated, at least two) -> DomainDNSSetCustomResult[Updated]
 *  - domains.dns.setHosts: SLD, TLD, EmailType, per record HostNameN / RecordTypeN / AddressN / TTLN (60..60000) /
 *    MXPrefN (required for MX). Replaces the whole host list; MX records are kept only with EmailType=MX. Record types:
 *    A, AAAA, ALIAS, CAA, CNAME, MX, MXE, NS, TXT, URL, URL301, FRAME. It only takes effect while the domain uses
 *    Namecheap BasicDNS (domains.dns.setDefault).
 *  - domains.getInfo: DomainName -> DomainGetInfoResult > DomainDetails > ExpiredDate (m/d/Y), DnsDetails > Nameserver
 *  - domains.getRegistrarLock: DomainName -> DomainGetRegistrarLockResult[RegistrarLockStatus]
 *  - domains.setRegistrarLock: DomainName, LockAction LOCK|UNLOCK -> DomainSetRegistrarLockResult[IsSuccess]
 *  - domains.transfer.create: DomainName, Years, EPPCode
 * Unverified: CAA records are sent as one Address ("0 issue \"letsencrypt.org\""); Namecheap also documents
 * request-level Flag/Tag parameters. SRV is not in the setHosts record types, so SRV records are skipped.
 * Namecheap has no API to read the EPP code: it emails it to the registrant, so eppCode() says so.
 */
class NamecheapDriver implements ChecksAvailability, ManagesDns, RegistrarDriver
{
    public const HOST_TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'CAA', 'NS'];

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

    /**
     * Domain search: namecheap.domains.check, DomainList (comma separated, up to 50) ->
     * DomainCheckResult[Domain, Available, IsPremiumName]. Premium names have their own price: no clear answer.
     */
    public function checkAvailability(array $domains): array
    {
        $out = array_fill_keys($domains, null);
        foreach (array_chunk($domains, 50) as $chunk) {
            $xml = $this->call('namecheap.domains.check', ['DomainList' => implode(',', $chunk)]);
            foreach ($xml->CommandResponse->DomainCheckResult ?? [] as $row) {
                $name = strtolower((string) $row['Domain']);
                if (array_key_exists($name, $out)) {
                    $out[$name] = strtolower((string) $row['IsPremiumName']) === 'true' ? null : strtolower((string) $row['Available']) === 'true';
                }
            }
        }

        return $out;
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
        $nameservers = array_values(array_filter($nameservers));
        if (count($nameservers) < 2) {
            throw new RegistrarException('Namecheap needs at least two nameservers.');
        }
        [$sld, $tld] = $domain->parts();
        $xml = $this->call('namecheap.domains.dns.setCustom', ['SLD' => $sld, 'TLD' => $tld, 'Nameservers' => implode(',', $nameservers)]);
        $this->assertTrue($xml->CommandResponse->DomainDNSSetCustomResult['Updated'] ?? null, 'setCustom');
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        $xml = $this->call('namecheap.domains.setRegistrarLock', ['DomainName' => $domain->name, 'LockAction' => $locked ? 'LOCK' : 'UNLOCK']);
        $this->assertTrue($xml->CommandResponse->DomainSetRegistrarLockResult['IsSuccess'] ?? null, 'setRegistrarLock');
    }

    public function eppCode(Domain $domain): string
    {
        throw new RegistrarException('Namecheap emails the EPP code to the registrant email address. Unlock the domain, then check that inbox.');
    }

    public function info(Domain $domain): array
    {
        $xml = $this->call('namecheap.domains.getInfo', ['DomainName' => $domain->name]);
        $result = $xml->CommandResponse->DomainGetInfoResult;
        $expires = trim((string) ($result->DomainDetails->ExpiredDate ?? ''));
        $lock = $this->call('namecheap.domains.getRegistrarLock', ['DomainName' => $domain->name])
            ->CommandResponse->DomainGetRegistrarLockResult['RegistrarLockStatus'] ?? null;

        return [
            'expires_at' => $expires !== '' ? $this->date($expires) : null,
            'locked' => $lock !== null ? strtolower((string) $lock) === 'true' : null,
            'nameservers' => array_map(fn ($ns) => strtolower((string) $ns), iterator_to_array($result->DnsDetails->Nameserver ?? [], false)) ?: null,
        ];
    }

    public function setDnsRecords(Domain $domain, Collection $records): void
    {
        [$sld, $tld] = $domain->parts();
        $params = ['SLD' => $sld, 'TLD' => $tld];
        $n = 0;
        foreach ($records as $record) {
            if (! in_array($record->type, self::HOST_TYPES, true)) {
                continue; // SRV: not accepted by setHosts
            }
            $n++;
            $params["HostName{$n}"] = $record->name === '' ? '@' : $record->name;
            $params["RecordType{$n}"] = $record->type;
            $params["Address{$n}"] = $record->content;
            $params["TTL{$n}"] = $record->ttl > 1 ? max(60, min(60000, (int) $record->ttl)) : 1800; // 1 = "Auto"
            if ($record->type === 'MX') {
                $params["MXPref{$n}"] = $record->priority ?? 10;
                $params['EmailType'] = 'MX'; // MX hosts are only kept with EmailType=MX
            }
        }
        $xml = $this->call('namecheap.domains.dns.setHosts', $params);
        $this->assertTrue($xml->CommandResponse->DomainDNSSetHostsResult['IsSuccess'] ?? null, 'setHosts');
    }

    private function date(string $value): Carbon
    {
        try {
            return Carbon::createFromFormat('!n/j/Y', $value);
        } catch (Throwable) {
            return Carbon::parse($value)->startOfDay();
        }
    }

    /** Result attributes such as Updated / IsSuccess: an explicit "false" means Namecheap did not apply the change. */
    private function assertTrue(mixed $flag, string $command): void
    {
        if ($flag !== null && strtolower((string) $flag) === 'false') {
            throw new RegistrarException("Namecheap {$command} was not applied.");
        }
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

    private function call(string $command, array $params = []): SimpleXMLElement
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
            $response = Http::timeout(60)->connectTimeout(10)->asForm()->post($base, $auth + $params);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach Namecheap: '.\App\Support\ErrorText::of($e));
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($response->body(), SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($previous);
        if (! $xml) {
            throw new RegistrarException("Namecheap answered HTTP {$response->status()} with an unreadable body.");
        }
        if (strtoupper((string) $xml['Status']) !== 'OK') {
            $error = trim((string) ($xml->Errors->Error ?? 'unknown error'));
            throw new RegistrarException("Namecheap {$command} failed: {$error}".$this->hint($error));
        }

        return $xml;
    }

    /** Plain next step for the errors staff usually hit (sandbox switch on with a live key, wrong user, IP). */
    private function hint(string $error): string
    {
        if (stripos($error, 'API Key is invalid') !== false || stripos($error, 'API access has not been enabled') !== false) {
            return $this->registrar->sandbox
                ? '. Sandbox is switched on: the sandbox is a separate account (sandbox.namecheap.com) with its own key. Switch Sandbox off to use your live API key.'
                : '. Check that API user and Account username are your Namecheap login name (not your email) and the key is the current one.';
        }
        if (preg_match('/\bIP\b/i', $error)) {
            return '. Add this server\'s IP under Namecheap > Profile > Tools > API access > Whitelisted IPs and enter the same IP in "Whitelisted server IP".';
        }

        return '';
    }
}
