<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BillingCycle;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\DomainTld;
use App\Models\HostingPlan;
use App\Models\Server;
use App\Services\Email\EmailProvisioner;
use App\Services\Pricing\CatalogCompiler;
use App\Services\Provisioning\PaidSetups;
use App\Services\Provisioning\Provisioner;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Products & pricing, laid out like WHMCS (owner 2026-12-14): a list of products per group, one edit page per plan
 * (Details / Pricing / Setup: manual or automatic, panel, server, package / Specs), and domain pricing on its own page.
 * Prices are entered per month (per year for yearly products) and stored as cycle totals, as PricingService expects.
 * Saves flush the pricing cache (model events).
 */
class PricingController extends Controller
{
    /** How a group is set up automatically: hosting panels, a VPS node, an email provider, or never (an add-on). */
    private const KIND = [
        'vps' => 'vps', 'agent' => 'vps',
        'email' => 'email', 'workspace' => 'email',
        'vps-managed' => 'addon',
        'rdp' => 'manual', 'residential' => 'manual',
    ];

    public function index(): View
    {
        $groups = config('ambition_pricing.groups');
        // Only plans the catalogue sells (config/ambition_pricing.php). Retired plans a client service still uses stay in
        // the database for renewals but are hidden here.
        $catalogue = array_keys(app(CatalogCompiler::class)->fromConfig()['plans']);
        $all = HostingPlan::with(['prices', 'server:id,name'])->orderBy('sort_order')->get();
        $plans = $all->whereIn('slug', $catalogue)->groupBy('group');

        return view('admin.pricing.index', [
            'groups' => array_intersect_key($groups, $plans->all()),
            'plans' => $plans,
            'hiddenRetired' => $all->whereNotIn('slug', $catalogue)->count(),
            'currency' => Currency::where('is_default', true)->first() ?? Currency::first(),
            'modules' => $this->allModules(),
        ]);
    }

    public function edit(HostingPlan $plan): View
    {
        $plan->load('prices');
        $group = config("ambition_pricing.groups.{$plan->group}") ?? ['name' => ucfirst($plan->group)];
        $perYear = ($group['per'] ?? 'month') === 'year';
        $used = $plan->prices->map(fn ($r) => $r->billing_cycle->value)->unique()->all();
        $wanted = $perYear ? ['annually', 'biennially', 'triennially'] : ['monthly', 'quarterly', 'semiannually', 'annually'];
        $terms = CatalogCompiler::fixedTerms($plan->group);
        if ($terms) {
            $used = $wanted = ['monthly']; // the only price typed: every longer term is monthly x months (owner 2026-12-26)
        }
        $kind = $this->kind($plan->group);

        return view('admin.pricing.edit', [
            'plan' => $plan,
            'group' => $group,
            'perYear' => $perYear,
            'autoCycles' => array_map(fn ($c) => BillingCycle::from($c), array_values(array_diff($terms ?? [], ['monthly']))),
            'currencies' => Currency::orderByDesc('is_default')->orderBy('sort_order')->get(),
            'cycles' => array_values(array_filter(BillingCycle::cases(), fn ($c) => in_array($c->value, array_merge($used, $wanted), true))),
            'kind' => $kind,
            'modules' => $this->modulesFor($kind, $plan->server_module),
            // Hosting: every panel server with the packages read by "Load packages" (the package list follows the server).
            'servers' => Server::orderBy('name')->get(['id', 'name', 'module', 'hostname', 'is_active', 'packages', 'packages_loaded_at']),
            'siblings' => HostingPlan::where('group', $plan->group)->orderBy('sort_order')->get(['id', 'name', 'slug']),
        ]);
    }

    public function update(Request $request, HostingPlan $plan): RedirectResponse
    {
        $input = $request->validate($this->planRules(''));
        $this->savePlan($plan, $input, $request->boolean('is_active'), $request->boolean('is_featured'));
        Audit::log('pricing.plan_updated', $plan, ['slug' => $plan->slug, 'setup' => $plan->server_module ?: 'manual', 'server_id' => $plan->server_id, 'package' => $plan->server_package]);

        $waiting = $this->buildWaiting([$plan->slug]);

        return redirect()->route('admin.pricing.plan', $plan)->with('status', "{$plan->name} saved. The site shows the new prices now."
            .($waiting ? " {$waiting} paid ".Str::plural('order', $waiting).' of this plan '.($waiting === 1 ? 'is' : 'are').' being set up now.' : ''));
    }

    /** Older bulk form (one group at once): kept for API-style posts and existing tools. */
    public function plans(Request $request, string $group): RedirectResponse
    {
        $plans = HostingPlan::where('group', $group)->with('prices')->get()->keyBy('id');
        abort_if($plans->isEmpty(), 404);
        $data = $request->validate(['plans' => ['required', 'array']] + $this->planRules('plans.*.'));

        DB::transaction(function () use ($data, $plans, $request) {
            foreach ($data['plans'] as $id => $input) {
                if ($plan = $plans->get((int) $id)) {
                    $this->savePlan($plan, $input, $request->boolean("plans.{$id}.is_active"), $request->boolean("plans.{$id}.is_featured"));
                }
            }
        });
        $this->buildWaiting($plans->pluck('slug')->all());
        Audit::log('pricing.plans_updated', null, ['group' => $group, 'plans' => count($data['plans'])]);

        return redirect()->route('admin.pricing')->with('status', $this->groupName($group).' saved. The site shows the new prices now.');
    }

    public function domains(): View
    {
        return view('admin.pricing.domains', [
            'currencies' => Currency::orderByDesc('is_default')->orderBy('sort_order')->get(),
            'tlds' => DomainTld::with('prices')->orderBy('sort_order')->orderBy('tld')->get(),
        ]);
    }

    public function tlds(Request $request): RedirectResponse
    {
        $codes = Currency::pluck('code')->all();
        $tlds = DomainTld::with('prices')->get()->keyBy('id');
        $names = [];
        foreach ($tlds as $id => $tld) {
            foreach ($codes as $code) {
                foreach (['register', 'renew', 'transfer'] as $action) {
                    $names["tlds.{$id}.prices.{$code}.{$action}"] = ".{$tld->tld} {$code} {$action} price";
                }
            }
        }
        // A price of 0 would sell the domain for nothing, so an extension without a price is switched off instead.
        $price = ['bail', 'nullable', 'numeric', 'gt:0', 'max:999999'];
        $data = $request->validate([
            'tlds' => ['required', 'array'],
            'tlds.*.prices.*.register' => $price,
            'tlds.*.prices.*.renew' => $price,
            'tlds.*.prices.*.transfer' => $price,
            'tlds.*.years' => ['nullable', 'array'],
            'tlds.*.years.*' => ['integer', Rule::in(DomainTld::YEAR_CHOICES)],
        ], ['numeric' => 'The :attribute must be a number without commas, like 1299.', 'gt' => 'The :attribute must be more than 0. To stop selling it, untick Active.'], $names);
        $data['tlds'] = (array) $request->input('tlds'); // validated above (nested rules alone would drop the rest)
        $main = Currency::where('is_default', true)->value('code');
        $missing = [];
        foreach (array_keys($data['tlds']) as $id) {
            if (($tld = $tlds->get((int) $id)) && $request->boolean("tlds.{$id}.years_shown") && empty($data['tlds'][$id]['years'])) {
                $missing["tlds.{$id}.years"] = 'Tick at least one term for .'.$tld->tld.'.';
            }
            if ($tld && $main && $request->boolean("tlds.{$id}.is_active") && blank(array_key_exists($main, $data['tlds'][$id]['prices'] ?? [])
                ? ($data['tlds'][$id]['prices'][$main]['register'] ?? null)
                : $tld->prices->firstWhere('currency_code', $main)?->register)) {
                $missing["tlds.{$id}.prices.{$main}.register"] = "Enter the {$main} register price of .{$tld->tld}. To stop selling it, untick Active.";
            }
        }
        if ($missing) {
            throw ValidationException::withMessages($missing);
        }

        DB::transaction(function () use ($data, $tlds, $codes, $request) {
            foreach ($data['tlds'] as $id => $input) {
                $tld = $tlds->get((int) $id);
                if (! $tld) {
                    continue;
                }
                // Buying mode (auto_purchase) and registrar live on Registrars > How each extension is bought.
                // Years sold (owner 2026-12-21): the shortest ticked term is the minimum; renewals may still go up to max_years.
                $years = empty($input['years']) ? null : DomainTld::yearsFrom($input['years']);
                $tld->update([
                    'is_active' => $request->boolean("tlds.{$id}.is_active"),
                    'is_featured' => $request->boolean("tlds.{$id}.is_featured"),
                ] + ($years ? [
                    'sale_years' => $years,
                    'min_years' => $years[0],
                    'max_years' => max((int) $tld->max_years, end($years)),
                ] : []));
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

        return redirect()->route('admin.pricing.domains')->with('status', 'Domain prices saved.');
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

        return redirect()->route('admin.pricing.domains')->with('status', ".{$name} added as inactive. Enter its prices, tick Active and save.");
    }

    public function currencies(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rates' => ['required', 'array'],
            'rates.*' => ['required', 'numeric', 'min:0.01', 'max:100000'],
        ]);
        // Staff type what one unit costs in the default currency (1 USD = ₹93.60); stored the other way round.
        foreach (Currency::where('is_default', false)->get() as $currency) {
            if (isset($data['rates'][$currency->code])) {
                $currency->update(['exchange_rate' => round(1 / (float) $data['rates'][$currency->code], 8)]);
            }
        }
        Audit::log('pricing.exchange_rates_updated', null, $data['rates']);

        return redirect()->to(route('admin.pricing.domains').'#currencies')->with('status', 'Exchange rates saved.');
    }

    private function planRules(string $prefix): array
    {
        return [
            $prefix.'name' => ['required', 'string', 'max:60'],
            $prefix.'tagline' => ['nullable', 'string', 'max:160'],
            $prefix.'free_domain' => ['nullable', 'string', 'max:24', 'regex:/^\.?[a-z0-9.]+$/'],
            $prefix.'setup' => ['nullable', Rule::in(['manual', 'auto'])],
            $prefix.'server_module' => ['nullable', Rule::in(array_keys($this->allModules()))],
            $prefix.'server_package' => ['nullable', 'string', 'max:64'],
            $prefix.'server_id' => ['nullable', 'integer', Rule::exists('servers', 'id')],
            $prefix.'resources' => ['nullable', 'string', 'max:4000'],
            $prefix.'prices' => ['array'],
            $prefix.'prices.*' => ['array'],
            $prefix.'prices.*.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            $prefix.'prices.*.*.renewal' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ];
    }

    /** Paid orders that waited while the plan was Manual: built as soon as this page is sent, the cron takes the rest. */
    private function buildWaiting(array $slugs): int
    {
        $setups = app(PaidSetups::class);
        $waiting = array_filter(array_combine($slugs, array_map($setups->retryPlan(...), $slugs)));
        $slugs = array_keys($waiting);
        if ($slugs) {
            app()->terminating(function () use ($setups, &$slugs) {
                ignore_user_abort(true);
                @set_time_limit(300);
                foreach ($slugs as $slug) {
                    rescue(fn () => $setups->run($slug, 5));
                }
                $slugs = [];
            });
        }

        return array_sum($waiting);
    }

    private function savePlan(HostingPlan $plan, array $input, bool $active, bool $featured): void
    {
        // setup = manual clears the automation; auto needs a module and a package (old forms send no setup: use the module).
        $setup = $input['setup'] ?? (filled($input['server_module'] ?? null) ? 'auto' : 'manual');
        $module = $setup === 'auto' ? ($input['server_module'] ?? null) : null;
        $package = $module ? trim((string) ($input['server_package'] ?? '')) : '';
        if ($setup === 'auto' && ! $module) {
            throw ValidationException::withMessages(['server_module' => 'Choose how this plan is set up automatically, or pick Manual.']);
        }
        if ($setup === 'auto' && $package === '' && isset($input['setup'])) {
            throw ValidationException::withMessages(['server_package' => 'Choose the package new accounts are created with.']);
        }
        $codes = Currency::pluck('code')->all();
        // Every term is worked out from the monthly price, so it cannot be emptied (untick On sale to stop selling).
        $main = Currency::where('is_default', true)->value('code');
        if (CatalogCompiler::fixedTerms($plan->group) && isset($input['prices'][$main]) && blank($input['prices'][$main]['monthly']['price'] ?? null)) {
            throw ValidationException::withMessages(['prices' => "Enter the monthly {$main} price of {$plan->name}. To stop selling it, untick On sale."]);
        }
        // Longer terms of a plan with fixed terms are never stored: they always follow the monthly price.
        $cycles = CatalogCompiler::fixedTerms($plan->group) ? ['monthly'] : array_column(BillingCycle::cases(), 'value');
        $perYear = (config("ambition_pricing.groups.{$plan->group}.per") ?? 'month') === 'year';

        if ($active && $main && is_numeric($monthly = $input['prices'][$main]['monthly']['price'] ?? null) && (float) $monthly <= 0) {
            throw ValidationException::withMessages(['prices' => "The monthly {$main} price of {$plan->name} must be more than 0. To stop selling it, untick On sale."]);
        }

        DB::transaction(function () use ($plan, $input, $active, $featured, $module, $package, $codes, $cycles, $perYear) {
            $plan->update([
                'name' => $input['name'],
                'tagline' => $input['tagline'] ?? null,
                'free_domain' => ($input['free_domain'] ?? null) ? '.'.ltrim($input['free_domain'], '.') : null,
                'is_active' => $active,
                'is_featured' => $featured,
                'server_module' => $module,
                'server_package' => $package !== '' ? $package : null,
                'server_id' => $module ? $this->serverFor($input, $module) : null,
                'resources' => array_key_exists('resources', $input) ? ($this->parseResources($input['resources'] ?? '') ?: $plan->resources) : $plan->resources,
            ]);

            $plan->loadMissing('prices');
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
        });
    }

    /** The pinned server, kept only when it runs the plan's panel (another module clears it). */
    private function serverFor(array $input, string $module): ?int
    {
        $id = (int) ($input['server_id'] ?? 0);

        return $id && Server::whereKey($id)->where('module', $module)->exists() ? $id : null;
    }

    private function kind(string $group): string
    {
        return self::KIND[$group] ?? 'hosting';
    }

    /** @return array<string, array{label: string}> */
    private function allModules(): array
    {
        return Server::MODULES + [Provisioner::VPS_MODULE => ['label' => 'VPS node (own KVM / Proxmox / Virtualizor / SolusVM)']] + EmailProvisioner::modules();
    }

    /** The automatic set-ups that fit a group (plus the plan's current one, so nothing is lost on save). */
    private function modulesFor(string $kind, ?string $current): array
    {
        $all = $this->allModules();
        $fit = match ($kind) {
            'vps' => array_intersect_key($all, [Provisioner::VPS_MODULE => 1]),
            'email' => EmailProvisioner::modules(),
            'addon', 'manual' => [],
            default => array_map(fn ($m) => ['label' => $m['label']], Server::MODULES),
        };
        if ($current && isset($all[$current]) && ! isset($fit[$current])) {
            $fit[$current] = $all[$current];
        }

        return $fit;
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
