<?php

namespace App\Services\Virtualization\Drivers;

use App\Models\VpsNode;
use App\Services\Virtualization\VirtualizationException;
use App\Services\Virtualization\VncConsole;
use App\Services\Virtualization\VpsCreated;
use App\Services\Virtualization\VpsSpec;
use App\Services\Virtualization\VpsDriverInterface;
use App\Services\Virtualization\VpsStatus;
use Illuminate\Support\Facades\Cache;

/**
 * A pretend panel for local demos and tests: power state, OS and password live in the cache and usage figures are
 * generated. The client page labels it "Simulated". Never available in production (VpsManager refuses it).
 */
class SimulatorDriver implements VpsDriverInterface
{
    public function __construct(private readonly VpsNode $node) {}

    public function supports(string $feature): bool
    {
        return true;
    }

    public function testConnection(): void {}

    public function status(string $vmId): VpsStatus
    {
        $vm = $this->vm($vmId);
        if (! empty($vm['deleted'])) {
            throw new VirtualizationException("The simulator has no VM {$vmId}.");
        }
        $running = $vm['state'] === 'running';
        $n = crc32($vmId) % 1000;
        $wave = (sin(time() / 90 + $n) + 1) / 2;
        $gb = 1024 ** 3;

        return new VpsStatus(
            state: $vm['state'],
            hostname: $vm['hostname'],
            ipv4: [$this->ip($vmId)],
            ipv6: ['2001:db8:'.dechex(100 + $n).'::1'],
            os: config('virtualization.os')[$vm['os']] ?? $vm['os'],
            cpuPercent: $running ? round(6 + 38 * $wave, 1) : 0.0,
            cpuCores: (int) ($vm['cores'] ?? 4),
            ramUsed: $running ? (int) ((2.1 + 2.4 * $wave) * $gb) : 0,
            ramTotal: 8 * $gb,
            diskUsed: (int) ((41 + $n % 30) * $gb),
            diskTotal: 160 * $gb,
            diskRead: (int) ((12 + $n % 40) * $gb),
            diskWrite: (int) ((7 + $n % 25) * $gb),
            bandwidthUsed: (int) ((180 + $n % 500) * $gb),
            bandwidthLimit: 4096 * $gb,
            uptime: $running ? 86400 * 6 + 3600 * ($n % 24) : null,
        );
    }

    public function start(string $vmId): void
    {
        $this->put($vmId, ['state' => 'running']);
    }

    public function stop(string $vmId): void
    {
        $this->put($vmId, ['state' => 'stopped']);
    }

    public function reboot(string $vmId): void
    {
        $this->put($vmId, ['state' => 'running']);
    }

    public function powerOff(string $vmId): void
    {
        $this->put($vmId, ['state' => 'stopped']);
    }

    public function reinstall(string $vmId, string $template, string $rootPassword, array $sshKeys = []): void
    {
        $os = array_search($template, $this->node->os_templates ?? [], true) ?: $template;
        $this->put($vmId, ['os' => $os, 'state' => 'running', 'password' => hash('sha256', $rootPassword), 'ssh_keys' => count($sshKeys)]);
    }

    public function resetPassword(string $vmId, string $rootPassword): void
    {
        if ($this->vm($vmId)['state'] !== 'running') {
            throw new VirtualizationException('The server must be running to change the root password.');
        }
        $this->put($vmId, ['password' => hash('sha256', $rootPassword)]);
    }

    public function console(string $vmId): VncConsole
    {
        return new VncConsole(null, $this->node->hostname, 5901 + crc32($vmId) % 50, substr(hash('sha256', $vmId.now()->format('YmdH')), 0, 8));
    }

    public function create(VpsSpec $spec): VpsCreated
    {
        if ($spec->package === '') {
            throw new VirtualizationException('The simulator needs a plan id.');
        }
        $vmId = (string) (1000 + Cache::increment("vps-sim-seq:{$this->node->id}"));
        $os = array_search($spec->template, $this->node->os_templates ?? [], true) ?: $spec->template;
        Cache::forever($this->key($vmId), [
            'state' => 'running', 'os' => $os, 'hostname' => $spec->hostname, 'package' => $spec->package,
            'cores' => $spec->cores ?? 4, 'password' => hash('sha256', $spec->rootPassword), 'ssh_keys' => count($spec->sshKeys),
        ]);

        return new VpsCreated($vmId, $this->ip($vmId));
    }

    public function suspend(string $vmId): void
    {
        $this->put($vmId, ['state' => 'suspended']);
    }

    public function unsuspend(string $vmId): void
    {
        $this->put($vmId, ['state' => 'running']);
    }

    public function terminate(string $vmId): void
    {
        $this->put($vmId, ['state' => 'stopped', 'deleted' => true]);
    }

    public function resize(string $vmId, VpsSpec $spec): void
    {
        $this->put($vmId, ['package' => $spec->package, 'cores' => $spec->cores ?? 4]);
    }

    private function ip(string $vmId): string
    {
        return '203.0.113.'.(10 + crc32($vmId) % 1000 % 200);
    }

    /** @return array{state: string, os: string, hostname: string} */
    public function vm(string $vmId): array
    {
        return Cache::get($this->key($vmId)) ?? ['state' => 'running', 'os' => 'ubuntu-24.04', 'hostname' => 'vps'.$vmId.'.example.net'];
    }

    private function put(string $vmId, array $changes): void
    {
        Cache::forever($this->key($vmId), $changes + $this->vm($vmId));
    }

    private function key(string $vmId): string
    {
        return "vps-sim:{$this->node->id}:{$vmId}";
    }
}
