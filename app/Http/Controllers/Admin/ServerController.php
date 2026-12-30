<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Services\Provisioning\Drivers\CpanelDriver;
use App\Services\Provisioning\Provisioner;
use App\Services\Provisioning\ProvisioningException;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * cPanel/WHM and DirectAdmin servers. WHM signs in with an API token (recommended) or the root password; DirectAdmin with
 * a login key or password. The credential is write-only: encrypted at rest, never shown again, never logged.
 * "Load packages" reads the panel's package names so /{admin}/pricing can map each plan to one.
 */
class ServerController extends Controller
{
    /** Counts read within this many minutes are fresh: reopening the page does not ask the panel again. */
    private const LIVE_FRESH_MINUTES = 1;

    public function index(): View
    {
        // Servers whose IP is the hostname itself get it at once; the others when the live refresh runs.
        Server::whereNull('ip_address')->get()->each(fn (Server $s) => filter_var($s->hostname, FILTER_VALIDATE_IP) ? $s->resolveIp() : null);

        return view('admin.servers.index', [
            'servers' => Server::withCount(['services' => fn ($q) => $q->whereIn('status', ['active', 'suspended'])])->orderBy('name')->get(),
        ]);
    }

    /**
     * Opening the servers page asks each active panel for its account count and nameservers in the background (one
     * request per server, side by side), and returns the two refreshed cells. One refresh per server at a time (lock);
     * failures are shown on the row but not written to the audit log on every visit.
     */
    public function live(Server $server, Provisioner $provisioner): JsonResponse
    {
        $error = null;
        $fresh = fn ($at) => $at && $at->gt(now()->subMinutes(self::LIVE_FRESH_MINUTES));
        if ($server->is_active && ! ($fresh($server->accounts_checked_at) && $fresh($server->nameservers_checked_at))) {
            $lock = Cache::lock('server-live-'.$server->id, 90);
            if ($lock->get()) {
                try {
                    $error = $this->loadStats($server, $provisioner, audit: false);
                    $error ??= $this->loadNameservers($server, $provisioner, audit: false);
                } finally {
                    $lock->release();
                }
            }
        }
        $server->resolveIp();
        $server->refresh()->loadCount(['services' => fn ($q) => $q->whereIn('status', ['active', 'suspended'])]);

        return response()->json([
            'host' => view('admin.servers.partials.host', ['server' => $server])->render(),
            'accounts' => view('admin.servers.partials.accounts', ['server' => $server])->render(),
            'error' => $error,
        ]);
    }

    public function create(): View
    {
        return view('admin.servers.form', ['server' => new Server(['module' => 'cpanel', 'username' => 'root', 'auth_type' => 'token', 'verify_tls' => true, 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $server = Server::create($this->validated($request, null));
        Audit::log('server.created', $server, ['name' => $server->name, 'module' => $server->module]);

        return redirect()->route('admin.servers')->with('status', "{$server->name} added. Use Test to check the connection.");
    }

    public function edit(Server $server): View
    {
        return view('admin.servers.form', ['server' => $server]);
    }

    public function update(Request $request, Server $server): RedirectResponse
    {
        $data = $this->validated($request, $server);
        $server->update($data);
        if ($server->wasChanged('module')) {
            $server->update(['packages' => null, 'packages_loaded_at' => null]); // another panel's packages no longer apply
        }
        Audit::log('server.updated', $server, ['auth_type' => $server->auth_type, 'sign_in_changed' => array_key_exists('credentials', $data)]);

        return redirect()->route('admin.servers')->with('status', "{$server->name} saved.");
    }

    public function test(Server $server, Provisioner $provisioner): RedirectResponse
    {
        $result = $provisioner->driver($server)->testConnection();
        Audit::log('server.tested', $server, ['ok' => $result['ok']]);
        if ($result['ok']) {
            $this->loadStats($server, $provisioner); // a good connection also refreshes the account count
            $this->loadNameservers($server, $provisioner); // and the nameservers
        }

        return redirect()->route('admin.servers')->with($result['ok'] ? 'status' : 'error', "{$server->name}: {$result['message']}");
    }

    /** Opens WHM signed in (one-time session from the saved token): staff never type the root login. Audited. */
    public function login(Server $server, Provisioner $provisioner): RedirectResponse
    {
        $driver = $provisioner->driver($server);
        abort_unless($driver instanceof CpanelDriver, 404);
        try {
            $url = $driver->whmLoginUrl();
        } catch (ProvisioningException $e) {
            Audit::log('server.login_failed', $server, ['error' => $e->getMessage()]);

            return redirect()->route('admin.servers')->with('error', "{$server->name}: {$e->getMessage()}");
        }
        Audit::log('server.login', $server);

        return redirect()->away($url);
    }

    /** Reads how many accounts the panel holds (WHM listaccts: total, active, suspended) and keeps it on the server. */
    public function accounts(Server $server, Provisioner $provisioner): RedirectResponse
    {
        if ($error = $this->loadStats($server, $provisioner)) {
            return back()->with('error', "{$server->name}: {$error}");
        }
        $stats = $server->account_stats;

        return back()->with('status', "{$server->name}: {$stats['total']} ".str('account')->plural($stats['total'])." on the server"
            .($stats['suspended'] !== null ? " ({$stats['active']} active, {$stats['suspended']} suspended)." : '.'));
    }

    /** Reads the server's default nameservers from the panel (WHM get_nameserver_config) and shows them on the list. */
    public function nameservers(Server $server, Provisioner $provisioner): RedirectResponse
    {
        if ($error = $this->loadNameservers($server, $provisioner)) {
            return back()->with('error', "{$server->name}: {$error}");
        }

        return back()->with('status', $server->nameservers
            ? "{$server->name} nameservers: ".implode(', ', $server->nameservers).'.'
            : "{$server->name}: the panel has no nameservers set.");
    }

    /** @return string|null the error, or null when they were saved (an empty answer keeps what was typed in the form) */
    private function loadNameservers(Server $server, Provisioner $provisioner, bool $audit = true): ?string
    {
        try {
            $ns = $provisioner->driver($server)->nameservers();
        } catch (ProvisioningException $e) {
            $audit && Audit::log('server.nameservers_failed', $server, ['error' => $e->getMessage()]);

            return $e->getMessage();
        }
        $server->update(['nameservers' => $ns ?: $server->nameservers, 'nameservers_checked_at' => now()]);

        return null;
    }

    /** @return string|null the error, or null when the count was saved */
    private function loadStats(Server $server, Provisioner $provisioner, bool $audit = true): ?string
    {
        try {
            $stats = $provisioner->driver($server)->accountStats();
        } catch (ProvisioningException $e) {
            $audit && Audit::log('server.accounts_failed', $server, ['error' => $e->getMessage()]);

            return $e->getMessage();
        }
        $server->update(['account_stats' => $stats, 'accounts_checked_at' => now()]);

        return null;
    }

    /** Reads the package list from WHM (listpkgs) or DirectAdmin (CMD_API_PACKAGES_USER) and stores the names on the server. */
    public function packages(Server $server, Provisioner $provisioner): RedirectResponse
    {
        try {
            $packages = $provisioner->driver($server)->listPackages();
        } catch (ProvisioningException $e) {
            Audit::log('server.packages_failed', $server, ['error' => $e->getMessage()]);

            return back()->with('error', "{$server->name}: {$e->getMessage()}");
        }
        $server->update(['packages' => $packages, 'packages_loaded_at' => now()]);
        Audit::log('server.packages_loaded', $server, ['count' => count($packages)]);

        return back()->with('status', $packages
            ? "{$server->name}: ".count($packages).' '.str('package')->plural(count($packages)).' loaded. Pick them on each plan under Products & pricing > Set-up.'
            : "{$server->name} has no packages yet. Create them in the panel first.");
    }

    public function destroy(Server $server): RedirectResponse
    {
        if ($server->services()->whereIn('status', ['active', 'suspended'])->exists()) {
            return back()->with('error', 'Move or terminate the accounts on this server first, or mark it inactive.');
        }
        $server->delete();
        Audit::log('server.deleted', null, ['name' => $server->name]);

        return redirect()->route('admin.servers')->with('status', 'Server removed.');
    }

    /**
     * Owner 2026-12-16: deletes every inactive server with no active or suspended account (mostly old WHMCS servers).
     * Old terminated / cancelled services keep their record; their server link is cleared (nullOnDelete). The WHMCS
     * import only brings servers that still hold live accounts, so these do not come back.
     */
    public function destroyInactive(): RedirectResponse
    {
        $unused = Server::where('is_active', false)
            ->whereDoesntHave('services', fn ($q) => $q->whereIn('status', ['active', 'suspended']))
            ->whereDoesntHave('plans')
            ->get();
        $kept = Server::where('is_active', false)->count() - $unused->count();
        foreach ($unused as $server) {
            $server->delete();
            Audit::log('server.deleted', null, ['name' => $server->name, 'hostname' => $server->hostname, 'legacy_whmcs_server_id' => $server->legacy_whmcs_server_id, 'bulk' => 'inactive']);
        }

        return redirect()->route('admin.servers')->with('status', $unused->isEmpty()
            ? 'No unused inactive server to delete.'
            : $unused->count().' inactive '.str('server')->plural($unused->count()).' deleted: '.$unused->pluck('name')->join(', ').'.'
                .($kept ? " {$kept} inactive ".str('server')->plural($kept).' kept: '.($kept === 1 ? 'it still holds' : 'they still hold').' live accounts or a product.' : ''));
    }

    private function validated(Request $request, ?Server $server): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'module' => ['required', Rule::in(array_keys(Server::MODULES))],
            'hostname' => ['required', 'string', 'max:253', 'regex:/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'ip_address' => ['nullable', 'ip'],
            'username' => ['required', 'string', 'max:64'],
            'auth_type' => ['nullable', Rule::in(array_keys(Server::AUTH_TYPES))],
            'credentials' => [
                // A new server, or a switch between token and root password, needs the new secret.
                Rule::requiredIf(fn () => ! $server || ($request->input('module') === 'cpanel' && ($request->input('auth_type') ?: 'token') !== ($server->auth_type ?: 'token'))),
                'nullable', 'string', 'max:2000',
            ],
            'nameservers' => ['nullable', 'string', 'max:600'],
            'max_accounts' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ], [
            'hostname.regex' => 'Enter the server hostname, like server1.example.net.',
            'credentials.required' => 'Enter the API token or password for this sign-in method.',
        ]);

        $data['auth_type'] = $data['module'] === 'cpanel' ? (($data['auth_type'] ?? null) ?: 'token') : 'password';

        $data['verify_tls'] = $request->boolean('verify_tls');
        $data['is_active'] = $request->boolean('is_active');
        $data['nameservers'] = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) ($data['nameservers'] ?? ''))))) ?: null;
        if (blank($data['credentials'] ?? null)) {
            unset($data['credentials']); // blank on edit = keep the stored secret
        }

        return $data;
    }
}
