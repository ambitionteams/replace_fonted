<?php

namespace App\Services\Provisioning\Drivers;

use App\Models\Server;
use App\Models\Service;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServerDriver;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * cPanel & WHM through WHM API 1 (https://api.docs.cpanel.net/whm/introduction):
 *   GET https://host:2087/json-api/<function>?api.version=1   Authorization: whm <user>:<API token>
 * or, when the server is set to root password sign-in (servers.auth_type = password), HTTP Basic root:<password>
 * (WHM accepts Basic auth for root and resellers; an API token is safer: it can be limited and revoked).
 * A call succeeded when metadata.result is 1; metadata.reason carries the error.
 */
class CpanelDriver implements ServerDriver
{
    public function __construct(private readonly Server $server) {}

    public function testConnection(): array
    {
        try {
            $data = $this->call('version');

            return ['ok' => true, 'message' => 'Connected. WHM '.($data['version'] ?? 'version unknown').'.'];
        } catch (ProvisioningException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function createAccount(Service $service, string $package, string $username, string $password, string $email): void
    {
        $this->call('createacct', [
            'username' => $username,
            'domain' => $service->domain,
            'plan' => $package,
            'password' => $password,
            'contactemail' => $email,
        ], post: true); // a form post: the password never sits in an address (server logs, error messages)
    }

    public function suspend(Service $service, string $reason): void
    {
        $this->call('suspendacct', ['user' => $service->username, 'reason' => $reason]);
    }

    public function unsuspend(Service $service): void
    {
        $this->call('unsuspendacct', ['user' => $service->username]);
    }

    public function terminate(Service $service): void
    {
        $this->call('removeacct', ['username' => $service->username]);
    }

    public function changePackage(Service $service, string $package): void
    {
        $this->call('changepackage', ['user' => $service->username, 'pkg' => $package]);
    }

    public function changePassword(Service $service, string $password): void
    {
        // WHM API 1 passwd; db_pass_update keeps the account's MySQL password in step, like cPanel's own form.
        // Sent as a POST form so the password never sits in a URL (web server logs, error messages).
        $this->call('passwd', ['user' => $service->username, 'password' => $password, 'db_pass_update' => 1], post: true);
    }

    public function listPackages(): array
    {
        $names = array_filter(array_map(fn ($pkg) => is_array($pkg) ? (string) ($pkg['name'] ?? '') : '', (array) ($this->call('listpkgs')['pkg'] ?? [])));
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return array_values(array_unique($names));
    }

    public function domainOwner(string $domain): ?string
    {
        return (string) ($this->call('getdomainowner', ['domain' => $domain], timeout: 6)['user'] ?? '') ?: null;
    }

    public function accountStats(): array
    {
        $accounts = (array) ($this->call('listaccts', ['want' => 'user,suspended'])['acct'] ?? []);
        $suspended = count(array_filter($accounts, fn ($a) => is_array($a) && (int) ($a['suspended'] ?? 0) === 1));

        return ['total' => count($accounts), 'active' => count($accounts) - $suspended, 'suspended' => $suspended];
    }

    public function suspensions(array $usernames): array
    {
        $wanted = array_flip(array_map('strtolower', $usernames));
        $out = [];
        foreach ((array) ($this->call('listaccts', ['want' => 'user,suspended'])['acct'] ?? []) as $account) {
            $user = strtolower((string) ($account['user'] ?? ''));
            if (isset($wanted[$user])) {
                $out[$user] = isset($account['suspended']) ? (int) $account['suspended'] === 1 : null;
            }
        }

        return $out;
    }

    public function nameservers(): array
    {
        return self::cleanNameservers((array) ($this->call('get_nameserver_config')['nameservers'] ?? []));
    }

    /** @return list<string> lowercase hostnames, no trailing dot, no blanks or duplicates */
    public static function cleanNameservers(array $names): array
    {
        $out = [];
        foreach ($names as $ns) {
            $ns = rtrim(strtolower(trim(is_string($ns) ? $ns : '')), '.');
            if ($ns !== '' && preg_match('/^[a-z0-9.-]+$/', $ns)) {
                $out[] = $ns;
            }
        }

        return array_values(array_unique($out));
    }

    /** One-time WHM login for staff (whostmgrd session as the server's own user, usually root): no password typed. */
    public function whmLoginUrl(): string
    {
        $data = $this->call('create_user_session', ['user' => $this->server->username ?: 'root', 'service' => 'whostmgrd']);
        if (empty($data['url'])) {
            throw new ProvisioningException('WHM did not return a login URL.');
        }

        return (string) $data['url'];
    }

    public function ssoUrl(Service $service, string $target = 'panel'): string
    {
        // cpaneld = cPanel, webmaild = Webmail (Roundcube) for the account's main mailbox.
        $data = $this->call('create_user_session', ['user' => $service->username, 'service' => $target === 'webmail' ? 'webmaild' : 'cpaneld']);
        if (empty($data['url'])) {
            throw new ProvisioningException('WHM did not return a login URL.');
        }

        return $data['url'];
    }

    /** @return array<string, mixed> the "data" block */
    private function call(string $function, array $params = [], bool $post = false, int $timeout = 60): array
    {
        try {
            $response = $post
                ? $this->http($timeout)->asForm()->post('/json-api/'.$function.'?api.version=1', $params)
                 : $this->http($timeout)->get('/json-api/'.$function, ['api.version' => 1] + $params);
        } catch (Throwable $e) {
            throw new ProvisioningException("Could not reach {$this->server->hostname}: ".\App\Support\ErrorText::of($e));
        }
        if (! $response->successful()) {
            throw new ProvisioningException("WHM answered HTTP {$response->status()} to {$function}.");
        }
        $json = $response->json();
        if ((int) data_get($json, 'metadata.result') !== 1) {
            throw new ProvisioningException("WHM {$function} failed: ".(data_get($json, 'metadata.reason') ?: 'no reason given'));
        }

        return (array) data_get($json, 'data', []);
    }

    private function http(int $timeout = 60): PendingRequest
    {
        $http = Http::baseUrl($this->server->baseUrl());
        $http = $this->server->usesPassword()
            ? $http->withBasicAuth($this->server->username, (string) $this->server->credentials)
            : $http->withHeaders(['Authorization' => 'whm '.$this->server->username.':'.$this->server->credentials]);

        return $http->withOptions(['verify' => $this->server->verify_tls])
            ->acceptJson()->timeout($timeout)->connectTimeout(min(10, $timeout));
    }
}
