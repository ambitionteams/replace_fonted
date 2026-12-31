<?php

namespace App\Services\Virtualization;

use App\Models\Service;
use App\Models\VpsNode;
use App\Services\Virtualization\Drivers\KvmDriver;
use App\Services\Virtualization\Drivers\ProxmoxDriver;
use App\Services\Virtualization\Drivers\SimulatorDriver;
use App\Services\Virtualization\Drivers\SolusVmDriver;
use App\Services\Virtualization\Drivers\VirtualizorDriver;
use App\Support\Audit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The one way the app talks to virtualization panels. Every client action is audited; a panel failure comes back
 * as [false, message for the client] and the technical reason goes to the log and the audit trail.
 */
class VpsManager
{
    public const POWER = [
        'start' => 'Start',
        'stop' => 'Stop',
        'reboot' => 'Reboot',
        'poweroff' => 'Force power off',
    ];

    public function driver(VpsNode $node): VpsDriverInterface
    {
        return match ($node->driver) {
            'kvm' => new KvmDriver($node),
            'virtualizor' => new VirtualizorDriver($node),
            'proxmox' => new ProxmoxDriver($node),
            'solusvm' => new SolusVmDriver($node),
            'simulator' => app()->isProduction()
                ? throw new InvalidArgumentException('The VPS simulator is disabled in production.')
                : new SimulatorDriver($node),
            default => throw new InvalidArgumentException("Unknown VPS driver [{$node->driver}]."),
        };
    }

    public function for(Service $service): VpsDriverInterface
    {
        return $this->driver($service->vpsNode);
    }

    /** Live status, reused for a few seconds. Never throws: a panel that can't be reached reads as "unknown". */
    public function status(Service $service, bool $fresh = false): VpsStatus
    {
        $key = "vps-status:{$service->id}";
        if ($fresh) {
            Cache::forget($key);
        }

        // Cached as a plain array: the cache never unserializes objects (cache.serializable_classes = false).
        $fields = Cache::remember($key, (int) config('virtualization.status_cache_seconds'), function () use ($service) {
            try {
                return get_object_vars($this->for($service)->status((string) $service->vm_id));
            } catch (VirtualizationException $e) {
                report($e);

                return get_object_vars(VpsStatus::unknown());
            }
        });

        return is_array($fields) ? new VpsStatus(...$fields) : VpsStatus::unknown();
    }

    /** @return array{0: bool, 1: string} */
    public function power(Service $service, string $action): array
    {
        if (! isset(self::POWER[$action])) {
            throw new InvalidArgumentException("Unknown power action [{$action}].");
        }

        return $this->run($service, 'vps.'.$action, function (VpsDriverInterface $d) use ($service, $action) {
            $id = (string) $service->vm_id;
            match ($action) {
                'start' => $d->start($id),
                'stop' => $d->stop($id),
                'reboot' => $d->reboot($id),
                'poweroff' => $d->powerOff($id),
            };

            return match ($action) {
                'start' => 'Your server is starting. It usually takes under a minute.',
                'stop' => 'Your server is shutting down.',
                'reboot' => 'Your server is rebooting.',
                'poweroff' => 'Your server was powered off.',
            };
        });
    }

    /**
     * @param  list<string>  $sshKeys
     * @return array{0: bool, 1: string, 2: ?string} [ok, message, new root password]
     */
    public function reinstall(Service $service, string $os, array $sshKeys = []): array
    {
        $template = $service->vpsNode->template($os);
        if (! $template || ! $this->for($service)->supports('reinstall')) {
            return [false, 'That operating system is not available for this server.', null];
        }
        $password = $this->password();
        [$ok, $message] = $this->run($service, 'vps.reinstall', function (VpsDriverInterface $d) use ($service, $template, $password, $sshKeys) {
            $d->reinstall((string) $service->vm_id, $template, $password, $sshKeys);

            return 'Reinstall started. Your server will be back in a few minutes with a fresh system.';
        }, ['os' => $os, 'ssh_keys' => count($sshKeys)]);

        return [$ok, $message, $ok ? $password : null];
    }

    /** @return array{0: bool, 1: string, 2: ?string} */
    public function resetPassword(Service $service): array
    {
        $password = $this->password();
        [$ok, $message] = $this->run($service, 'vps.password', function (VpsDriverInterface $d) use ($service, $password) {
            $d->resetPassword((string) $service->vm_id, $password);

            return 'The root password was changed.';
        });

        return [$ok, $message, $ok ? $password : null];
    }

    /** @return array{0: ?VncConsole, 1: string} */
    public function console(Service $service): array
    {
        try {
            $console = $this->for($service)->console((string) $service->vm_id);
        } catch (VirtualizationException $e) {
            report($e);
            Audit::log('vps.console_failed', $service, ['error' => Str::limit($e->getMessage(), 200)]);

            return [null, 'The console is not available right now. Please try again in a minute, or open a ticket.'];
        }
        Audit::log('vps.console', $service);

        return [$console, ''];
    }

    // ------------------------------------------------------------------ lifecycle (Provisioner, billing crons, staff)

    /**
     * The panel plan for a node's driver from hosting_plans.server_package: either one value for every panel
     * ("12", "KVM-2G", Proxmox template VMID "9000") or per driver ("virtualizor=12; solusvm=KVM-2G; proxmox=9000").
     */
    public static function packageFor(string $package, string $driver): ?string
    {
        $package = trim($package);
        if ($package === '' || ! str_contains($package, '=')) {
            return $package !== '' ? $package : null;
        }
        foreach (preg_split('/[;,\n]+/', $package) as $pair) {
            [$key, $value] = array_map('trim', explode('=', $pair, 2) + [1 => '']);
            if (strtolower($key) === $driver && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * Where a new VM for this service goes: an active node whose driver has a package mapping, in the plan's location
     * (the node's "Location shown to clients" contains the plan location, e.g. "India" matches "Mumbai, India"),
     * with free capacity (max_vms), least used first.
     */
    public function pickNode(Service $service, string $package): ?VpsNode
    {
        $location = strtolower(trim((string) ($this->planResources($service)['location'] ?? '')));
        $need = $this->planSize((string) $service->plan_slug);

        return VpsNode::where('is_active', true)->get()
            ->filter(fn (VpsNode $n) => ! ($n->driver === 'simulator' && app()->isProduction()))
            ->filter(fn (VpsNode $n) => self::packageFor($package, $n->driver) !== null)
            ->filter(fn (VpsNode $n) => $location === '' || str_contains(strtolower((string) $n->location), $location))
            ->filter(fn (VpsNode $n) => $n->hasCapacity($need))
            ->sortBy(fn (VpsNode $n) => $n->usedSlots())
            ->first();
    }

    /**
     * Builds the VM for a paid VPS order and links it to the service (vps_node_id, vm_id, ip_address). The root
     * password is random and thrown away: never stored, logged or emailed; the client sets their own in the panel.
     *
     * @throws VirtualizationException
     */
    public function provision(Service $service, string $package): VpsCreated
    {
        if ($service->vps_node_id && filled($service->vm_id)) {
            return new VpsCreated((string) $service->vm_id, $service->ip_address);
        }
        $node = $this->pickNode($service, $package);
        if (! $node) {
            $where = $this->planResources($service)['location'] ?? null;
            throw new VirtualizationException('No active VPS node'.($where ? " in {$where}" : '').' with free capacity and a panel plan for this package.');
        }
        $panelPackage = (string) self::packageFor($package, $node->driver);
        $template = $node->template((string) config('virtualization.default_os')) ?? (array_values(array_filter($node->os_templates ?? []))[0] ?? '');
        if ($template === '' && $node->driver !== 'proxmox') {
            throw new VirtualizationException("{$node->name} has no OS template for ".config('virtualization.default_os').'. Fill in the node\'s operating systems.');
        }

        $driver = $this->driver($node);
        if ($driver instanceof Drivers\HttpDriver) {
            $driver->patient(max(25, (int) config('virtualization.task_timeout', 180)));
        }
        $created = $driver->create($this->spec($service, $panelPackage, (string) $template, $this->password()));

        $service->forceFill(['vps_node_id' => $node->id, 'vm_id' => $created->vmId, 'ip_address' => $created->ipAddress])->save();
        Cache::forget("vps-status:{$service->id}");
        Audit::log('vps.created', $service, ['node' => $node->name, 'vm_id' => $created->vmId, 'ip' => $created->ipAddress, 'package' => $panelPackage]);

        return $created;
    }

    /**
     * Suspends, unsuspends or terminates the service's VM (overdue automation and staff actions).
     *
     * @throws VirtualizationException
     */
    public function lifecycle(Service $service, string $action): void
    {
        if (! in_array($action, ['suspend', 'unsuspend', 'terminate'], true)) {
            throw new InvalidArgumentException("Unknown VPS lifecycle action [{$action}].");
        }
        $driver = $this->for($service);
        $id = (string) $service->vm_id;
        match ($action) {
            'suspend' => $driver->suspend($id),
            'unsuspend' => $driver->unsuspend($id),
            'terminate' => $driver->terminate($id),
        };
        Cache::forget("vps-status:{$service->id}");
        Audit::log('vps.'.$action, $service, ['vm_id' => $id]);
    }

    /**
     * Moves the VM to the size of plan $toSlug (upgrade now, downgrade at renewal). Panels without resize: no-op.
     *
     * @throws VirtualizationException
     */
    public function resize(Service $service, string $package, string $toSlug): void
    {
        $driver = $this->for($service);
        $panelPackage = self::packageFor($package, $service->vpsNode->driver);
        if (! $driver->supports('resize') || $panelPackage === null) {
            return;
        }
        $driver->resize((string) $service->vm_id, $this->spec($service, $panelPackage, '', '', $toSlug));
        Cache::forget("vps-status:{$service->id}");
        Audit::log('vps.resized', $service, ['vm_id' => $service->vm_id, 'plan' => $toSlug, 'package' => $panelPackage]);
    }

    /** True when resize() really changes this VM; otherwise staff do it by hand. */
    public function canResize(Service $service, string $package): bool
    {
        return $this->manages($service) && $this->for($service)->supports('resize') && self::packageFor($package, $service->vpsNode->driver) !== null;
    }

    /**
     * A plan's size from its technical data ("4 vCPU", "8 GB RAM", "160 GB NVMe"): what a VM of this plan takes from a node.
     *
     * @return array{cores: ?int, ram: ?int, disk: ?int} vCPU, RAM GB, disk GB (null when the plan doesn't say)
     */
    public function planSize(string $slug): array
    {
        $plan = app(\App\Services\Pricing\PricingService::class)->plan($slug) ?? [];
        $r = (array) ($plan['resources'] ?? []) + (array) ($plan['specs'] ?? []);

        return ['cores' => self::number($r['cpu'] ?? null), 'ram' => self::gigabytes($r['ram'] ?? null), 'disk' => self::gigabytes($r['storage'] ?? null)];
    }

    /** True when the service runs on a VM this app can drive. */
    public function manages(Service $service): bool
    {
        return $service->vps_node_id !== null && filled($service->vm_id) && $service->vpsNode !== null;
    }

    private function spec(Service $service, string $package, string $template, string $password, ?string $slug = null): VpsSpec
    {
        $r = $this->planResources($service, $slug);
        // A Proxmox package may carry the size itself: "cores:memoryMB:diskGB", e.g. 4:8192:160.
        $sized = preg_match('/^(\d+):(\d+):(\d+)$/', $package, $m) ? [(int) $m[1], (int) $m[2], (int) $m[3]] : null;
        $user = $service->user;

        return new VpsSpec(
            hostname: $this->hostname($service),
            package: $package,
            template: $template,
            rootPassword: $password,
            sshKeys: $password !== '' ? $user->sshKeys()->pluck('public_key')->all() : [],
            cores: $sized[0] ?? self::number($r['cpu'] ?? null),
            ramMb: $sized[1] ?? (($gb = self::gigabytes($r['ram'] ?? null)) ? $gb * 1024 : null),
            diskGb: $sized[2] ?? self::gigabytes($r['storage'] ?? null),
            bandwidthGb: self::gigabytes($r['network'] ?? ($r['bandwidth'] ?? null)),
            email: (string) $user->email,
            clientName: (string) $user->name,
            clientRef: 'ah'.$user->id,
        );
    }

    /** RFC 1123 hostname: the order's domain when it is one, else vps{id}.{virtualization.hostname_suffix}. */
    private function hostname(Service $service): string
    {
        $domain = strtolower(trim((string) $service->domain));
        if ($domain !== '' && preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) {
            return $domain;
        }

        return 'vps'.$service->id.'.'.config('virtualization.hostname_suffix');
    }

    /** @return array<string, string> the plan's technical data (cpu, ram, storage, network, location) */
    private function planResources(Service $service, ?string $slug = null): array
    {
        $plan = app(\App\Services\Pricing\PricingService::class)->plan($slug ?? $service->plan_slug) ?? [];

        return (array) ($plan['resources'] ?? []) + (array) ($plan['specs'] ?? []);
    }

    private static function number(?string $text): ?int
    {
        return $text !== null && preg_match('/(\d+)/', $text, $m) ? (int) $m[1] : null;
    }

    /** "8 GB RAM" => 8, "1 TB NVMe" => 1024, "1,200 GB transfer" => 1200. */
    private static function gigabytes(?string $text): ?int
    {
        if ($text === null || ! preg_match('/([\d,.]+)\s*(TB|GB)/i', $text, $m)) {
            return null;
        }
        $n = (float) str_replace(',', '', $m[1]);

        return (int) round(strtoupper($m[2]) === 'TB' ? $n * 1024 : $n);
    }

    /** 20 characters with upper, lower, digit and symbol (no quotes or spaces, safe for every panel). */
    public function password(): string
    {
        $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!@#%^*-_=+'];
        $chars = array_map(fn ($set) => $set[random_int(0, strlen($set) - 1)], $sets);
        $all = implode('', $sets);
        while (count($chars) < 20) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        shuffle($chars);

        return implode('', $chars);
    }

    /** @return array{0: bool, 1: string} */
    private function run(Service $service, string $action, callable $call, array $meta = []): array
    {
        try {
            $message = $call($this->for($service));
        } catch (VirtualizationException $e) {
            report($e);
            Audit::log($action.'_failed', $service, $meta + ['error' => Str::limit($e->getMessage(), 200)]);

            return [false, 'Your server did not accept that just now. Please try again in a minute, or open a ticket.'];
        }
        Cache::forget("vps-status:{$service->id}");
        Audit::log($action, $service, $meta);

        return [true, $message];
    }
}
