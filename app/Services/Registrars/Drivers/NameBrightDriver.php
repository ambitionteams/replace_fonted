<?php

namespace App\Services\Registrars\Drivers;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Registrar;
use App\Models\User;
use App\Services\Registrars\ManagesDns;
use App\Services\Registrars\RegistrarDriver;
use App\Services\Registrars\RegistrarException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * NameBright public REST API (https://www.namebright.com/api, OpenAPI at
 * https://api.namebright.com/documentation/current/doc.json): https://api.namebright.com with a Bearer token from
 * POST /auth/token (grant_type=client_credentials, client_id, client_secret: create an API application in the
 * NameBright account). Errors are RFC 7807 problem documents (title / detail / errors). No sandbox host.
 * Access needs a pre-funded balance and the API Access Terms accepted.
 *
 * Verified from the spec: POST auth/token, GET account, GET|PUT domains/{d} (locked, authCode, expirationDate),
 * PUT domains/{d}/nameservers {nameServers: []}, GET domains/{d}/nameservers, GET domains/{d}/hostrecords/all,
 * POST domains/{d}/hostrecords/{a|aaaa|cname|mx|txt|srv}, DELETE domains/{d}/hostrecords/{type}/{id},
 * POST purchase/register, POST purchase/renew. Host records have no TTL and only A, AAAA, CNAME, MX, TXT, SRV.
 * There is no inbound transfer call (only NameBright-to-NameBright pushes), so transfers are done by hand.
 */
class NameBrightDriver implements ManagesDns, RegistrarDriver
{
    use SetsNameserversAfterwards;

    private const BASE = 'https://api.namebright.com/';

    /** Host record type => [path segment, list key in hostrecords/all, value field]. */
    private const TYPES = [
        'A' => ['a', 'aRecords', 'ipV4Address'],
        'AAAA' => ['aaaa', 'aaaaRecords', 'ipV6Address'],
        'CNAME' => ['cname', 'cnameRecords', 'redirectDomain'],
        'MX' => ['mx', 'mxRecords', 'mailServer'],
        'TXT' => ['txt', 'txtRecords', 'textRecord'],
        'SRV' => ['srv', 'srvRecords', 'target'],
    ];

    private ?string $token = null;

    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $account = $this->call('GET', 'account');
            $balance = data_get($account, 'wallet.fundedAccount.fundedBalance') ?? data_get($account, 'wallet.fundedAccount.balance') ?? ($account['accountBalance'] ?? null);

            return ['ok' => true, 'message' => 'Connected to NameBright'.($balance !== null ? ". Balance USD {$balance}." : '.')];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        $this->call('POST', 'purchase/register', ['domainName' => $domain->name, 'years' => $years]);
        $this->afterRegistration(fn () => $nameservers && $this->setNameservers($domain, $nameservers));
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        throw new RegistrarException('NameBright transfers are done by hand: start the transfer in the NameBright panel, then press "Mark active".');
    }

    public function renew(Domain $domain, int $years): void
    {
        $this->call('POST', 'purchase/renew', ['domainName' => $domain->name, 'years' => $years]);
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        $this->call('PUT', 'domains/'.$domain->name.'/nameservers', ['nameServers' => array_values($nameservers)]);
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        $this->call('PUT', 'domains/'.$domain->name, ['locked' => $locked]);
    }

    public function eppCode(Domain $domain): string
    {
        $code = $this->call('GET', 'domains/'.$domain->name)['authCode'] ?? null;
        if (! is_string($code) || $code === '') {
            throw new RegistrarException('NameBright did not return an EPP code. Unlock the domain first.');
        }

        return $code;
    }

    public function info(Domain $domain): array
    {
        $data = $this->call('GET', 'domains/'.$domain->name);
        $ns = $this->call('GET', 'domains/'.$domain->name.'/nameservers')['nameServers'] ?? null;

        return [
            'expires_at' => ! empty($data['expirationDate']) ? Carbon::parse($data['expirationDate']) : null,
            'locked' => isset($data['locked']) ? (bool) $data['locked'] : null,
            'nameservers' => is_array($ns) && $ns ? array_values(array_map(fn ($n) => strtolower((string) $n), $ns)) : null,
        ];
    }

    /** NameBright has no "replace zone" call: delete every host record, then add ours (TTL is not settable). */
    public function setDnsRecords(Domain $domain, Collection $records): void
    {
        $unsupported = $records->reject(fn (DnsRecord $r) => isset(self::TYPES[$r->type]))->pluck('type')->unique();
        if ($unsupported->isNotEmpty()) {
            throw new RegistrarException('NameBright DNS cannot hold '.$unsupported->implode(', ').' records. Remove them or use a DNS provider (Cloudflare / PowerDNS).');
        }

        $existing = $this->call('GET', 'domains/'.$domain->name.'/hostrecords/all');
        foreach (self::TYPES as [$segment, $listKey]) {
            foreach ((array) ($existing[$listKey] ?? []) as $record) {
                if (isset($record['recordId'])) {
                    $this->call('DELETE', 'domains/'.$domain->name.'/hostrecords/'.$segment.'/'.rawurlencode((string) $record['recordId']));
                }
            }
        }

        foreach ($records->values() as $record) {
            [$segment, , $field] = self::TYPES[$record->type];
            $sub = $record->name === '' ? '@' : (string) $record->name;
            if ($record->type === 'SRV') {
                // DnsRecord SRV: name "_sip._tcp[.sub]", content "weight port target", priority separately.
                [$service, $protocol] = array_pad(explode('.', $sub, 3), 2, '');
                $rest = explode('.', $sub, 3)[2] ?? '';
                [$weight, $port, $target] = array_pad(preg_split('/\s+/', trim((string) $record->content), 3), 3, '');
                $body = ['subdomain' => $rest !== '' ? $rest : null, 'service' => ltrim($service, '_'), 'protocol' => ltrim($protocol, '_'),
                    'priority' => (int) ($record->priority ?? 10), 'weight' => (int) $weight, 'port' => (int) $port, 'target' => rtrim($target, '.')];
            } else {
                $body = ['subdomain' => $sub, $field => (string) $record->content];
                if ($record->type === 'MX') {
                    $body['priority'] = (int) ($record->priority ?? 10);
                }
            }
            $this->call('POST', 'domains/'.$domain->name.'/hostrecords/'.$segment, $body);
        }
    }

    private function token(): string
    {
        if ($this->token !== null) {
            return $this->token;
        }
        try {
            $response = Http::asForm()->acceptJson()->timeout(30)->connectTimeout(10)->post(self::BASE.'auth/token', [
                'grant_type' => 'client_credentials',
                'client_id' => (string) $this->registrar->credential('client_id'),
                'client_secret' => (string) $this->registrar->credential('client_secret'),
            ]);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach NameBright: '.\App\Support\ErrorText::of($e));
        }
        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new RegistrarException('NameBright refused the API credentials: '.$this->reason($response));
        }

        return $this->token = $token;
    }

    private function call(string $method, string $path, array $body = []): array
    {
        $token = $this->token();
        try {
            $http = Http::withToken($token)->acceptJson()->timeout(60)->connectTimeout(10);
            $response = match ($method) {
                'GET' => $http->get(self::BASE.$path),
                'DELETE' => $http->delete(self::BASE.$path),
                default => $http->asJson()->send($method, self::BASE.$path, ['json' => (object) $body]),
            };
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach NameBright: '.\App\Support\ErrorText::of($e));
        }
        if (! $response->successful()) {
            throw new RegistrarException('NameBright '.$method.' '.preg_replace('#^domains/[^/]+/?#', 'domain/', $path).' failed: '.$this->reason($response));
        }

        return (array) ($response->json() ?? []);
    }

    private function reason(Response $response): string
    {
        $json = (array) ($response->json() ?? []);
        $errors = collect((array) ($json['errors'] ?? []))->flatten()->filter(fn ($e) => is_string($e))->implode(' ');

        return trim(($json['detail'] ?? $json['title'] ?? $json['error_description'] ?? $json['error'] ?? '').' '.$errors) ?: "HTTP {$response->status()}";
    }
}
