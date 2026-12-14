<?php

namespace App\Services\Servers;

use App\Models\Service;
use App\Services\Dns\SshShell;
use phpseclib3\Net\SSH2;
use Throwable;

/**
 * SSH to a hand-built VPS (owner 2026-12-14) with the IP, port, user and password staff saved on the service.
 * The server's host key is remembered on the first login (provider_data.vps.host_key) and checked on every later
 * one, so a swapped server never receives the password. Staff saving the login details again trusts a rebuilt server.
 */
class SshServerShell implements ServerShell
{
    private ?SSH2 $ssh = null;

    public function __construct(private readonly Service $service, private readonly ?string $password = null) {}

    public function run(string $script, int $timeout = 30, bool $sudo = false): array
    {
        $ssh = $this->connect();
        $ssh->setTimeout($timeout);
        $command = 'bash -c '.SshShell::q($script);
        if ($sudo && $this->service->username !== 'root') {
            $command = 'sudo -n '.$command;
        }

        try {
            $output = (string) $ssh->exec($command);
        } catch (Throwable $e) {
            throw new ServerShellException('unreachable', 'The connection to the server dropped: '.$e->getMessage());
        }

        return [(int) ($ssh->getExitStatus() ?: 0), $output, (bool) $ssh->isTimeout()];
    }

    private function connect(): SSH2
    {
        if ($this->ssh?->isConnected()) {
            return $this->ssh;
        }
        $host = (string) $this->service->ip_address;
        $port = (int) $this->service->providerData('vps.port', 22) ?: 22;
        $password = $this->password ?? (string) $this->service->password;
        if ($host === '' || $password === '' || blank($this->service->username)) {
            throw new ServerShellException('login', 'No login is saved for this server yet.');
        }

        try {
            $ssh = new SSH2($host, $port, 10);
            $hostKey = $ssh->getServerPublicHostKey();
        } catch (Throwable $e) {
            throw new ServerShellException('unreachable', "No answer from {$host}:{$port} over SSH: ".$e->getMessage());
        }
        if (! $hostKey) {
            throw new ServerShellException('unreachable', "No answer from {$host}:{$port} over SSH.");
        }

        $fingerprint = SshShell::fingerprint($hostKey);
        $known = (string) $this->service->providerData('vps.host_key', '');
        if ($known !== '' && ! hash_equals($known, $fingerprint)) {
            throw new ServerShellException('hostkey', 'The server\'s SSH key changed, so the password was not sent.');
        }

        try {
            $loggedIn = $ssh->login((string) $this->service->username, $password);
        } catch (Throwable $e) {
            throw new ServerShellException('login', 'SSH login failed: '.$e->getMessage());
        }
        if (! $loggedIn) {
            throw new ServerShellException('login', 'The server refused the saved password.');
        }

        if ($known === '') {
            $data = (array) $this->service->provider_data;
            data_set($data, 'vps.host_key', $fingerprint);
            $this->service->forceFill(['provider_data' => $data])->save();
        }

        return $this->ssh = $ssh;
    }
}
