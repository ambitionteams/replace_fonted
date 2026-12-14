<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DnsProvider;
use App\Models\SiteSetting;
use App\Services\Brand\BrandService;
use App\Services\Dns\DnsException;
use App\Services\Dns\DnsManager;
use App\Services\Dns\Drivers\VpsBindDriver;
use App\Services\Registrars\DomainOperations;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** DNS providers (Cloudflare API, PowerDNS VPS) and the default nameservers. Secrets are write-only. */
class DnsProviderController extends Controller
{
    private const HOST = '/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i';

    public function index(): View
    {
        return view('admin.dns.providers', [
            'providers' => DnsProvider::withCount('domains')->orderByDesc('is_default')->orderBy('name')->get(),
            'nameservers' => array_values(config('billing.nameservers')),
            'clientsCanChangeNameservers' => DomainOperations::clientsCanChangeNameservers(),
        ]);
    }

    /** Owner rule 4: whether clients may change their domain's nameservers (default off: they keep ours). */
    public function policy(Request $request, BrandService $brand): RedirectResponse
    {
        $on = $request->boolean('clients_can_change_nameservers');
        SiteSetting::updateOrCreate(['key' => 'clients_can_change_nameservers'], ['value' => $on ? '1' : '0']);
        $brand->flush();
        Audit::log('dns.client_nameservers_policy', null, ['clients_can_change' => $on]);

        return redirect()->to(route('admin.dns.providers').'#h-ns')->with('status', $on
            ? 'Clients can now change their nameservers.'
            : 'Clients keep our nameservers and manage their records in the zone editor.');
    }

    public function create(Request $request): View
    {
        $driver = array_key_exists($request->query('driver'), DnsProvider::DRIVERS) ? $request->query('driver') : 'cloudflare';
        $defaultAccount = match ($driver) {
            'powerdns' => 'localhost',
            'whm_dns', 'vps_bind' => 'root',
            default => null,
        };

        return view('admin.dns.provider-form', ['provider' => new DnsProvider(['driver' => $driver, 'is_active' => true, 'account_id' => $defaultAccount])]);
    }

    public function store(Request $request, BrandService $brand): RedirectResponse
    {
        $provider = DnsProvider::create($this->validated($request, null));
        $this->singleDefault($provider, $brand);
        Audit::log('dns.provider_created', $provider, ['name' => $provider->name, 'driver' => $provider->driver]);

        return redirect()->route('admin.dns.providers')->with('status', "{$provider->name} added. Use Test to check the connection.");
    }

    public function edit(DnsProvider $provider): View
    {
        return view('admin.dns.provider-form', ['provider' => $provider]);
    }

    public function update(Request $request, DnsProvider $provider, BrandService $brand): RedirectResponse
    {
        $data = $this->validated($request, $provider);
        if (array_key_exists('credentials', $data) || ($data['api_url'] ?? null) !== $provider->api_url) {
            $data['host_key'] = null; // new IP or password re-entered: trust the server key on the next login
        }
        $provider->forceFill($data)->save();
        $this->singleDefault($provider, $brand);
        Audit::log('dns.provider_updated', $provider, ['credential_changed' => array_key_exists('credentials', $data)]);

        return redirect()->route('admin.dns.providers')->with('status', "{$provider->name} saved.");
    }

    public function test(DnsProvider $provider, DnsManager $dns): RedirectResponse
    {
        try {
            $result = $dns->driver($provider)->test();
        } catch (DnsException $e) {
            $result = ['ok' => false, 'message' => $e->getMessage()];
        }
        Audit::log('dns.provider_tested', $provider, ['ok' => $result['ok']]);

        return back()->with($result['ok'] ? 'status' : 'error', "{$provider->name}: {$result['message']}");
    }

    /** Root-login VPS: installs and configures the DNS server (BIND) over SSH. Safe to press again. */
    public function setup(DnsProvider $provider, DnsManager $dns): RedirectResponse
    {
        $driver = $dns->driver($provider);
        if (! $driver instanceof VpsBindDriver) {
            abort(404);
        }
        @set_time_limit(360);

        try {
            $result = $driver->setup();
        } catch (DnsException $e) {
            $result = ['ok' => false, 'message' => $e->getMessage()];
        }
        Audit::log('dns.provider_setup', $provider, ['ok' => $result['ok']]);

        return back()->with($result['ok'] ? 'status' : 'error', "{$provider->name}: {$result['message']}");
    }

    public function destroy(DnsProvider $provider): RedirectResponse
    {
        if ($provider->domains()->exists()) {
            return back()->with('error', 'Zones still use this provider. Delete or move those zones first.');
        }
        $provider->delete();
        Audit::log('dns.provider_deleted', null, ['name' => $provider->name]);

        return redirect()->route('admin.dns.providers')->with('status', 'Provider removed.');
    }

    /** Default nameservers: shown to clients and used for PowerDNS zones and new hosting accounts. */
    public function nameservers(Request $request, BrandService $brand): RedirectResponse
    {
        $data = $request->validate([
            'ns' => ['required', 'array', 'min:2', 'max:4'],
            'ns.*' => ['nullable', 'string', 'max:253', 'regex:'.self::HOST],
        ], ['ns.*.regex' => 'Enter a hostname like ns1.example.com.']);
        $ns = array_values(array_unique(array_map('strtolower', array_filter($data['ns']))));
        if (count($ns) < 2) {
            return back()->withErrors(['ns' => 'Enter at least two different nameservers.'])->withInput();
        }
        $brand->set(['nameservers' => implode(',', $ns)]);
        Audit::log('dns.default_nameservers', null, ['nameservers' => $ns]);

        return back()->with('status', 'Default nameservers saved: '.implode(', ', $ns).'.');
    }

    private function validated(Request $request, ?DnsProvider $provider): array
    {
        $driver = (string) $request->input('driver');
        $needsCluster = in_array($driver, ['powerdns', 'whm_dns', 'vps_bind'], true);
        $urlRule = $driver === 'vps_bind'
            ? 'regex:/^(\[[0-9a-fA-F:]+\]|[A-Za-z0-9.-]+)(:\d{1,5})?$/'
            : 'url:https,http';
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'driver' => ['required', Rule::in(array_keys(DnsProvider::DRIVERS))],
            'api_url' => [Rule::requiredIf($needsCluster), 'nullable', $urlRule, 'max:255'],
            'account_id' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'credentials' => [$provider ? 'nullable' : 'required', 'string', 'max:2000'],
            'nameservers' => [Rule::requiredIf($needsCluster), 'nullable', 'string', 'max:600'],
        ], [
            'api_url.required' => match ($driver) {
                'whm_dns' => 'WHM needs the server URL, like https://whm.example.net:2087.',
                'vps_bind' => 'Enter the VPS IP address, like 203.0.113.10.',
                default => 'PowerDNS needs the API URL, like https://dns1.example.net:8081.',
            },
            'api_url.regex' => 'Enter an IP address or hostname, with :port only if SSH does not use 22.',
        ]);

        $data['is_default'] = $request->boolean('is_default');
        $data['is_active'] = $request->boolean('is_active');
        $data['nameservers'] = array_values(array_filter(array_map(fn ($n) => strtolower(trim($n)), preg_split('/[\s,]+/', (string) ($data['nameservers'] ?? ''))))) ?: null;
        foreach ($data['nameservers'] ?? [] as $ns) {
            if (! preg_match(self::HOST, $ns)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['nameservers' => "{$ns} is not a valid hostname."]);
            }
        }
        if ($needsCluster && count($data['nameservers'] ?? []) < 2) {
            throw \Illuminate\Validation\ValidationException::withMessages(['nameservers' => 'Enter at least two nameservers for this DNS cluster.']);
        }
        if (blank($data['credentials'] ?? null)) {
            unset($data['credentials']); // blank on edit = keep the stored secret
        }

        return $data;
    }

    private function singleDefault(DnsProvider $provider, BrandService $brand): void
    {
        if ($provider->is_default) {
            DnsProvider::whereKeyNot($provider->id)->update(['is_default' => false]);
            // Sync the default provider's nameservers into site settings so they show across client & domain pages.
            if (count($provider->nameservers ?? []) >= 2) {
                $brand->set(['nameservers' => implode(',', $provider->nameservers)]);
            }
        }
    }
}
