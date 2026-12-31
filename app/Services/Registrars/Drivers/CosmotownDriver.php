<?php

namespace App\Services\Registrars\Drivers;

use App\Models\Domain;
use App\Models\Registrar;
use App\Models\User;
use App\Services\Registrars\Contact;
use App\Services\Registrars\RegistrarDriver;
use App\Services\Registrars\RegistrarException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cosmotown reseller API. UNVERIFIED: https://www.cosmotown.com/reseller-api is a script-rendered page that refuses
 * automated reads (HTTP 403), and Cosmotown hands its API reference to resellers on request; no public copy of it
 * could be found (Dec 2026). So the base URL comes from the credentials and every path is kept in the ENDPOINTS
 * map below: align ENDPOINTS, the Bearer auth and the field names with the documentation you receive, then test
 * against your account before going live (the module is flagged experimental). No DNS host-record API is assumed,
 * so it does not implement ManagesDns: DNS changes for a Cosmotown domain become a staff task (DomainOperations).
 */
class CosmotownDriver implements RegistrarDriver
{
    public const ENDPOINTS = [
        'ping' => ['GET', 'account/balance'],
        'register' => ['POST', 'domains/register'],
        'transfer' => ['POST', 'domains/transfer'],
        'renew' => ['POST', 'domains/renew'],
        'nameservers' => ['POST', 'domains/{domain}/nameservers'],
        'lock' => ['POST', 'domains/{domain}/lock'],
        'epp' => ['GET', 'domains/{domain}/authcode'],
        'info' => ['GET', 'domains/{domain}'],
    ];

    public function __construct(private readonly Registrar $registrar) {}

    public function testConnection(): array
    {
        try {
            $this->call('ping');

            return ['ok' => true, 'message' => 'Connected to Cosmotown.'];
        } catch (RegistrarException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function register(Domain $domain, int $years, array $nameservers, User $contact): void
    {
        $this->call('register', null, ['domain' => $domain->name, 'years' => $years, 'nameservers' => $nameservers, 'contact' => Contact::from($contact)]);
    }

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void
    {
        $this->call('transfer', null, ['domain' => $domain->name, 'auth_code' => $eppCode, 'years' => $years, 'contact' => Contact::from($contact)]);
    }

    public function renew(Domain $domain, int $years): void
    {
        $this->call('renew', null, ['domain' => $domain->name, 'years' => $years]);
    }

    public function setNameservers(Domain $domain, array $nameservers): void
    {
        $this->call('nameservers', $domain, ['nameservers' => array_values($nameservers)]);
    }

    public function setLock(Domain $domain, bool $locked): void
    {
        $this->call('lock', $domain, ['locked' => $locked]);
    }

    public function eppCode(Domain $domain): string
    {
        $data = $this->call('epp', $domain);
        $code = $data['auth_code'] ?? $data['authcode'] ?? $data['epp_code'] ?? null;
        if (! is_string($code) || $code === '') {
            throw new RegistrarException('Cosmotown did not return an EPP code.');
        }

        return $code;
    }

    public function info(Domain $domain): array
    {
        $data = $this->call('info', $domain);
        $expiry = $data['expires_at'] ?? $data['expiration_date'] ?? null;

        return [
            'expires_at' => $expiry ? Carbon::parse($expiry) : null,
            'locked' => isset($data['locked']) ? (bool) $data['locked'] : null,
            'nameservers' => $data['nameservers'] ?? null,
        ];
    }

    private function call(string $action, ?Domain $domain = null, array $body = []): array
    {
        $base = rtrim((string) $this->registrar->credential('base_url'), '/');
        if ($base === '' || ! str_starts_with($base, 'https://')) {
            throw new RegistrarException('Set the Cosmotown API base URL (https://…) at /admin/registrars.');
        }
        [$method, $path] = self::ENDPOINTS[$action];
        $url = $base.'/'.str_replace('{domain}', rawurlencode((string) $domain?->name), $path);

        try {
            $http = Http::withToken((string) $this->registrar->credential('api_key'))->acceptJson()->timeout(60)->connectTimeout(10);
            $response = $method === 'GET' ? $http->get($url) : $http->asJson()->post($url, $body);
        } catch (Throwable $e) {
            throw new RegistrarException('Could not reach Cosmotown: '.\App\Support\ErrorText::of($e));
        }
        if (! $response->successful() || data_get($response->json(), 'success') === false) {
            throw new RegistrarException("Cosmotown {$action} failed: ".(data_get($response->json(), 'message') ?: data_get($response->json(), 'error') ?: "HTTP {$response->status()}"));
        }

        return (array) (data_get($response->json(), 'data') ?? $response->json() ?? []);
    }
}
