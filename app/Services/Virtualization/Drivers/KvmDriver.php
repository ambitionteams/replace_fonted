<?php

namespace App\Services\Virtualization\Drivers;

use App\Services\Virtualization\VirtualizationException;
use App\Services\Virtualization\VncConsole;
use App\Services\Virtualization\VpsCreated;
use App\Services\Virtualization\VpsSpec;
use App\Services\Virtualization\VpsStatus;
use Illuminate\Http\Client\PendingRequest;

/**
 * Self-hosted, license-free KVM virtualization driver talking to scripts/kvm-agent (FastAPI + libvirt + QEMU + noVNC).
 * Auth: Authorization: Bearer <api_token> on HTTPS port 8443.
 */
class KvmDriver extends HttpDriver
{
    protected function http(): PendingRequest
    {
        return parent::http()->withToken($this->node->credential('api_token'));
    }

    public function supports(string $feature): bool
    {
        return in_array($feature, ['reinstall', 'password', 'console', 'graceful_stop', 'resize'], true);
    }

    public function testConnection(): void
    {
        $data = $this->send(fn ($http) => $http->get('/api/v1/health'), 'health check')->json();
        if (is_array($data) && array_key_exists('ok', $data) && ! $data['ok']) {
            throw new VirtualizationException('KVM agent reported not ready.');
        }
    }

    public function status(string $vmId): VpsStatus
    {
        $s = $this->send(fn ($http) => $http->get("/api/v1/vms/{$vmId}/status"), "status for {$vmId}")->json() ?? [];
        $state = (string) ($s['state'] ?? 'unknown');

        return new VpsStatus(
            state: in_array($state, VpsStatus::STATES, true) ? $state : 'unknown',
            hostname: $s['hostname'] ?? null,
            ipv4: array_values(array_filter((array) ($s['ipv4'] ?? []), 'is_string')),
            ipv6: array_values(array_filter((array) ($s['ipv6'] ?? []), 'is_string')),
            os: $s['os'] ?? null,
            cpuPercent: isset($s['cpu_percent']) ? (float) $s['cpu_percent'] : null,
            cpuCores: isset($s['cpu_cores']) ? (int) $s['cpu_cores'] : null,
            ramUsed: isset($s['ram_used']) ? (int) $s['ram_used'] : null,
            ramTotal: isset($s['ram_total']) ? (int) $s['ram_total'] : null,
            diskUsed: isset($s['disk_used']) ? (int) $s['disk_used'] : null,
            diskTotal: isset($s['disk_total']) ? (int) $s['disk_total'] : null,
            diskRead: isset($s['disk_read']) ? (int) $s['disk_read'] : null,
            diskWrite: isset($s['disk_write']) ? (int) $s['disk_write'] : null,
            bandwidthUsed: isset($s['bandwidth_used']) ? (int) $s['bandwidth_used'] : null,
            bandwidthLimit: isset($s['bandwidth_limit']) ? (int) $s['bandwidth_limit'] : null,
            bandwidthPeriod: (string) ($s['bandwidth_period'] ?? 'Since last boot'),
            uptime: isset($s['uptime']) ? (int) $s['uptime'] : null,
        );
    }

    public function start(string $vmId): void
    {
        $this->power($vmId, 'start');
    }

    public function stop(string $vmId): void
    {
        $this->power($vmId, 'stop');
    }

    public function reboot(string $vmId): void
    {
        $this->power($vmId, 'reboot');
    }

    public function powerOff(string $vmId): void
    {
        $this->power($vmId, 'poweroff');
    }

    public function reinstall(string $vmId, string $template, string $rootPassword, array $sshKeys = []): void
    {
        $this->send(fn ($http) => $http->post("/api/v1/vms/{$vmId}/reinstall", [
            'template' => $template,
            'root_password' => $rootPassword,
            'ssh_keys' => array_values($sshKeys),
        ]), "reinstall {$vmId}");
    }

    public function resetPassword(string $vmId, string $rootPassword): void
    {
        $this->send(fn ($http) => $http->post("/api/v1/vms/{$vmId}/password", [
            'root_password' => $rootPassword,
        ]), "password reset for {$vmId}");
    }

    public function console(string $vmId): VncConsole
    {
        $data = $this->send(fn ($http) => $http->post("/api/v1/vms/{$vmId}/console"), "console for {$vmId}")->json() ?? [];
        $port = isset($data['port']) ? (int) $data['port'] : null;
        $password = isset($data['password']) && $data['password'] !== '' ? (string) $data['password'] : null;
        $url = isset($data['url']) && $data['url'] !== '' ? (string) $data['url'] : null;

        if (! $url && ($publicBase = $this->node->option('vnc_public_url')) && $port) {
            $url = rtrim($publicBase, '/').'/vnc.html?'.http_build_query(array_filter([
                'autoconnect' => 'true',
                'port' => $port,
                'password' => $password,
            ], fn ($v) => $v !== null));
        }

        return new VncConsole(
            url: $url,
            host: isset($data['host']) && $data['host'] !== '' ? (string) $data['host'] : $this->node->hostname,
            port: $port,
            password: $password,
        );
    }

    public function create(VpsSpec $spec): VpsCreated
    {
        $payload = array_filter([
            'hostname' => $spec->hostname,
            'package' => $spec->package,
            'template' => $spec->template,
            'cores' => $spec->cores ?? 1,
            'ram_mb' => $spec->ramMb ?? 1024,
            'disk_gb' => $spec->diskGb ?? 20,
            'bandwidth_gb' => $spec->bandwidthGb,
            'root_password' => $spec->rootPassword,
            'ssh_keys' => array_values($spec->sshKeys),
            'client_ref' => $spec->clientRef,
            'bridge' => $this->node->option('bridge'),
            'storage_pool' => $this->node->option('storage_pool'),
            'ip_pool' => $this->node->option('ip_pool'),
        ], fn ($v) => $v !== null && $v !== '');

        $data = $this->send(fn ($http) => $http->post('/api/v1/vms', $payload), 'create VM')->json() ?? [];
        $vmId = (string) ($data['vm_id'] ?? '');
        if ($vmId === '') {
            throw new VirtualizationException('KVM agent created no vm_id.');
        }

        return new VpsCreated($vmId, isset($data['ip']) && $data['ip'] !== '' ? (string) $data['ip'] : null);
    }

    public function suspend(string $vmId): void
    {
        $this->send(fn ($http) => $http->post("/api/v1/vms/{$vmId}/suspend"), "suspend {$vmId}");
    }

    public function unsuspend(string $vmId): void
    {
        $this->send(fn ($http) => $http->post("/api/v1/vms/{$vmId}/unsuspend"), "unsuspend {$vmId}");
    }

    public function terminate(string $vmId): void
    {
        $this->send(fn ($http) => $http->delete("/api/v1/vms/{$vmId}"), "terminate {$vmId}");
    }

    public function resize(string $vmId, VpsSpec $spec): void
    {
        $payload = array_filter([
            'cores' => $spec->cores,
            'ram_mb' => $spec->ramMb,
            'disk_gb' => $spec->diskGb,
            'bandwidth_gb' => $spec->bandwidthGb,
        ], fn ($v) => $v !== null);

        $this->send(fn ($http) => $http->post("/api/v1/vms/{$vmId}/resize", $payload), "resize {$vmId}");
    }

    private function power(string $vmId, string $action): void
    {
        $this->send(fn ($http) => $http->post("/api/v1/vms/{$vmId}/power", ['action' => $action]), "{$action} {$vmId}");
    }
}
