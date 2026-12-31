<?php

namespace App\Services\Provisioning;

use App\Models\HostingPlan;
use App\Models\Server;
use App\Models\Service;
use App\Services\Orders\OrderGate;
use App\Services\Provisioning\Drivers\CpanelDriver;
use App\Services\Provisioning\Drivers\DirectAdminDriver;
use App\Services\Email\EmailProviderException;
use App\Services\Email\EmailProvisioner;
use App\Enums\BillingCycle;
use App\Mail\HostingReady;
use App\Mail\VpsReady;
use App\Services\Virtualization\VirtualizationException;
use App\Services\Virtualization\VpsManager;
use App\Support\Audit;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Runs the hosting lifecycle against the right control panel. A plan is automated when hosting_plans.server_module
 * (cpanel / directadmin, or vps for a virtual machine through VpsManager) and server_package are set at /admin/pricing; otherwise its services are handled by staff
 * and only the local status changes. Failures are stored on services.provisioning_error and audited, never thrown
 * at the client.
 */
class Provisioner
{
    /** Reason used by billing:process-overdue; payment lifts only this kind of suspension. */
    public const OVERDUE_REASON = 'Overdue invoice';

    /** A suspension reason typed or set in WHMCS ("Overdue on Payment") that means the client did not pay: it lifts when they do. */
    public static function meansUnpaid(string $reason): bool
    {
        return preg_match('/over\s?due|unpaid|not\s+paid|non[\s-]?payment|payment\s+(due|pending)|pending\s+payment/i', $reason) === 1
            && preg_match('/abuse|spam|malware|virus|phish|fraud|hack|attack|charge\s?back|dispute|illegal/i', $reason) !== 1;
    }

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
        $plan = HostingPlan::where('slug', $slug ?? $service->plan_slug)->first(['server_module', 'server_package', 'server_id']);

        return $plan && $plan->server_module && ($plan->server_package || EmailProvisioner::handles($plan->server_module))
            ? ['module' => $plan->server_module, 'package' => $plan->server_package, 'server_id' => $plan->server_id]
            : null;
    }

    /**
     * Creates the control panel account (cPanel / DirectAdmin) or the virtual machine (server_module = vps) for a newly
     * paid service. Returns false when it failed: the error is recorded and the service goes back to "pending" until
     * staff retry from /admin/services ("Retry provisioning"). Success activates it. $retry: staff pressed it for this one
     * service, after they looked in the panel (see VPS_UNSURE).
     */
    public function create(Service $service, bool $retry = false): bool
    {
        // The request that took the payment, the queue and staff may all ask for the same account: one at a time, on fresh data.
        $lock = Cache::lock('provision-service:'.$service->id, 960); // longer than the queue worker may take (900 s)
        try {
            $lock->block(45);
        } catch (LockTimeoutException) {
            return true; // still being created by the other one, which records its own result
        }
        try {
            $service->refresh();
            if ($retry && self::unsure($service)) {
                $service->forceFill(['provisioning_error' => null])->save();
            }

            return $this->createNow($service);
        } finally {
            $lock->release();
        }
    }

    private function createNow(Service $service): bool
    {
        $auto = $this->automation($service);
        if (! $auto || in_array($service->status, ['terminated', 'cancelled'], true)) {
            return true;
        }
        // Brought over from WHMCS while live: it exists already (bought / built there). Never buy or build it again.
        if ($service->legacy_whmcs_service_id && $service->status !== 'pending') {
            return true;
        }
        // Nothing is built or bought before the payment, whoever asks.
        if ($service->status !== 'active' && ($blocked = OrderGate::reason($service, true))) {
            return $this->fail($service, 'create', $blocked);
        }
        if (EmailProvisioner::handles($auto['module'])) {
            return app(EmailProvisioner::class)->create($service, $auto['module'], $auto['package']);
        }
        if ($auto['module'] === self::VPS_MODULE) {
            return $this->createVps($service, $auto['package']);
        }
        // Built already: a server AND a username. Staff may have only chosen the server, then the account is still missing.
        if ($service->server_id && filled($service->username)) {
            $this->activate($service);

            return true;
        }
        if (! $service->domain) {
            return $this->fail($service, 'create', 'The order has no domain name for the hosting account.', pending: true);
        }

        $chosen = $service->server_id ?: ($auto['server_id'] ?? null);
        $server = $this->pickServer($auto['module'], $chosen);
        if (! $server) {
            return $this->fail($service, 'create', $service->server_id
                ? 'The server chosen for this service is switched off, full or not a '.$auto['module'].' server. Choose another one under Product details, then retry.'
                : ($chosen
                ? 'The server assigned to this plan is switched off, full or not a '.$auto['module'].' server. Change it under Products & pricing (the plan Set-up tab), then retry.'
                : "No active {$auto['module']} server with free capacity."), pending: true);
        }

        $username = $this->username($service->domain, $server);
        $password = Str::password(18, symbols: false);

        try {
            $this->driver($server)->createAccount($service, $auto['package'], $username, $password, $service->user->email);
        } catch (ProvisioningException $e) {
            return $this->fail($service, 'create', $e->getMessage(), pending: true);
        } catch (Throwable $e) {
            // Anything unexpected must show on the service too, not only in the failed jobs table.
            report($e);

            return $this->fail($service, 'create', 'Unexpected error ('.class_basename($e).'). Check that the server is reachable, then retry.', pending: true);
        }

        $service->forceFill(['server_id' => $server->id, 'username' => $username, 'password' => $password, 'provisioning_error' => null])->save();
        if (! $this->stillWanted($service)) {
            return false;
        }
        $this->activate($service);
        Audit::log('service.provisioned', $service, ['server' => $server->name, 'username' => $username]);
        $this->hostingReady($service);

        return true;
    }

    /** hosting_plans.server_module for plans whose services are virtual machines on a VPS node (VpsManager). */
    public const VPS_MODULE = 'vps';

    /** The panel never confirmed the build: only staff may start another one, after a look in the panel. */
    public const VPS_UNSURE = 'The build was started, but the panel has not confirmed it. Wait a few minutes, then look in the panel: if the server is there, link it to this service (VPS node and VM id). If it is not, press Retry provisioning.';

    public static function unsure(Service $service): bool
    {
        return str_contains((string) $service->provisioning_error, self::VPS_UNSURE);
    }

    /** Staff may cancel while the panel is working: then the new account is kept on record, but nothing becomes active. */
    private function stillWanted(Service $service): bool
    {
        $service->refresh();
        if (! in_array($service->status, ['cancelled', 'terminated'], true)) {
            return true;
        }

        return $this->fail($service, 'create', 'The service was cancelled while its account was being made. The account exists on the server: press Terminate to delete it there.');
    }

    /** Builds the VM; the client gets a "server ready" email that sends them to the panel to set the root password. */
    private function createVps(Service $service, string $package): bool
    {
        if ($service->vps_node_id && filled($service->vm_id)) {
            $this->activate($service);

            return true;
        }
        if (self::unsure($service)) {
            return false;
        }
        // Saved before the build: when this process is killed half way, nothing starts a second server by itself.
        $service->forceFill(['provisioning_error' => now('Asia/Kolkata')->format('Y-m-d H:i').' create: '.self::VPS_UNSURE])->save();
        try {
            app(VpsManager::class)->provision($service, $package);
        } catch (VirtualizationException|InvalidArgumentException $e) {
            $late = preg_match('/timed?\s?-?out|still running/i', $e->getMessage()) === 1; // it may have been built all the same

            return $this->fail($service, 'create', $e->getMessage().($late ? ' '.self::VPS_UNSURE : ''), pending: true);
        }
        $service->forceFill(['provisioning_error' => null])->save();
        if (! $this->stillWanted($service)) {
            return false;
        }
        $this->activate($service);
        Audit::log('service.provisioned', $service, ['vps_node_id' => $service->vps_node_id, 'vm_id' => $service->vm_id]);

        try {
            Mail::to($service->user->email)->send(new VpsReady($service));
        } catch (Throwable $e) {
            report($e);
        }

        return true;
    }

    /** A paid service whose account now exists: active, with its term from today, unless billing already dated it. */
    private function activate(Service $service): void
    {
        if ($service->status === 'pending') {
            $cycle = BillingCycle::tryFrom((string) $service->cycle);
            OrderGate::allow(fn () => $service->forceFill([
                'status' => 'active',
                'activated_at' => $service->activated_at ?? now(),
                'next_due_at' => $service->next_due_at ?? ($cycle ? now()->addMonthsNoOverflow($cycle->months()) : null),
            ])->save());
        }
    }

    /** "Your hosting is ready" for the client: domain, username and nameservers, never the password. */
    public function hostingReady(Service $service): void
    {
        if (! $service->isHosting() || ! $service->hasPanel() || $service->legacy_whmcs_service_id) {
            return;
        }
        try {
            Mail::to($service->user->email)->send(new HostingReady($service->load('server')));
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function suspend(Service $service, string $reason): bool
    {
        if ($service->status === 'suspended') {
            return $this->suspendOnServer($service); // the status alone (WHMCS import, set by hand) says nothing about the server
        }
        if ($service->status !== 'active') {
            return true;
        }
        if (! $this->run($service, 'suspend', fn (ServerDriver $d) => $d->suspend($service, $reason), fn (VpsManager $v) => $v->lifecycle($service, 'suspend'))) {
            return false;
        }
        $service->forceFill(['status' => 'suspended', 'suspended_at' => now(), 'suspension_reason' => $reason])->save();
        Audit::log('service.suspended', $service, ['reason' => $reason]);

        return true;
    }

    /** A hosting account on a panel of ours (not a VM, not an email product), so its real state can be read and changed. */
    public function hasPanelAccount(Service $service): bool
    {
        return $service->server_id && filled($service->username) && $service->server
            && ! $service->vm_id && ! $service->provider_order_id;
    }

    /**
     * Suspended here but still running on the server (owner 2026-12-30: WHMCS often had only the status): asks the panel first
     * and suspends the account only when it runs. The status and reason here stay as they are.
     */
    public function suspendOnServer(Service $service): bool
    {
        if ($service->status !== 'suspended' || ! $this->hasPanelAccount($service)) {
            return true;
        }
        $user = strtolower((string) $service->username);
        $done = false;
        $ok = $this->run($service, 'suspend', function (ServerDriver $d) use ($service, $user, &$done) {
            $state = $d->suspensions([$user]);
            if (! array_key_exists($user, $state)) {
                throw new ProvisioningException("There is no account {$user} on {$service->server->name}.");
            }
            if ($state[$user] !== true) {
                $d->suspend($service, $service->suspension_reason ?: 'Suspended');
                $done = true;
            }
        });
        if ($ok && $done) {
            $service->suspended_at ?? $service->forceFill(['suspended_at' => now()])->save();
            Audit::log('service.suspended_on_server', $service, ['server' => $service->server->name, 'username' => $user]);
        }

        return $ok;
    }

    /** The other way round: active here, but the panel still has the account suspended. */
    private function unsuspendOnServer(Service $service): bool
    {
        if (! $this->hasPanelAccount($service)) {
            return true;
        }
        $done = false;
        $ok = $this->run($service, 'unsuspend', function (ServerDriver $d) use ($service, &$done) {
            if (($d->suspensions([(string) $service->username])[strtolower((string) $service->username)] ?? null) === true) {
                $d->unsuspend($service);
                $done = true;
            }
        });
        if ($ok && $done) {
            Audit::log('service.unsuspended_on_server', $service, ['server' => $service->server->name, 'username' => $service->username]);
        }

        return $ok;
    }

    /** A panel may refuse to unsuspend an account that was never suspended there: that is fine when it really runs. */
    private function startAccount(ServerDriver $driver, Service $service): void
    {
        try {
            $driver->unsuspend($service);
        } catch (ProvisioningException $e) {
            $user = strtolower((string) $service->username);
            try {
                $running = ($driver->suspensions([$user])[$user] ?? null) === false;
            } catch (ProvisioningException) {
                $running = false;
            }
            if (! $running) {
                throw $e;
            }
        }
    }

    public function unsuspend(Service $service): bool
    {
        if ($service->status === 'active') {
            return $this->unsuspendOnServer($service);
        }
        if ($service->status !== 'suspended') {
            return true;
        }
        // Suspended before it was ever active: running it would go around the order.
        if (! $service->activated_at && ($blocked = OrderGate::reason($service))) {
            return $this->fail($service, 'unsuspend', $blocked);
        }
        if (! $this->run($service, 'unsuspend', fn (ServerDriver $d) => $this->startAccount($d, $service), fn (VpsManager $v) => $v->lifecycle($service, 'unsuspend'))) {
            return false;
        }
        $service->forceFill(['status' => 'active', 'suspended_at' => null, 'suspension_reason' => null])->save();
        Audit::log('service.unsuspended', $service);

        return true;
    }

    /** A cancelled service whose account or VM is still on the server (and not taken over by another service): staff can delete it. */
    public function accountLeft(Service $service): bool
    {
        if ($service->status !== 'cancelled') {
            return false;
        }
        if (app(VpsManager::class)->manages($service)) {
            return ! Service::whereKeyNot($service->id)->where('vps_node_id', $service->vps_node_id)->where('vm_id', $service->vm_id)->whereNotIn('status', ['cancelled', 'terminated'])->exists();
        }

        return $this->hasPanelAccount($service)
            && ! Service::whereKeyNot($service->id)->where('server_id', $service->server_id)->where('username', $service->username)->whereNotIn('status', ['cancelled', 'terminated'])->exists();
    }

    public function terminate(Service $service): bool
    {
        if ($service->status === 'terminated' || ($service->status === 'cancelled' && ! $this->accountLeft($service))) {
            return true;
        }
        if (! $this->run($service, 'terminate', fn (ServerDriver $d) => $d->terminate($service), fn (VpsManager $v) => $v->lifecycle($service, 'terminate'))) {
            return false;
        }
        $service->forceFill(['status' => 'terminated', 'terminated_at' => now()])->save();
        Audit::log('service.terminated', $service);

        return true;
    }

    /** Text of the note on a service whose paid plan change must be done by hand; saving its Product details takes it away. */
    public const PLAN_BY_HAND = 'The client paid for a plan change and this service is not changed automatically.';

    /** True when changePackage() really changes something on a server. */
    public function changesItself(Service $service, string $toSlug): bool
    {
        $auto = $this->automation($service, $toSlug);
        if (! $auto || EmailProvisioner::handles($auto['module'])) {
            return false;
        }

        return $auto['module'] === self::VPS_MODULE
            ? app(VpsManager::class)->canResize($service, $auto['package'])
            : $this->hasPanelAccount($service);
    }

    /** Moves the account to the package of $toSlug (upgrade now, or a downgrade at renewal). */
    public function changePackage(Service $service, string $toSlug): bool
    {
        $auto = $this->automation($service, $toSlug);

        return ! $auto || $this->run($service, 'change_package', fn (ServerDriver $d) => $d->changePackage($service, $auto['package']),
            fn (VpsManager $v) => $auto['module'] === self::VPS_MODULE && $v->resize($service, $auto['package'], $toSlug));
    }

    /**
     * Sets a new control panel password chosen by the client (cPanel passwd / DirectAdmin CMD_API_USER_PASSWD) and keeps
     * it encrypted on the service. Throws ProvisioningException with the panel's reason; the password is never logged.
     */
    public function changePassword(Service $service, string $password): void
    {
        if (! $service->hasPanel() || ! $service->server) {
            throw new ProvisioningException('This service has no control panel account yet.');
        }
        $this->driver($service->server)->changePassword($service, $password);
        $service->forceFill(['password' => $password])->save();
        Audit::log('service.panel_password_changed', $service);
    }

    public function ssoUrl(Service $service, string $target = 'panel'): string
    {
        if (! $service->hasPanel() || ! $service->server) {
            throw new ProvisioningException('This service has no control panel account yet.');
        }

        return $this->driver($service->server)->ssoUrl($service, $target);
    }

    /** $call runs against the hosting account, $vm against the virtual machine when the service has one. */
    private function run(Service $service, string $action, callable $call, ?callable $vm = null): bool
    {
        $vps = app(VpsManager::class);
        if ($vm && $vps->manages($service)) {
            try {
                $vm($vps);
            } catch (VirtualizationException|InvalidArgumentException $e) {
                return $this->fail($service, $action, $e->getMessage());
            }
            if ($service->provisioning_error) {
                $service->forceFill(['provisioning_error' => null])->save();
            }

            return true;
        }
        if ($service->provider_order_id && EmailProvisioner::handles($service->providerData('module'))) {
            try {
                app(EmailProvisioner::class)->lifecycle($service, $action);
            } catch (EmailProviderException $e) {
                return $this->fail($service, $action, $e->getMessage());
            }
            if ($service->provisioning_error) {
                $service->forceFill(['provisioning_error' => null])->save();
            }

            return true;
        }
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

    /** Records the error for staff; $pending puts a paid service whose account could not be created back to pending. */
    private function fail(Service $service, string $action, string $message, bool $pending = false): bool
    {
        $service->forceFill(['provisioning_error' => now('Asia/Kolkata')->format('Y-m-d H:i')." {$action}: {$message}"]
            + ($pending && $service->status === 'active' ? ['status' => 'pending'] : []))->save();
        Audit::log('service.provisioning_failed', $service, ['action' => $action, 'error' => $message]);
        report(new ProvisioningException("Service {$service->id} {$action}: {$message}"));

        return false;
    }

    /** The plan's assigned server (owner 2026-12-14: only that one), else the active server of that panel with the fewest accounts. */
    private function pickServer(string $module, ?int $serverId = null): ?Server
    {
        return Server::where('module', $module)->where('is_active', true)
            ->when($serverId, fn ($q) => $q->whereKey($serverId))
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
