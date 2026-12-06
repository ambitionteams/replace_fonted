<?php

namespace App\Services\Virtualization;

use App\Models\Service;
use App\Models\VpsNode;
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
