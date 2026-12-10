<?php

namespace App\Services\Virtualization\Drivers;

use App\Services\Virtualization\VirtualizationException;
use App\Services\Virtualization\VncConsole;
use App\Services\Virtualization\VpsCreated;
use App\Services\Virtualization\VpsSpec;
use App\Services\Virtualization\VpsStatus;

/**
 * Proxmox VE API (https://host:8006/api2/json) with an API token: "Authorization: PVEAPIToken=user@realm!id=secret".
 * services.vm_id is the VMID (or "node/vmid"); the node is found through /cluster/resources when not given.
 * Not offered: OS reinstall (Proxmox has no rebuild call; clone a template by hand) and the client console (the
 * Proxmox noVNC page needs a Proxmox login). Root password reset uses the QEMU guest agent.
 *
 * New VMs: full clone of a cloud-init template (POST /nodes/{n}/qemu/{template}/clone with newid from /cluster/nextid),
 * wait for the clone task, then POST .../config (cores, memory, ciuser/cipassword, sshkeys, ipconfig0), PUT .../resize
 * (the disk grows to the plan size) and start. Suspend = hard stop (clients have no Proxmox login, and our panel
 * refuses power actions on a suspended service); terminate = stop + DELETE ?purge=1&destroy-unreferenced-disks=1.
 */
class ProxmoxDriver extends HttpDriver
{
    private array $nodes = [];

    public function supports(string $feature): bool
    {
        return match ($feature) {
            'console' => filled($this->node->option('vnc_proxy_url')),
            'reinstall' => $this->node->option('allow_reinstall') === '1',
            default => true,
        };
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
        if ($this->node->option('allow_reinstall') !== '1') {
            throw new VirtualizationException('Proxmox VE has no OS reinstall call; rebuild the VM from a template by hand.');
        }

        [$node, $id] = $this->locate($vmId);
        $config = $this->api('get', "/nodes/{$node}/qemu/{$id}/config");
        [$templateNode, $templateId] = $this->locate($template);

        try {
            $this->wait($node, (string) $this->raw('post', "/nodes/{$node}/qemu/{$id}/status/stop"));
        } catch (VirtualizationException) {
            // already stopped
        }

        $this->wait($node, (string) $this->raw('delete', "/nodes/{$node}/qemu/{$id}?".http_build_query([
            'purge' => 1,
            'destroy-unreferenced-disks' => 1,
        ])));

        $this->wait($templateNode, (string) $this->raw('post', "/nodes/{$templateNode}/qemu/{$templateId}/clone", array_filter([
            'newid' => (int) $id,
            'name' => $config['name'] ?? "vm-{$id}",
            'full' => 1,
            'target' => $node !== $templateNode ? $node : null,
            'storage' => $this->node->option('storage'),
        ], fn ($v) => $v !== null)));

        $this->api('post', "/nodes/{$node}/qemu/{$id}/config", array_filter([
            'cores' => $config['cores'] ?? null,
            'memory' => $config['memory'] ?? null,
            'ciuser' => 'root',
            'cipassword' => $rootPassword,
            'sshkeys' => $sshKeys ? rawurlencode(implode("\n", $sshKeys)) : null,
            'ipconfig0' => $config['ipconfig0'] ?? $this->node->option('ipconfig', 'ip=dhcp'),
            'agent' => 1,
        ], fn ($v) => $v !== null));

        $this->api('post', "/nodes/{$node}/qemu/{$id}/status/start");
    }

    public function resetPassword(string $vmId, string $rootPassword): void
    {
        [$node, $id] = $this->locate($vmId);
        $this->api('post', "/nodes/{$node}/qemu/{$id}/agent/set-user-password", ['username' => 'root', 'password' => $rootPassword]);
    }

    public function console(string $vmId): VncConsole
    {
        $proxyUrl = $this->node->option('vnc_proxy_url');
        if (! filled($proxyUrl)) {
            throw new VirtualizationException('The Proxmox console needs a Proxmox login; it is not offered in the client area.');
        }

        [$node, $id] = $this->locate($vmId);
        $ticket = $this->api('post', "/nodes/{$node}/qemu/{$id}/vncproxy", ['websocket' => 1]);
        $port = isset($ticket['port']) ? (int) $ticket['port'] : null;
        $vncTicket = (string) ($ticket['ticket'] ?? '');
        $url = rtrim($proxyUrl, '/').'/?'.http_build_query(array_filter([
            'node' => $node,
            'vmid' => $id,
            'port' => $port,
            'vncticket' => $vncTicket !== '' ? $vncTicket : null,
        ], fn ($v) => $v !== null));

        return new VncConsole(
            url: $url,
            host: $this->node->hostname,
            port: $port,
            password: $vncTicket !== '' ? $vncTicket : null,
        );
    }

    public function create(VpsSpec $spec): VpsCreated
    {
        [$templateNode, $template] = $this->locate($spec->template !== '' ? $spec->template : $spec->package);
        $target = $this->node->option('node', $templateNode);
        $newId = (string) $this->raw('get', '/cluster/nextid');
        if (! ctype_digit($newId)) {
            throw new VirtualizationException('Proxmox gave no free VMID.');
        }

        $upid = $this->raw('post', "/nodes/{$templateNode}/qemu/{$template}/clone", array_filter([
            'newid' => (int) $newId,
            'name' => $spec->hostname,
            'full' => 1,
            'target' => $target !== $templateNode ? $target : null,
            'storage' => $this->node->option('storage'),
        ], fn ($v) => $v !== null));
        $this->wait($templateNode, (string) $upid);

        $ipconfig = $this->node->option('ipconfig', 'ip=dhcp');
        $this->api('post', "/nodes/{$target}/qemu/{$newId}/config", array_filter([
            'cores' => $spec->cores,
            'memory' => $spec->ramMb,
            'ciuser' => 'root',
            'cipassword' => $spec->rootPassword,
            // Proxmox wants the keys URL-encoded (spaces as %20).
            'sshkeys' => $spec->sshKeys ? rawurlencode(implode("\n", $spec->sshKeys)) : null,
            'ipconfig0' => $ipconfig,
            'agent' => 1,
        ], fn ($v) => $v !== null));
        if ($spec->diskGb) {
            $this->api('put', "/nodes/{$target}/qemu/{$newId}/resize", ['disk' => $this->node->option('disk', 'scsi0'), 'size' => $spec->diskGb.'G']);
        }
        $this->api('post', "/nodes/{$target}/qemu/{$newId}/status/start");

        $ip = preg_match('/ip=(\d{1,3}(?:\.\d{1,3}){3})/', $ipconfig, $m) ? $m[1] : null;

        return new VpsCreated("{$target}/{$newId}", $ip);
    }

    public function suspend(string $vmId): void
    {
        $this->action($vmId, 'stop');
    }

    public function unsuspend(string $vmId): void
    {
        $this->action($vmId, 'start');
    }

    public function terminate(string $vmId): void
    {
        [$node, $id] = $this->locate($vmId);
        try {
            $this->wait($node, (string) $this->raw('post', "/nodes/{$node}/qemu/{$id}/status/stop"));
        } catch (VirtualizationException) {
            // already stopped
        }
        $upid = $this->raw('delete', "/nodes/{$node}/qemu/{$id}?".http_build_query(['purge' => 1, 'destroy-unreferenced-disks' => 1]));
        $this->wait($node, (string) $upid);
    }

    public function resize(string $vmId, VpsSpec $spec): void
    {
        [$node, $id] = $this->locate($vmId);
        $this->api('post', "/nodes/{$node}/qemu/{$id}/config", array_filter(['cores' => $spec->cores, 'memory' => $spec->ramMb], fn ($v) => $v !== null));
        if ($spec->diskGb) {
            // Proxmox only grows disks; a smaller plan keeps the current disk.
            $this->api('put', "/nodes/{$node}/qemu/{$id}/resize", ['disk' => $this->node->option('disk', 'scsi0'), 'size' => $spec->diskGb.'G']);
        }
    }

    /** Waits for an async task (UPID) to finish; throws when it failed or takes longer than virtualization.task_timeout. */
    private function wait(string $node, string $upid): void
    {
        if (! str_starts_with($upid, 'UPID:')) {
            return; // nothing to wait for
        }
        $deadline = time() + (int) config('virtualization.task_timeout', 180);
        do {
            $task = $this->api('get', "/nodes/{$node}/tasks/".rawurlencode($upid).'/status');
            if (($task['status'] ?? '') === 'stopped') {
                if (($task['exitstatus'] ?? '') !== 'OK') {
                    throw new VirtualizationException('Proxmox task failed: '.($task['exitstatus'] ?? 'unknown error'));
                }

                return;
            }
            sleep(2);
        } while (time() < $deadline);

        throw new VirtualizationException('Proxmox task is still running after '.config('virtualization.task_timeout', 180).' seconds.');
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
        $data = $this->raw($method, $path, $params);

        return is_array($data) ? $data : [];
    }

    /** The "data" field as Proxmox sent it (a UPID string for async tasks, a number for nextid). */
    private function raw(string $method, string $path, array $params = []): mixed
    {
        $auth = 'PVEAPIToken='.$this->node->credential('token_id').'='.$this->node->credential('token_secret');
        $response = $this->send(fn ($http) => $http->withHeaders(['Authorization' => $auth])
            ->{$method}('/api2/json'.$path, $params), strtok($path, '?'));

        return $response->json('data');
    }
}
