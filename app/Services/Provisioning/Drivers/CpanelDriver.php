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
        ]);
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
    private function call(string $function, array $params = []): array
    {
        try {
            $response = $this->http()->get('/json-api/'.$function, ['api.version' => 1] + $params);
        } catch (Throwable $e) {
            throw new ProvisioningException("Could not reach {$this->server->hostname}: ".$e->getMessage());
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

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->server->baseUrl())
            ->withHeaders(['Authorization' => 'whm '.$this->server->username.':'.$this->server->credentials])
            ->withOptions(['verify' => $this->server->verify_tls])
            ->acceptJson()->timeout(60)->connectTimeout(10);
    }
}
