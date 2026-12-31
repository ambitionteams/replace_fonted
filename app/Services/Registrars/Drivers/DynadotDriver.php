<?php

namespace App\Services\Registrars\Drivers;

use App\Models\DnsRecord;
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
 * Dynadot Advanced Domain API (https://www.dynadot.com/domain/api-commands): GET https://api.dynadot.com/api3.json
 * ?key=…&command=…; sandbox https://api-sandbox.dynadot.com/api3.json with a sandbox key. Every answer is one root
 * object ({Command}Response) holding ResponseCode / SuccessCode (0 = ok, -1 = failure), Status and Error.
 * Dynadot marks this API "legacy, scheduled for retirement" in favour of its RESTful v2 API (Bearer key + HMAC
 * X-Signature); its per-endpoint REST reference was not readable, so this driver uses the documented api3 commands.
 * Add the server IP under Tools > API in the Dynadot panel.
 *
 * Verified from the command list: get_account_balance, set_ns, get_ns, domain_info, lock_domain,
 * get_transfer_auth_code (needs the domain unlocked; unlock_domain_for_transfer=1 needs Dynadot's
 * "API skip lock" agreement), set_dns2, register, renew, transfer.
 * set_dns2 only takes a, aaaa, cname, txt, mx (and srv for subdomains, value format undocumented) and one ttl for the
 * whole zone, so SRV, CAA and NS records are refused with a clear message.
 */
class DynadotDriver implements ManagesDns, RegistrarDriver
{
    use SetsNameserversAfterwards;

    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $data = $this->call('get_account_balance');
            $balance = collect($data['BalanceList'] ?? [])->map(fn ($b) => trim(($b['Currency'] ?? '').' '.($b['Amount'] ?? '')))->filter()->implode(', ');

            return ['ok' => true, 'message' => 'Connected to Dynadot'.($this->registrar->sandbox ? ' sandbox' : '').($balance !== '' ? ". Balance {$balance}." : '.')];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        $this->call('register', ['domain' => $domain->name, 'duration' => $years, 'currency' => 'USD']);
        $this->afterRegistration(fn () => $nameservers && $this->setNameservers($domain, $nameservers));
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        $this->call('transfer', ['domain' => $domain->name, 'auth' => $eppCode, 'currency' => 'USD']);
    }

    public function renew(Domain $domain, int $years): void
    {
        $this->call('renew', ['domain' => $domain->name, 'duration' => $years, 'currency' => 'USD']);
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        $params = ['domain' => $domain->name];
        foreach (array_values(array_slice($nameservers, 0, 13)) as $i => $ns) {
            $params["ns{$i}"] = $ns;
        }
        $this->call('set_ns', $params);
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        $locked
            ? $this->call('lock_domain', ['domain' => $domain->name])
            : $this->call('get_transfer_auth_code', ['domain' => $domain->name, 'unlock_domain_for_transfer' => 1]);
    }

    public function eppCode(Domain $domain): string
    {
        $code = $this->call('get_transfer_auth_code', ['domain' => $domain->name])['AuthCode'] ?? null;
        if (! is_string($code) || $code === '') {
            throw new RegistrarException('Dynadot did not return an EPP code. Unlock the domain first.');
        }

        return $code;
    }

    public function info(Domain $domain): array
    {
        $data = $this->call('domain_info', ['domain' => $domain->name]);
        $info = (array) ($data['DomainInfo'] ?? $data['DomainInfoContent']['Domain'] ?? []);
        $ns = array_values(array_filter((array) ($this->call('get_ns', ['domain' => $domain->name])['NsContent'] ?? []), 'is_string'));
        $expires = $info['Expiration'] ?? null;

        return [
            'expires_at' => is_numeric($expires) ? Carbon::createFromTimestampMs((int) $expires) : null,
            'locked' => isset($info['Locked']) ? strtolower((string) $info['Locked']) === 'yes' : null,
            'nameservers' => $ns ? array_map('strtolower', $ns) : null,
        ];
    }

    public function setDnsRecords(Domain $domain, Collection $records): void
    {
        $unsupported = $records->filter(fn (DnsRecord $r) => ! in_array($r->type, ['A', 'AAAA', 'CNAME', 'MX', 'TXT'], true))->pluck('type')->unique();
        if ($unsupported->isNotEmpty()) {
            throw new RegistrarException('Dynadot DNS cannot hold '.$unsupported->implode(', ').' records over the API. Remove them or use a DNS provider (Cloudflare / PowerDNS).');
        }

        $params = ['domain' => $domain->name];
        $main = $sub = 0;
        foreach ($records->values() as $record) {
            $x = $record->type === 'MX' ? (string) ($record->priority ?? 10) : null;
            if ($record->name === '@' || $record->name === '') {
                $params["main_record_type{$main}"] = strtolower($record->type);
                $params["main_record{$main}"] = $record->content;
                if ($x !== null) {
                    $params["main_recordx{$main}"] = $x;
                }
                $main++;
            } else {
                $params["subdomain{$sub}"] = $record->name;
                $params["sub_record_type{$sub}"] = strtolower($record->type);
                $params["sub_record{$sub}"] = $record->content;
                if ($x !== null) {
                    $params["sub_recordx{$sub}"] = $x;
                }
                $sub++;
            }
        }
        if ($main > 20 || $sub > 100) {
            throw new RegistrarException('Dynadot takes at most 20 records on the domain itself and 100 on subdomains.');
        }
        $ttl = $records->pluck('ttl')->filter(fn ($t) => $t > 1)->min();
        if ($ttl) {
            $params['ttl'] = $ttl;   // one TTL for the whole zone: the lowest one asked for
        }
        $this->call('set_dns2', $params);
    }

    private function call(string $command, array $params = []): array
    {
        $url = $this->registrar->sandbox ? 'https://api-sandbox.dynadot.com/api3.json' : 'https://api.dynadot.com/api3.json';
        try {
            $response = Http::acceptJson()->timeout(60)->connectTimeout(10)
                ->get($url, ['key' => (string) $this->registrar->credential('api_key'), 'command' => $command] + $params);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach Dynadot: '.\App\Support\ErrorText::of($e));
        }

        $json = (array) ($response->json() ?? []);
        $root = (array) (reset($json) ?: []);
        $code = $root['ResponseCode'] ?? $root['SuccessCode'] ?? null;
        if (! $response->successful() || $root === [] || (string) $code !== '0' || strtolower((string) ($root['Status'] ?? 'success')) === 'error') {
            throw new RegistrarException("Dynadot {$command} failed: ".($root['Error'] ?? $root['Status'] ?? "HTTP {$response->status()}"));
        }

        return $root;
    }
}
