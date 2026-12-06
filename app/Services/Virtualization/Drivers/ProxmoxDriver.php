<?php

namespace App\Services\Virtualization\Drivers;

use App\Services\Virtualization\VirtualizationException;
use App\Services\Virtualization\VncConsole;
use App\Services\Virtualization\VpsStatus;

/**
 * Proxmox VE API (https://host:8006/api2/json) with an API token: "Authorization: PVEAPIToken=user@realm!id=secret".
 * services.vm_id is the VMID (or "node/vmid"); the node is found through /cluster/resources when not given.
 * Not offered: OS reinstall (Proxmox has no rebuild call; clone a template by hand) and the client console (the
 * Proxmox noVNC page needs a Proxmox login). Root password reset uses the QEMU guest agent.
 */
class ProxmoxDriver extends HttpDriver
{
    private array $nodes = [];

    public function supports(string $feature): bool
    {
        return ! in_array($feature, ['reinstall', 'console'], true);
    }

    public function testConnection(): void
    {
        $this->api('get', '/version');
    }

    public function status(string $vmId): VpsStatus
    {
        [$node, $id] = $this->locate($vmId);
        $s = $this->api('get', "/nodes/{$node}/qemu/{$id}/status/current");
        $config = $this->api('get', "/nodes/{$node}/qemu/{$id}/config");

        [$v4, $v6] = $this->addresses($node, $id, $config, ($s['status'] ?? '') === 'running');

        return new VpsStatus(
            state: ($s['status'] ?? '') === 'running' ? 'running' : (($s['status'] ?? '') === 'stopped' ? 'stopped' : 'unknown'),
            hostname: $s['name'] ?? ($config['name'] ?? null),
            ipv4: $v4,
            ipv6: $v6,
            os: $config['ostype'] ?? null,
            cpuPercent: isset($s['cpu']) ? (float) $s['cpu'] * 100 : null,
            cpuCores: isset($s['cpus']) ? (int) $s['cpus'] : null,
            ramUsed: isset($s['mem']) ? (int) $s['mem'] : null,
            ramTotal: isset($s['maxmem']) ? (int) $s['maxmem'] : null,
            diskUsed: ! empty($s['disk']) ? (int) $s['disk'] : null, // 0 unless the guest agent reports it
            diskTotal: isset($s['maxdisk']) ? (int) $s['maxdisk'] : null,
            diskRead: isset($s['diskread']) ? (int) $s['diskread'] : null,
            diskWrite: isset($s['diskwrite']) ? (int) $s['diskwrite'] : null,
            bandwidthUsed: isset($s['netin'], $s['netout']) ? (int) $s['netin'] + (int) $s['netout'] : null,
            bandwidthLimit: null,
            bandwidthPeriod: 'Since last boot',
            uptime: isset($s['uptime']) ? (int) $s['uptime'] : null,
        );
    }

    public function start(string $vmId): void
    {
        $this->action($vmId, 'start');
    }

    public function stop(string $vmId): void
    {
        $this->action($vmId, 'shutdown');
    }

    public function reboot(string $vmId): void
    {
        $this->action($vmId, 'reboot');
    }

    public function powerOff(string $vmId): void
    {
        $this->action($vmId, 'stop');
    }

    public function reinstall(string $vmId, string $template, string $rootPassword, array $sshKeys = []): void
    {
        throw new VirtualizationException('Proxmox VE has no OS reinstall call; rebuild the VM from a template by hand.');
    }

    public function resetPassword(string $vmId, string $rootPassword): void
    {
        [$node, $id] = $this->locate($vmId);
        $this->api('post', "/nodes/{$node}/qemu/{$id}/agent/set-user-password", ['username' => 'root', 'password' => $rootPassword]);
    }

    public function console(string $vmId): VncConsole
    {
        throw new VirtualizationException('The Proxmox console needs a Proxmox login; it is not offered in the client area.');
    }

    private function action(string $vmId, string $action): void
    {
        [$node, $id] = $this->locate($vmId);
        $this->api('post', "/nodes/{$node}/qemu/{$id}/status/{$action}");
    }

    /** @return array{0: string, 1: string} [node, vmid] */
    private function locate(string $vmId): array
    {
        if (str_contains($vmId, '/')) {
            return array_map('trim', explode('/', $vmId, 2));
        }
        if (! isset($this->nodes[$vmId])) {
            foreach ($this->api('get', '/cluster/resources', ['type' => 'vm']) as $vm) {
                if ((string) ($vm['vmid'] ?? '') === $vmId) {
                    $this->nodes[$vmId] = (string) $vm['node'];
                    break;
                }
            }
        }
        if (! isset($this->nodes[$vmId])) {
            throw new VirtualizationException("Proxmox has no VM {$vmId}.");
        }

        return [$this->nodes[$vmId], $vmId];
    }

    /** IPs from the guest agent when it runs, else from the cloud-init ipconfig lines. */
    private function addresses(string $node, string $id, array $config, bool $running): array
    {
        $ips = [];
        if ($running && ! empty($config['agent'])) {
            try {
                foreach ($this->api('get', "/nodes/{$node}/qemu/{$id}/agent/network-get-interfaces")['result'] ?? [] as $if) {
                    foreach ($if['ip-addresses'] ?? [] as $a) {
                        $ips[] = (string) ($a['ip-address'] ?? '');
                    }
                }
            } catch (VirtualizationException) {
                // agent not answering: fall back to the config
            }
        }
        foreach ($config as $key => $value) {
            if (str_starts_with((string) $key, 'ipconfig') && preg_match_all('/ip6?=([0-9a-f:.]+)/i', (string) $value, $m)) {
                array_push($ips, ...$m[1]);
            }
        }
        $ips = array_unique(array_filter($ips, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)));

        return [
            array_values(array_filter($ips, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))),
            array_values(array_filter($ips, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && ! str_starts_with(strtolower($ip), 'fe80'))),
        ];
    }

    private function api(string $method, string $path, array $params = []): array
    {
        $auth = 'PVEAPIToken='.$this->node->credential('token_id').'='.$this->node->credential('token_secret');
        $response = $this->send(fn ($http) => $http->withHeaders(['Authorization' => $auth])
            ->{$method}('/api2/json'.$path, $params), $path);
        $data = $response->json('data');

        return is_array($data) ? $data : [];
    }
}
