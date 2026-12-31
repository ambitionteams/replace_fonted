<?php

namespace App\Services\Provisioning\Drivers;

use App\Models\Server;
use App\Models\Service;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\ServerDriver;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * DirectAdmin legacy CMD_API_* endpoints (https://docs.directadmin.com/developer/api/), HTTP basic auth with the
 * admin/reseller username and a login key. Responses are url-encoded: error=0 means success, details in "text"/"details".
 * Single sign-on uses the login-as URL endpoint of DirectAdmin 1.62+ (/api/login-as/url); verify it on your version.
 */
class DirectAdminDriver implements ServerDriver
{
    public function __construct(private readonly Server $server) {}

    public function testConnection(): array
    {
        try {
            $this->post('CMD_API_SHOW_USERS');

            return ['ok' => true, 'message' => 'Connected to DirectAdmin.'];
        } catch (ProvisioningException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function createAccount(Service $service, string $package, string $username, string $password, string $email): void
    {
        $this->post('CMD_API_ACCOUNT_USER', [
            'action' => 'create', 'add' => 'Submit', 'username' => $username, 'email' => $email,
            'passwd' => $password, 'passwd2' => $password, 'domain' => $service->domain, 'package' => $package,
            'ip' => $this->server->ip_address, 'notify' => 'no',
        ]);
    }

    public function suspend(Service $service, string $reason): void
    {
        $this->post('CMD_API_SELECT_USERS', ['location' => 'CMD_SELECT_USERS', 'suspend' => 'Suspend', 'select0' => $service->username]);
    }

    public function unsuspend(Service $service): void
    {
        $this->post('CMD_API_SELECT_USERS', ['location' => 'CMD_SELECT_USERS', 'dounsuspend' => 'Unsuspend', 'select0' => $service->username]);
    }

    public function terminate(Service $service): void
    {
        $this->post('CMD_API_SELECT_USERS', ['confirmed' => 'Confirm', 'delete' => 'yes', 'select0' => $service->username]);
    }

    public function changePackage(Service $service, string $package): void
    {
        $this->post('CMD_API_MODIFY_USER', ['action' => 'package', 'user' => $service->username, 'package' => $package]);
    }

    public function changePassword(Service $service, string $password): void
    {
        $this->post('CMD_API_USER_PASSWD', ['username' => $service->username, 'passwd' => $password, 'passwd2' => $password]);
    }

    public function listPackages(): array
    {
        $names = array_filter(array_map('strval', (array) ($this->post('CMD_API_PACKAGES_USER')['list'] ?? [])));
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return array_values(array_unique($names));
    }

    /** DirectAdmin admin settings carry ns1 / ns2. */
    public function nameservers(): array
    {
        $settings = $this->post('CMD_API_ADMIN_SETTINGS');

        return CpanelDriver::cleanNameservers([$settings['ns1'] ?? '', $settings['ns2'] ?? '']);
    }

    /** The user list has no suspended flag: each account's own settings (user.conf) say suspended=yes / no. */
    public function suspensions(array $usernames): array
    {
        $there = array_map(fn ($u) => strtolower((string) $u), (array) ($this->post('CMD_API_SHOW_USERS')['list'] ?? []));
        $out = [];
        foreach (array_intersect(array_unique(array_map('strtolower', $usernames)), $there) as $user) {
            $flag = strtolower((string) ($this->post('CMD_API_SHOW_USER_CONFIG', ['user' => $user], 10)['suspended'] ?? ''));
            $out[$user] = match ($flag) {
                'yes' => true, 'no' => false, default => null
            };
        }

        return $out;
    }

    public function domainOwner(string $domain): ?string
    {
        // "shop.in=user&...": read from the raw list, because parse_str() would turn the dots into underscores.
        $response = $this->http(6)->asForm()->post('/CMD_API_DOMAIN_OWNERS');
        if (! $response->successful()) {
            throw new ProvisioningException("DirectAdmin answered HTTP {$response->status()} to CMD_API_DOMAIN_OWNERS.");
        }
        foreach (explode('&', trim($response->body())) as $pair) {
            [$name, $user] = array_map('urldecode', explode('=', $pair, 2) + ['', '']);
            if (strtolower($name) === $domain && $user !== '') {
                return $user;
            }
        }

        return null;
    }

    /** DirectAdmin's user list has no suspended flag, so only the total is known. */
    public function accountStats(): array
    {
        $users = array_filter(array_map('strval', (array) ($this->post('CMD_API_SHOW_USERS')['list'] ?? [])));

        return ['total' => count($users), 'active' => null, 'suspended' => null];
    }

    public function ssoUrl(Service $service, string $target = 'panel'): string
    {
        try {
            // Webmail: DirectAdmin has no separate webmail session, so land on the account's email page (Roundcube link).
            $response = $this->http()->asJson()->post('/api/login-as/url?username='.urlencode((string) $service->username), [
                'expiry' => '5m',
            ] + ($target === 'webmail' ? ['redirect-url' => '/evo/user/email/accounts'] : []));
        } catch (Throwable $e) {
            throw new ProvisioningException("Could not reach {$this->server->hostname}: ".\App\Support\ErrorText::of($e));
        }
        $url = $response->successful() ? $response->json('url') : null;
        if (! $url) {
            throw new ProvisioningException('DirectAdmin did not return a login URL (needs DirectAdmin 1.62 or newer).');
        }

        return $url;
    }

    private function post(string $command, array $params = [], int $timeout = 60): array
    {
        try {
            $response = $this->http($timeout)->asForm()->post('/'.$command, $params);
        } catch (Throwable $e) {
            throw new ProvisioningException("Could not reach {$this->server->hostname}: ".\App\Support\ErrorText::of($e));
        }

        return $this->parse($command, $response);
    }

    private function parse(string $command, Response $response): array
    {
        if (! $response->successful()) {
            throw new ProvisioningException("DirectAdmin answered HTTP {$response->status()} to {$command}.");
        }
        parse_str(trim($response->body()), $data);
        if (($data['error'] ?? '0') !== '0') {
            throw new ProvisioningException("DirectAdmin {$command} failed: ".trim(($data['text'] ?? '').' '.($data['details'] ?? '')));
        }

        return $data;
    }

    private function http(int $timeout = 60): PendingRequest
    {
        return Http::baseUrl($this->server->baseUrl())
            ->withBasicAuth($this->server->username, (string) $this->server->credentials)
            ->withOptions(['verify' => $this->server->verify_tls])
            ->timeout($timeout)->connectTimeout(min(10, $timeout));
    }
}
