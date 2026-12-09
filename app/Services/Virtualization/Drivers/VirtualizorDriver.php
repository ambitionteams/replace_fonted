<?php

namespace App\Services\Virtualization\Drivers;

use App\Services\Virtualization\VirtualizationException;
use App\Services\Virtualization\VncConsole;
use App\Services\Virtualization\VpsCreated;
use App\Services\Virtualization\VpsSpec;
use Illuminate\Support\Str;
use App\Services\Virtualization\VpsStatus;

/**
 * Virtualizor Admin API (https://host:4085/index.php?act=…&api=json&apikey=…&apipass=…), the panel most Indian KVM
 * hosts run. VERIFY against your Virtualizor version before go-live: the act/action names below follow the Admin API
 * docs (vs, vs&action=start|stop|restart|poweroff, rebuild, managevps, vnc) and are kept in ACTS for easy fixing.
 * Lifecycle: addvs (POST addvps=1 with plid / osid / rootpass / user_email), vs&delete=ID, vs&suspend=ID, vs&unsuspend=ID,
 * managevps (POST editvps=1 with plid or ram / cores / space / bandwidth). The plan (plid) carries the VM size.
 */
class VirtualizorDriver extends HttpDriver
{
    public const ACTS = [
        'list' => 'vs',
        'power' => 'vs',          // + action=start|stop|restart|poweroff
        'rebuild' => 'rebuild',
        'edit' => 'managevps',
        'vnc' => 'vnc',
        'create' => 'addvs',
        'manage' => 'vs',         // + delete=ID | suspend=ID | unsuspend=ID
    ];

    public function testConnection(): void
    {
        $this->call(self::ACTS['list'], ['page' => 1, 'reslen' => 1]);
    }

    public function status(string $vmId): VpsStatus
    {
        $data = $this->call(self::ACTS['list'], ['vpsid' => $vmId]);
        $vs = $data['vs'][$vmId] ?? (is_array($data['vs'] ?? null) ? reset($data['vs']) : null);
        if (! is_array($vs)) {
            throw new VirtualizationException("Virtualizor has no VPS {$vmId}.");
        }
        // Live usage: vs_status returns per-VPS power state and resource use.
        $live = $this->call(self::ACTS['list'], [], ['vs_status' => [$vmId]])['status'][$vmId] ?? [];

        $ips = array_values(array_filter((array) ($vs['ips'] ?? [])));
        $gb = 1024 ** 3;
        $mb = 1024 ** 2;

        return new VpsStatus(
            state: match (true) {
                (int) ($vs['suspended'] ?? 0) === 1 => 'suspended',
                isset($live['status']) => ((int) $live['status'] === 1 ? 'running' : 'stopped'),
                default => 'unknown',
            },
            hostname: $vs['hostname'] ?? null,
            ipv4: array_values(array_filter($ips, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))),
            ipv6: array_values(array_filter($ips, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6))),
            os: $vs['os_name'] ?? null,
            cpuPercent: isset($live['used_cpu']) ? (float) $live['used_cpu'] : null,
            cpuCores: isset($vs['cores']) ? (int) $vs['cores'] : null,
            ramUsed: isset($live['used_ram']) ? (int) ((float) $live['used_ram'] * $mb) : null,
            ramTotal: isset($vs['ram']) ? (int) ((float) $vs['ram'] * $mb) : null,
            diskUsed: isset($live['used_disk']) ? (int) ((float) $live['used_disk'] * $gb) : null,
            diskTotal: isset($vs['space']) ? (int) ((float) $vs['space'] * $gb) : null,
            diskRead: isset($live['io_read']) ? (int) $live['io_read'] : null,
            diskWrite: isset($live['io_write']) ? (int) $live['io_write'] : null,
            bandwidthUsed: isset($live['used_bandwidth']) ? (int) ((float) $live['used_bandwidth'] * $gb) : null,
            bandwidthLimit: ! empty($vs['bandwidth']) ? (int) ((float) $vs['bandwidth'] * $gb) : null,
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
        $this->power($vmId, 'restart');
    }

    public function powerOff(string $vmId): void
    {
        $this->power($vmId, 'poweroff');
    }

    public function reinstall(string $vmId, string $template, string $rootPassword, array $sshKeys = []): void
    {
        $this->call(self::ACTS['rebuild'], [], array_filter([
            'vpsid' => $vmId, 'osid' => $template, 'newpass' => $rootPassword, 'conf' => $rootPassword, 'reos' => 1,
            'sshkey' => implode("\n", $sshKeys) ?: null,
        ]));
    }

    public function resetPassword(string $vmId, string $rootPassword): void
    {
        $this->call(self::ACTS['edit'], ['vpsid' => $vmId], ['editvps' => 1, 'rootpass' => $rootPassword]);
    }

    public function console(string $vmId): VncConsole
    {
        $info = $this->call(self::ACTS['vnc'], ['novnc' => $vmId])['info'] ?? [];
        if (empty($info['port'])) {
            throw new VirtualizationException('Virtualizor returned no VNC details (is VNC enabled for this VPS?).');
        }

        return new VncConsole(null, $info['ip'] ?? $this->node->hostname, (int) $info['port'], $info['password'] ?? null);
    }

    public function create(VpsSpec $spec): VpsCreated
    {
        $serid = $this->node->option('serid');
        $data = $this->call(self::ACTS['create'], [], array_filter([
            'addvps' => 1,
            'virt' => $this->node->option('virt', 'kvm'),
            'serid' => $serid,
            'node_select' => $serid === null ? 1 : null,
            'plid' => $spec->package,
            'osid' => $spec->template,
            'hostname' => $spec->hostname,
            'rootpass' => $spec->rootPassword,
            // Virtualizor keeps its own end-user account; the client never needs it (they use our panel), so it gets a random password.
            'user_email' => $spec->email,
            'user_pass' => Str::password(20, symbols: false),
            'fname' => $spec->clientName ?: null,
            'num_ips' => 1,
            'sshkey' => implode("
", $spec->sshKeys) ?: null,
        ], fn ($v) => $v !== null && $v !== ''));

        $vs = (array) ($data['vs_info'] ?? $data['newvs'] ?? []);
        $vmId = (string) ($vs['vpsid'] ?? $data['vpsid'] ?? '');
        if ($vmId === '' || empty($data['done'])) {
            throw new VirtualizationException('Virtualizor did not create the VPS (no vpsid in the answer).');
        }
        $ips = array_values(array_filter((array) ($vs['ips'] ?? $data['ips'] ?? []), fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)));

        return new VpsCreated($vmId, $ips[0] ?? null);
    }

    public function suspend(string $vmId): void
    {
        $this->manage('suspend', $vmId);
    }

    public function unsuspend(string $vmId): void
    {
        $this->manage('unsuspend', $vmId);
    }

    public function terminate(string $vmId): void
    {
        $this->manage('delete', $vmId);
    }

    public function resize(string $vmId, VpsSpec $spec): void
    {
        $this->call(self::ACTS['edit'], ['vpsid' => $vmId], array_filter([
            'editvps' => 1,
            'plid' => $spec->package ?: null,
            'ram' => $spec->ramMb,
            'cores' => $spec->cores,
            'space' => $spec->diskGb,
            'bandwidth' => $spec->bandwidthGb,
        ], fn ($v) => $v !== null));
    }

    private function manage(string $what, string $vmId): void
    {
        $data = $this->call(self::ACTS['manage'], [$what => $vmId]);
        if (isset($data['done']) && ! $data['done']) {
            throw new VirtualizationException("Virtualizor did not {$what} VPS {$vmId}.");
        }
    }

    private function power(string $vmId, string $action): void
    {
        $data = $this->call(self::ACTS['power'], ['action' => $action, 'vpsid' => $vmId]);
        if (isset($data['done']) && ! $data['done']) {
            throw new VirtualizationException("Virtualizor did not {$action} VPS {$vmId}.");
        }
    }

    /** @return array<string, mixed> */
    private function call(string $act, array $query = [], array $post = []): array
    {
        $query = ['act' => $act, 'api' => 'json', 'apikey' => $this->node->credential('api_key'), 'apipass' => $this->node->credential('api_pass')] + $query;
        $response = $this->send(fn ($http) => $post
            ? $http->asForm()->post('/index.php?'.http_build_query($query), $post)
            : $http->get('/index.php', $query), $act);

        $data = $response->json();
        if (! is_array($data)) {
            throw new VirtualizationException('Virtualizor did not answer with JSON (check the API key and password).');
        }
        if (! empty($data['error'])) {
            throw new VirtualizationException('Virtualizor: '.implode(' ', array_map('strval', (array) $data['error'])));
        }

        return $data;
    }
}
