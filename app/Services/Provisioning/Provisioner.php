<?php

namespace App\Services\Provisioning;

use App\Models\HostingPlan;
use App\Models\Server;
use App\Models\Service;
use App\Services\Provisioning\Drivers\CpanelDriver;
use App\Services\Provisioning\Drivers\DirectAdminDriver;
use App\Support\Audit;
use Illuminate\Support\Str;

/**
 * Runs the hosting lifecycle against the right control panel. A plan is automated when hosting_plans.server_module
 * (cpanel / directadmin) and server_package are set at /admin/pricing; otherwise its services are handled by staff
 * and only the local status changes. Failures are stored on services.provisioning_error and audited, never thrown
 * at the client.
 */
class Provisioner
{
    /** Reason used by billing:process-overdue; payment lifts only this kind of suspension. */
    public const OVERDUE_REASON = 'Overdue invoice';

    public function driver(Server $server): ServerDriver
    {
        return match ($server->module) {
            'cpanel' => new CpanelDriver($server),
            'directadmin' => new DirectAdminDriver($server),
            default => throw new ProvisioningException("Unknown server module {$server->module}."),
        };
    }

    /** cpanel/directadmin + package for the service's plan, or null when the plan is provisioned by hand. */
    public function automation(Service $service, ?string $slug = null): ?array
    {
        $plan = HostingPlan::where('slug', $slug ?? $service->plan_slug)->first(['server_module', 'server_package']);

        return $plan && $plan->server_module && $plan->server_package
            ? ['module' => $plan->server_module, 'package' => $plan->server_package]
            : null;
    }

    /** Creates the control panel account for a newly paid service. Returns false when it failed (error recorded). */
    public function create(Service $service): bool
    {
        $auto = $this->automation($service);
        if (! $auto || $service->server_id) {
            return true;
        }
        if (! $service->domain) {
            return $this->fail($service, 'create', 'The order has no domain name for the hosting account.');
        }

        $server = $this->pickServer($auto['module']);
        if (! $server) {
            return $this->fail($service, 'create', "No active {$auto['module']} server with free capacity.");
        }

        $username = $this->username($service->domain, $server);
        $password = Str::password(18, symbols: false);

        try {
            $this->driver($server)->createAccount($service, $auto['package'], $username, $password, $service->user->email);
        } catch (ProvisioningException $e) {
            return $this->fail($service, 'create', $e->getMessage());
        }

        $service->forceFill(['server_id' => $server->id, 'username' => $username, 'password' => $password, 'provisioning_error' => null])->save();
        Audit::log('service.provisioned', $service, ['server' => $server->name, 'username' => $username]);

        return true;
    }

    public function suspend(Service $service, string $reason): bool
    {
        if ($service->status !== 'active') {
            return true;
        }
        if (! $this->run($service, 'suspend', fn (ServerDriver $d) => $d->suspend($service, $reason))) {
            return false;
        }
        $service->forceFill(['status' => 'suspended', 'suspended_at' => now(), 'suspension_reason' => $reason])->save();
        Audit::log('service.suspended', $service, ['reason' => $reason]);

        return true;
    }

    public function unsuspend(Service $service): bool
    {
        if ($service->status !== 'suspended') {
            return true;
        }
        if (! $this->run($service, 'unsuspend', fn (ServerDriver $d) => $d->unsuspend($service))) {
            return false;
        }
        $service->forceFill(['status' => 'active', 'suspended_at' => null, 'suspension_reason' => null])->save();
        Audit::log('service.unsuspended', $service);

        return true;
    }

    public function terminate(Service $service): bool
    {
        if (in_array($service->status, ['terminated', 'cancelled'], true)) {
            return true;
        }
        if (! $this->run($service, 'terminate', fn (ServerDriver $d) => $d->terminate($service))) {
            return false;
        }
        $service->forceFill(['status' => 'terminated', 'terminated_at' => now()])->save();
        Audit::log('service.terminated', $service);

        return true;
    }

    /** Moves the account to the package of $toSlug (upgrade now, or a downgrade at renewal). */
    public function changePackage(Service $service, string $toSlug): bool
    {
        $auto = $this->automation($service, $toSlug);

        return ! $auto || $this->run($service, 'change_package', fn (ServerDriver $d) => $d->changePackage($service, $auto['package']));
    }

    public function ssoUrl(Service $service, string $target = 'panel'): string
    {
        if (! $service->hasPanel() || ! $service->server) {
            throw new ProvisioningException('This service has no control panel account yet.');
        }

        return $this->driver($service->server)->ssoUrl($service, $target);
    }

    private function run(Service $service, string $action, callable $call): bool
    {
        if (! $service->server_id || ! $service->username || ! $service->server) {
            return true; // handled by hand: only the local status changes
        }
        try {
            $call($this->driver($service->server));
        } catch (ProvisioningException $e) {
            return $this->fail($service, $action, $e->getMessage());
        }
        if ($service->provisioning_error) {
            $service->forceFill(['provisioning_error' => null])->save();
        }

        return true;
    }

    private function fail(Service $service, string $action, string $message): bool
    {
        $service->forceFill(['provisioning_error' => now()->format('Y-m-d H:i')." {$action}: {$message}"])->save();
        Audit::log('service.provisioning_failed', $service, ['action' => $action, 'error' => $message]);
        report(new ProvisioningException("Service {$service->id} {$action}: {$message}"));

        return false;
    }

    private function pickServer(string $module): ?Server
    {
        return Server::where('module', $module)->where('is_active', true)
            ->withCount(['services' => fn ($q) => $q->whereIn('status', ['active', 'suspended'])])
            ->get()
            ->filter(fn (Server $s) => ! $s->max_accounts || $s->services_count < $s->max_accounts)
            ->sortBy('services_count')
            ->first();
    }

    /** cPanel rules: starts with a letter, lowercase letters/digits, at most 16 (we use 8 + a number when taken). */
    private function username(string $domain, Server $server): string
    {
        $base = preg_replace('/[^a-z0-9]/', '', strtolower(strtok($domain, '.')));
        $base = ltrim($base, '0123456789') ?: 'site';
        $base = substr($base, 0, 8);
        $username = $base;
        for ($i = 1; Service::where('server_id', $server->id)->where('username', $username)->exists(); $i++) {
            $username = substr($base, 0, 6).$i;
        }

        return $username;
    }
}
