<?php

namespace App\Services\Dns;

use App\Models\DnsProvider;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use Throwable;

/**
 * SSH to a DNS VPS with the root password (or a private key) saved on the provider.
 * The server's host key is remembered on first login (dns_providers.host_key) and checked on every later login, so a
 * swapped server cannot collect the root password. Entering the password again in the admin trusts a rebuilt server.
 */
class SshShell implements RemoteShell
{
    private ?SSH2 $ssh = null;

    public function __construct(private readonly DnsProvider $provider) {}

    public function run(string $script, int $timeout = 60): array
    {
        $ssh = $this->connect();
        $ssh->setTimeout($timeout);
        $user = $this->user();
        $command = 'bash -c '.self::q($script);
        if ($user !== 'root') {
            $command = 'sudo -n '.$command;
        }

        try {
            $output = (string) $ssh->exec($command);
        } catch (Throwable $e) {
            throw new DnsException('The command on the DNS server failed: '.$e->getMessage());
        }
        if ($ssh->isTimeout()) {
            throw new DnsException('The DNS server took too long to answer.');
        }

        return [(int) ($ssh->getExitStatus() ?: 0), $output];
    }

    private function connect(): SSH2
    {
        if ($this->ssh?->isConnected()) {
            return $this->ssh;
        }
        [$host, $port] = self::hostAndPort((string) $this->provider->api_url);
        $secret = (string) $this->provider->credentials;
        if ($host === '' || $secret === '') {
            throw new DnsException('Add the server IP and root password for '.$this->provider->name.' first.');
        }

        try {
            $ssh = new SSH2($host, $port, 15);
            $hostKey = $ssh->getServerPublicHostKey();
        } catch (Throwable $e) {
            throw new DnsException("Could not reach {$host}:{$port} over SSH: ".\App\Support\ErrorText::of($e));
        }
        if (! $hostKey) {
            throw new DnsException("Could not reach {$host}:{$port} over SSH. Check the IP, the port and the firewall.");
        }

        $fingerprint = self::fingerprint($hostKey);
        if ($this->provider->host_key && ! hash_equals($this->provider->host_key, $fingerprint)) {
            throw new DnsException('The server\'s SSH key has changed, so we did not send the password. If you rebuilt this VPS, open Edit and enter the root password again to trust it.');
        }

        try {
            $key = str_contains($secret, 'PRIVATE KEY') ? PublicKeyLoader::load($secret) : $secret;
            $loggedIn = $ssh->login($this->user(), $key);
        } catch (Throwable $e) {
            throw new DnsException('SSH login failed: '.$e->getMessage());
        }
        if (! $loggedIn) {
            throw new DnsException('SSH login failed. Check the username and root password (or key).');
        }

        if (! $this->provider->host_key) {
            $this->provider->forceFill(['host_key' => $fingerprint])->save();
        }

        return $this->ssh = $ssh;
    }

    private function user(): string
    {
        return trim((string) ($this->provider->account_id ?: 'root'));
    }

    /** "203.0.113.5", "dns.example.com:2222" or "[2001:db8::1]:22" → [host, port]. */
    public static function hostAndPort(string $value): array
    {
        $value = trim(preg_replace('#^(ssh|https?)://#i', '', trim($value)), '/');
        if (preg_match('/^\[([0-9a-f:]+)\](?::(\d+))?$/i', $value, $m)) {
            return [$m[1], (int) ($m[2] ?? 22)];
        }
        if (substr_count($value, ':') === 1) {
            [$host, $port] = explode(':', $value);

            return [$host, (int) $port ?: 22];
        }

        return [$value, 22];
    }

    public static function fingerprint(string $hostKey): string
    {
        $parts = explode(' ', trim($hostKey));
        $blob = base64_decode($parts[1] ?? $parts[0], true) ?: $hostKey;

        return 'SHA256:'.rtrim(base64_encode(hash('sha256', $blob, true)), '=');
    }

    /** POSIX single-quote a value for the Linux shell on the server (escapeshellarg quotes the local OS way). */
    public static function q(string $value): string
    {
        return "'".str_replace("'", "'\\''", $value)."'";
    }
}
