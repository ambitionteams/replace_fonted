<?php

namespace App\Services\Virtualization\Drivers;

use App\Services\Virtualization\VirtualizationException;
use App\Services\Virtualization\VncConsole;
use App\Services\Virtualization\VpsCreated;
use App\Services\Virtualization\VpsSpec;
use Illuminate\Support\Str;
use App\Services\Virtualization\VpsStatus;

/**
 * SolusVM 1 Admin API: POST https://host:5656/api/admin/command.php with id, key, action, vserverid, rdtype=json.
 * Actions: vserver-boot, vserver-shutdown, vserver-reboot, vserver-status, vserver-infoall, vserver-info,
 * vserver-rebuild, vserver-rootpassword, vserver-vnc. SolusVM has no graceful shutdown: Stop powers off.
 * Lifecycle: client-checkexists / client-create (one SolusVM client per account, ah{user id}), vserver-create (plan by
 * name = hosting_plans.server_package, template, node or nodegroup), vserver-suspend, vserver-unsuspend,
 * vserver-terminate (deleteclient=false), vserver-change (plan, changehdd=true).
 */
class SolusVmDriver extends HttpDriver
{
    public function supports(string $feature): bool
    {
        return $feature !== 'graceful_stop';
    }

    public function testConnection(): void
    {
        $this->call('node-idlist', ['type' => 'kvm']);
    }

    public function status(string $vmId): VpsStatus
    {
        $all = $this->call('vserver-infoall', ['vserverid' => $vmId, 'nostatus' => 'false', 'nographs' => 'true']);
        $info = $this->call('vserver-info', ['vserverid' => $vmId]);
        $ips = array_filter(array_map('trim', explode(',', (string) ($all['ipaddresses'] ?? $all['ipaddress'] ?? ''))));
        // "total,used,free,percent" in bytes
        $triple = fn (?string $v) => $v ? array_map('floatval', explode(',', $v)) : [];
        [$hddTotal, $hddUsed] = array_pad($triple($all['hdd'] ?? null), 2, null);
        [$memTotal, $memUsed] = array_pad($triple($all['mem'] ?? null), 2, null);
        [$bwTotal, $bwUsed] = array_pad($triple($all['bandwidth'] ?? null), 2, null);

        return new VpsStatus(
            state: match (strtolower((string) ($all['state'] ?? $all['statusmsg'] ?? ''))) {
                'online' => 'running', 'offline' => 'stopped', 'suspended' => 'suspended', default => 'unknown',
            },
            hostname: $all['hostname'] ?? ($info['hostname'] ?? null),
            ipv4: array_values(array_filter($ips, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))),
            ipv6: array_values(array_filter($ips, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6))),
            os: $info['template'] ?? null,
            ramUsed: $memUsed !== null ? (int) $memUsed : null,
            ramTotal: $memTotal ? (int) $memTotal : null,
            diskUsed: $hddUsed !== null ? (int) $hddUsed : null,
            diskTotal: $hddTotal ? (int) $hddTotal : null,
            bandwidthUsed: $bwUsed !== null ? (int) $bwUsed : null,
            bandwidthLimit: $bwTotal ? (int) $bwTotal : null,
        );
    }

    public function start(string $vmId): void
    {
        $this->call('vserver-boot', ['vserverid' => $vmId]);
    }

    public function stop(string $vmId): void
    {
        $this->call('vserver-shutdown', ['vserverid' => $vmId]);
    }

    public function reboot(string $vmId): void
    {
        $this->call('vserver-reboot', ['vserverid' => $vmId]);
    }

    public function powerOff(string $vmId): void
    {
        $this->call('vserver-shutdown', ['vserverid' => $vmId]);
    }

    public function reinstall(string $vmId, string $template, string $rootPassword, array $sshKeys = []): void
    {
        $this->call('vserver-rebuild', ['vserverid' => $vmId, 'template' => $template]);
        $this->call('vserver-rootpassword', ['vserverid' => $vmId, 'rootpassword' => $rootPassword]);
    }

    public function resetPassword(string $vmId, string $rootPassword): void
    {
        $this->call('vserver-rootpassword', ['vserverid' => $vmId, 'rootpassword' => $rootPassword]);
    }

    public function console(string $vmId): VncConsole
    {
        $vnc = $this->call('vserver-vnc', ['vserverid' => $vmId]);
        if (empty($vnc['vncport'])) {
            throw new VirtualizationException('SolusVM returned no VNC details.');
        }

        return new VncConsole(null, $vnc['vncip'] ?? $this->node->hostname, (int) $vnc['vncport'], $vnc['vncpassword'] ?? null);
    }

    public function create(VpsSpec $spec): VpsCreated
    {
        $username = $spec->clientRef ?: 'ah'.substr(md5($spec->email), 0, 10);
        if (! $this->clientExists($username)) {
            [$first, $last] = array_pad(explode(' ', trim($spec->clientName) ?: 'Client', 2), 2, '-');
            $this->call('client-create', [
                'username' => $username, 'password' => Str::password(20, symbols: false), 'email' => $spec->email,
                'firstname' => $first, 'lastname' => $last,
            ]);
        }
        $node = $this->node->option('node');
        $data = $this->call('vserver-create', array_filter([
            'type' => $this->node->option('type', 'kvm'),
            'node' => $node,
            'nodegroup' => $node === null ? $this->node->option('nodegroup') : null,
            'hostname' => $spec->hostname,
            'password' => $spec->rootPassword,
            'username' => $username,
            'plan' => $spec->package,
            'template' => $spec->template,
            'ips' => 1,
        ], fn ($v) => $v !== null && $v !== ''));
        if (empty($data['vserverid'])) {
            throw new VirtualizationException('SolusVM did not return a vserverid.');
        }

        return new VpsCreated((string) $data['vserverid'], filter_var($data['mainipaddress'] ?? null, FILTER_VALIDATE_IP) ?: null);
    }

    public function suspend(string $vmId): void
    {
        $this->call('vserver-suspend', ['vserverid' => $vmId]);
    }

    public function unsuspend(string $vmId): void
    {
        $this->call('vserver-unsuspend', ['vserverid' => $vmId]);
    }

    public function terminate(string $vmId): void
    {
        $this->call('vserver-terminate', ['vserverid' => $vmId, 'deleteclient' => 'false']);
    }

    public function resize(string $vmId, VpsSpec $spec): void
    {
        $this->call('vserver-change', ['vserverid' => $vmId, 'plan' => $spec->package, 'changehdd' => 'true']);
    }

    private function clientExists(string $username): bool
    {
        try {
            $this->call('client-checkexists', ['username' => $username]);

            return true;
        } catch (VirtualizationException) {
            return false; // SolusVM answers status=error when the client does not exist
        }
    }

    /** @return array<string, mixed> */
    private function call(string $action, array $params = []): array
    {
        $response = $this->send(fn ($http) => $http->asForm()->post('/api/admin/command.php', [
            'id' => $this->node->credential('api_id'), 'key' => $this->node->credential('api_key'), 'action' => $action, 'rdtype' => 'json',
        ] + $params), $action);

        $data = $response->json();
        if (! is_array($data) || ($data['status'] ?? '') !== 'success') {
            throw new VirtualizationException('SolusVM: '.(is_array($data) ? ($data['statusmsg'] ?? 'request failed') : 'unexpected answer').' ('.$action.')');
        }

        return $data;
    }
}
