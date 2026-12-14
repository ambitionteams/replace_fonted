<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BillingCycle;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\DomainTld;
use App\Models\HostingPlan;
use App\Models\Server;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pricing Manager: every plan's prices per currency and cycle, specs and provisioning package, plus TLD
 * register/renew/transfer rates and exchange rates, on one screen. Prices are entered per month (per year for
 * yearly products such as SSL) and stored as cycle totals, as PricingService expects. Saves flush the pricing cache.
 */
class PricingController extends Controller
{
    public function index(): View
    {
        $groups = config('ambition_pricing.groups');
        // Only plans the catalogue sells (config/ambition_pricing.php). Retired plans a client service still uses stay in
        // the database for renewals but are hidden here (migration 2026_12_16_000004 deleted the unused ones).
        $catalogue = array_keys(app(\App\Services\Pricing\CatalogCompiler::class)->fromConfig()['plans']);
        $all = HostingPlan::with('prices')->orderBy('sort_order')->get();
        $plans = $all->whereIn('slug', $catalogue)->groupBy('group');
        $hiddenRetired = $all->whereNotIn('slug', $catalogue)->count();
        $currencies = Currency::orderByDesc('is_default')->orderBy('sort_order')->get();

        return view('admin.pricing', [
            'groups' => array_intersect_key($groups, $plans->all()) + array_diff_key($plans->all(), $groups),
            'groupNames' => $groups,
            'plans' => $plans,
            'currencies' => $currencies,
            'cycles' => BillingCycle::cases(),
            'hiddenRetired' => $hiddenRetired,
            'tlds' => DomainTld::with('prices')->orderBy('sort_order')->orderBy('tld')->get(),
            // vps = a virtual machine on a VPS node (server_package = the panel plan id, see VpsManager::packageFor).
            // Package names loaded from each panel ("Load packages" at /{admin}/servers): the plan's package becomes a select.
            'serverPackages' => Server::packagesByModule(),
            // Owner 2026-12-14: a hosting plan can be pinned to one WHM / DirectAdmin server (empty = any with free space).
            'servers' => Server::orderBy('name')->get(['id', 'name', 'module', 'is_active'])->groupBy('module'),
            'modules' => Server::MODULES + [\App\Services\Provisioning\Provisioner::VPS_MODULE => ['label' => 'VPS node (own KVM / Proxmox / Virtualizor / SolusVM)']] + \App\Services\Email\EmailProvisioner::modules(),
        ]);
    }

    public function plans(Request $request, string $group): RedirectResponse
    {
        $plans = HostingPlan::where('group', $group)->with('prices')->get()->keyBy('id');
        abort_if($plans->isEmpty(), 404);
        $codes = Currency::pluck('code')->all();
        $cycles = array_column(BillingCycle::cases(), 'value');

        $data = $request->validate([
            'plans' => ['required', 'array'],
            'plans.*.name' => ['required', 'string', 'max:60'],
            'plans.*.tagline' => ['nullable', 'string', 'max:160'],
            'plans.*.free_domain' => ['nullable', 'string', 'max:24', 'regex:/^[a-z0-9.]+$/'],
            'plans.*.server_module' => ['nullable', Rule::in([...array_keys(Server::MODULES), \App\Services\Provisioning\Provisioner::VPS_MODULE, ...array_keys(\App\Services\Email\EmailProvisioner::modules())])],
            'plans.*.server_package' => ['nullable', 'string', 'max:64'],
            'plans.*.server_id' => ['nullable', 'integer', Rule::exists('servers', 'id')],
            'plans.*.resources' => ['nullable', 'string', 'max:4000'],
            'plans.*.prices' => ['array'],
            'plans.*.prices.*' => ['array'],
            'plans.*.prices.*.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'plans.*.prices.*.*.renewal' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);
        $perYear = (config("ambition_pricing.groups.{$group}.per") ?? 'month') === 'year';

        DB::transaction(function () use ($data, $plans, $codes, $cycles, $perYear, $request) {
            foreach ($data['plans'] as $id => $input) {
                $plan = $plans->get((int) $id);
                if (! $plan) {
                    continue;
                }
                $plan->update([
                    'name' => $input['name'],
                    'tagline' => $input['tagline'] ?? null,
                    'free_domain' => ($input['free_domain'] ?? null) ? ltrim($input['free_domain'], '.') : null,
                    'is_active' => $request->boolean("plans.{$id}.is_active"),
                    'is_featured' => $request->boolean("plans.{$id}.is_featured"),
                    'server_module' => $input['server_module'] ?? null,
                    'server_package' => $input['server_package'] ?? null,
                    'server_id' => $this->serverFor($input),
                    'resources' => $this->parseResources($input['resources'] ?? '') ?: $plan->resources,
                ]);

                foreach ($input['prices'] ?? [] as $code => $byCycle) {
                    foreach ((array) $byCycle as $cycle => $amounts) {
                        if (! in_array($code, $codes, true) || ! in_array($cycle, $cycles, true)) {
                            continue;
                        }
                        $units = BillingCycle::from($cycle)->months() / ($perYear ? 12 : 1);
                        $row = $plan->prices->first(fn ($p) => $p->currency_code === $code && $p->billing_cycle === BillingCycle::from($cycle));
                        $price = $amounts['price'] ?? null;
                        $renewal = $amounts['renewal'] ?? null;

                        if ($price === null || $price === '') {
                            $row?->delete(); // empty = cycle not offered in this currency (auto-converted if the default has it)

                            continue;
                        }
                        $values = [
                            'price' => round((float) $price * $units, 2),
                            'renewal_price' => round((float) ($renewal !== null && $renewal !== '' ? $renewal : $price) * $units, 2),
                        ];
                        $row ? $row->update($values) : $plan->prices()->create($values + ['currency_code' => $code, 'billing_cycle' => $cycle]);
                    }
                }
            }
        });
        Audit::log('pricing.plans_updated', null, ['group' => $group, 'plans' => count($data['plans'])]);

        return redirect()->to(route('admin.pricing').'#group-'.$group)->with('status', ($this->groupName($group)).' saved. The site shows the new prices now.');
    }

    public function tlds(Request $request): RedirectResponse
    {
        $codes = Currency::pluck('code')->all();
        $data = $request->validate([
            'tlds' => ['required', 'array'],
            'tlds.*.prices.*.register' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'tlds.*.prices.*.renew' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'tlds.*.prices.*.transfer' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ]);
        $tlds = DomainTld::with('prices')->get()->keyBy('id');

        DB::transaction(function () use ($data, $tlds, $codes, $request) {
            foreach ($data['tlds'] as $id => $input) {
                $tld = $tlds->get((int) $id);
                if (! $tld) {
                    continue;
                }
                // Buying mode (auto_purchase) and registrar live on Registrars > How each extension is bought.
                $tld->update(['is_active' => $request->boolean("tlds.{$id}.is_active"), 'is_featured' => $request->boolean("tlds.{$id}.is_featured")]);
                foreach ($input['prices'] ?? [] as $code => $p) {
                    if (! in_array($code, $codes, true)) {
                        continue;
                    }
                    $row = $tld->prices->firstWhere('currency_code', $code);
                    if (($p['register'] ?? '') === '' || $p['register'] === null) {
                        $row?->delete();

                        continue;
                    }
                    $values = [
                        'register' => (float) $p['register'],
                        'renew' => (float) (($p['renew'] ?? '') !== '' ? $p['renew'] : $p['register']),
                        'transfer' => (float) (($p['transfer'] ?? '') !== '' ? $p['transfer'] : $p['register']),
                    ];
                    $row ? $row->update($values) : $tld->prices()->create($values + ['currency_code' => $code]);
                }
            }
        });
        Audit::log('pricing.tlds_updated', null, ['tlds' => count($data['tlds'])]);

        return redirect()->to(route('admin.pricing').'#tlds')->with('status', 'Domain prices saved.');
    }

    public function addTld(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tld' => ['required', 'string', 'max:32', 'regex:/^\.?[a-z0-9]+(\.[a-z0-9]+)*$/i'],
            'category' => ['required', Rule::in(['popular', 'india', 'tech', 'new'])],
        ]);
        $name = strtolower(ltrim($data['tld'], '.'));
        if (DomainTld::where('tld', $name)->exists()) {
            return back()->withErrors(['tld' => ".{$name} is already in the list."], 'tld');
        }
        DomainTld::create(['tld' => $name, 'category' => $data['category'], 'is_active' => false, 'sort_order' => 999]);
        Audit::log('pricing.tld_added', null, ['tld' => $name]);

        return redirect()->to(route('admin.pricing').'#tlds')->with('status', ".{$name} added as inactive. Enter its prices, tick Active and save.");
    }

    public function currencies(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rates' => ['required', 'array'],
            'rates.*' => ['required', 'numeric', 'gt:0', 'max:100000'],
        ]);
        foreach (Currency::where('is_default', false)->get() as $currency) {
            if (isset($data['rates'][$currency->code])) {
                $currency->update(['exchange_rate' => $data['rates'][$currency->code]]);
            }
        }
        Audit::log('pricing.exchange_rates_updated', null, $data['rates']);

        return redirect()->to(route('admin.pricing').'#currencies')->with('status', 'Exchange rates saved.');
    }

    /** The pinned server, kept only when it runs the plan's panel (another module clears it). */
    private function serverFor(array $input): ?int
    {
        $id = (int) ($input['server_id'] ?? 0);

        return $id && Server::whereKey($id)->where('module', $input['server_module'] ?? '')->exists() ? $id : null;
    }

    /** "cpu: 2 cores" lines -> ['cpu' => '2 cores']. */
    private function parseResources(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) as $line) {
            if (preg_match('/^\s*([a-z0-9_]{1,32})\s*:\s*(.{1,200}?)\s*$/i', $line, $m)) {
                $out[strtolower($m[1])] = $m[2];
            }
        }

        return $out;
    }

    private function groupName(string $group): string
    {
        return config("ambition_pricing.groups.{$group}.name") ?? ucfirst($group);
    }
}
