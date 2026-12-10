<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Self-Hosted KVM, Proxmox VE, Virtualizor or SolusVM panel that VPS services run on. Credentials are encrypted with the app key. */
class VpsNode extends Model
{
    /** driver => [label, default port, credential fields => labels] */
    public const DRIVERS = [
        'kvm' => ['Self-Hosted KVM (License-Free)', 8443, ['api_token' => 'KVM Agent API token']],
        'proxmox' => ['Proxmox VE', 8006, ['token_id' => 'API token ID (user@realm!name)', 'token_secret' => 'API token secret']],
        'virtualizor' => ['Virtualizor', 4085, ['api_key' => 'Admin API key', 'api_pass' => 'Admin API password']],
        'solusvm' => ['SolusVM', 5656, ['api_id' => 'API ID', 'api_key' => 'API key']],
    ];

    /** Local stand-in that keeps VM state in the cache: demos and tests only, refused in production. */
    public const SIMULATOR = ['simulator', 'Simulator (testing only)', null, []];

    /**
     * driver => [option => [label, hint]]: settings for VMs created automatically on this node (vps_nodes.create_options).
     * Blank = the panel default. The plan picks the size (hosting_plans.server_package), this picks where it lands.
     */
    public const CREATE_OPTIONS = [
        'kvm' => [
            'bridge' => ['Network bridge', 'Linux bridge on the KVM host, e.g. br0 (default br0).'],
            'storage_pool' => ['Storage pool', 'libvirt storage pool for qcow2 disks, e.g. default or nvme.'],
            'ip_pool' => ['IPv4 pool / DHCP', 'CIDR or dhcp (default dhcp).'],
            'vnc_public_url' => ['noVNC public URL', 'Base URL of websockify/noVNC, e.g. https://vnc.example.net:6080'],
        ],
        'virtualizor' => [
            'serid' => ['Server ID', 'Virtualizor server id to create on (0 = master). Blank = let Virtualizor pick (node_select).'],
            'virt' => ['Virtualization type', 'kvm (default), xen, xcp, openvz, lxc...'],
        ],
        'proxmox' => [
            'node' => ['Target node', 'Proxmox node the VM is created on. Blank = the node that holds the template.'],
            'storage' => ['Storage', 'Storage for the full clone, e.g. local-lvm. Blank = same as the template.'],
            'disk' => ['Disk to resize', 'Template disk that grows to the plan size (default scsi0).'],
            'ipconfig' => ['Cloud-init ipconfig0', 'Default ip=dhcp. Proxmox has no IP pool: use DHCP or set the IP by hand.'],
            'vnc_proxy_url' => ['noVNC proxy URL (optional)', 'WebSocket proxy base URL if you expose Proxmox noVNC to clients.'],
            'allow_reinstall' => ['Allow OS reinstall (1 = yes)', 'Set to 1 to let clients rebuild their VM from an OS template below.'],
        ],
        'solusvm' => [
            'nodegroup' => ['Node group ID', 'SolusVM node group (used when Node is blank).'],
            'node' => ['Node name', 'A single SolusVM node.'],
            'type' => ['Type', 'kvm (default), xen, xenhvm, openvz.'],
        ],
        'simulator' => [],
    ];

    protected $fillable = ['name', 'driver', 'hostname', 'port', 'credentials', 'verify_tls', 'location', 'max_vms', 'os_templates', 'create_options', 'is_active'];

    protected $hidden = ['credentials'];

    protected $casts = [
        'credentials' => 'encrypted:array',
        'os_templates' => 'array',
        'create_options' => 'array',
        'max_vms' => 'integer',
        'verify_tls' => 'boolean',
        'is_active' => 'boolean',
    ];

    /** @return array<string, array{0: string, 1: ?int, 2: array<string, string>}> drivers selectable here */
    public static function drivers(): array
    {
        return self::DRIVERS + (app()->isProduction() ? [] : [self::SIMULATOR[0] => array_slice(self::SIMULATOR, 1)]);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function credential(string $key): string
    {
        return (string) (($this->credentials ?? [])[$key] ?? '');
    }

    public function driverLabel(): string
    {
        return self::drivers()[$this->driver][0] ?? ucfirst($this->driver);
    }

    public function baseUrl(): string
    {
        $port = $this->port ?: (self::drivers()[$this->driver][1] ?? 443);

        return 'https://'.$this->hostname.':'.$port;
    }

    /** @return array<string, string> OS slug => label, only the systems this node has a template for */
    public function operatingSystems(): array
    {
        return array_intersect_key(config('virtualization.os'), array_filter($this->os_templates ?? []));
    }

    public function template(string $os): ?string
    {
        $id = ($this->os_templates ?? [])[$os] ?? null;

        return filled($id) ? (string) $id : null;
    }
    public function option(string $key, ?string $default = null): ?string
    {
        $value = ($this->create_options ?? [])[$key] ?? null;

        return filled($value) ? (string) $value : $default;
    }

    /** Machines that count against max_vms (pending ones are being built). */
    public function usedSlots(): int
    {
        return $this->services()->whereNotNull('vm_id')->whereIn('status', ['active', 'suspended', 'pending'])->count();
    }

    public function hasCapacity(): bool
    {
        return ! $this->max_vms || $this->usedSlots() < $this->max_vms;
    }
}
