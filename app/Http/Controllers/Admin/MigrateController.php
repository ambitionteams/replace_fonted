<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunWhmcsImport;
use App\Models\HostingPlan;
use App\Models\ImportRun;
use App\Services\Whmcs\WhmcsImporter;
use App\Services\Whmcs\WhmcsSource;
use App\Support\Audit;
use App\Support\WhmcsSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** /admin/migrate-whmcs: source check, dry run / import (queued), and the log of every run. */
class MigrateController extends Controller
{
    public function index(Request $request, WhmcsImporter $importer, WhmcsSource $source): View
    {
        // WHMCS counts and products are kept 10 minutes (big WHMCS tables made every open slow); ?fresh=1 re-reads them.
        $fresh = $request->boolean('fresh');

        return view('admin.migrate', [
            'check' => $importer->cachedCheck($fresh),
            'steps' => WhmcsImporter::STEPS,
            'runs' => ImportRun::with('user')->latest('id')->paginate(20),
            'connection' => config('database.connections.'.config('whmcs.connection')),
            'mapped' => count(config('whmcs.products', [])) + \App\Models\HostingPlan::whereNotNull('legacy_whmcs_pid')->count(),
            'products' => $this->products($importer, $fresh),
            'source' => $source->form(),
            'plans' => \App\Models\HostingPlan::orderBy('group')->orderBy('sort_order')->get(['slug', 'name', 'group'])
                ->mapWithKeys(fn ($p) => [$p->slug => self::groupLabel($p->group).': '.$p->name.' ('.$p->slug.')'])->all(),
            'sync' => ['closed' => WhmcsSync::closed(), 'on' => WhmcsSync::enabled(), 'minutes' => WhmcsSync::minutes(), 'last' => WhmcsSync::lastRun(), 'requested' => WhmcsSync::requested()],
        ]);
    }

    /** WHMCS products and the plan each maps to; empty when the source cannot be read. */
    private function products(WhmcsImporter $importer, bool $fresh = false): array
    {
        try {
            return $importer->cachedProducts($fresh);
        } catch (\Throwable) {
            return [];
        }
    }

    /** Source database entered here instead of .env (WhmcsSource): password and encryption hash are write-only. */
    public function source(Request $request, WhmcsSource $source, WhmcsImporter $importer): RedirectResponse
    {
        $data = $request->validate([
            'whmcs_db_host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-:]+$/'],
            'whmcs_db_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'whmcs_db_database' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_$\-]+$/'],
            'whmcs_db_username' => ['required', 'string', 'max:64'],
            'whmcs_db_password' => [$source->has(WhmcsSource::PASSWORD) ? 'nullable' : 'required', 'string', 'max:255'],
            'whmcs_cc_hash' => ['nullable', 'string', 'max:255'],
        ], [], ['whmcs_db_host' => 'host', 'whmcs_db_port' => 'port', 'whmcs_db_database' => 'database name', 'whmcs_db_username' => 'username', 'whmcs_db_password' => 'password', 'whmcs_cc_hash' => 'encryption hash']);

        $source->save($data, $data['whmcs_db_password'] ?? null, $data['whmcs_cc_hash'] ?? null);
        WhmcsImporter::forgetPageCache();
        Audit::log('whmcs.source_saved', null, ['host' => $data['whmcs_db_host'], 'database' => $data['whmcs_db_database'], 'username' => $data['whmcs_db_username'],
            'password_changed' => filled($data['whmcs_db_password'] ?? null), 'hash_changed' => filled($data['whmcs_cc_hash'] ?? null)]);

        $check = $importer->check();

        return redirect(route('admin.migrate').'#source')->with($check['ok'] ? 'status' : 'error', $check['ok']
            ? 'Saved and connected: the WHMCS database can be read.'
            : 'Saved, but the WHMCS database cannot be read yet: '.$check['error']);
    }

    public function forgetSource(WhmcsSource $source): RedirectResponse
    {
        $source->forget();
        WhmcsImporter::forgetPageCache();
        Audit::log('whmcs.source_removed');

        return redirect(route('admin.migrate').'#source')->with('status', 'The WHMCS database details were removed from this app.');
    }

    /** Product mapping saved here instead of WHMCS_PRODUCT_MAP in .env. */
    /**
     * Product mapping saved here instead of WHMCS_PRODUCT_MAP in .env. Besides a plan, a product can be kept under its
     * own WHMCS name ("keep:vps|email|shared", owner 2026-12-21: old VPS / mail product names do not match today's
     * plans): a plan that is not sold is made for it, so its services come over named as in WHMCS. "auto" does that for
     * every product with live services that has no plan yet.
     */
    public function mapProducts(Request $request, WhmcsSource $source, WhmcsImporter $importer): RedirectResponse
    {
        $data = $request->validate([
            'map' => ['nullable', 'array'],
            'map.*' => ['nullable', 'string', 'max:190'],
            'auto' => ['nullable', 'boolean'],
        ]);
        $map = collect($data['map'] ?? [])->filter(fn ($slug, $pid) => is_numeric($pid))->map(fn ($v) => (string) $v)->all();
        $products = collect($this->products($importer))->keyBy('pid');
        if ($data['auto'] ?? false) {
            // Keep the choices on the page; every live product still without a plan keeps its WHMCS name.
            $map = $products->mapWithKeys(fn ($p) => [$p['pid'] => $map[$p['pid']] ?? (string) $p['plan']])->all() ?: $map;
            foreach ($products as $p) {
                if ($p['live'] > 0 && ($map[$p['pid']] ?? '') === '') {
                    $map[$p['pid']] = 'keep:'.self::guessGroup($p);
                }
            }
        }

        $before = $importer->productMap();
        $kept = 0;
        $plans = HostingPlan::pluck('slug')->flip();
        foreach ($map as $pid => $value) {
            if ($value === '' || isset($plans[$value])) {
                continue;
            }
            if (! preg_match('/^keep:('.implode('|', array_keys(self::KEEP_GROUPS)).')$/', $value, $m) || ! ($product = $products->get((int) $pid))) {
                throw ValidationException::withMessages(["map.$pid" => 'Choose a plan for WHMCS product '.$pid.'.']);
            }
            $map[$pid] = $this->keptPlan($product, $m[1])->slug;
            $kept++;
        }
        $source->saveMap($map);
        // Services already here follow a changed mapping at once (the sync reads only changed WHMCS rows).
        $moved = 0;
        foreach (array_filter($map) as $pid => $slug) {
            if (($before[$pid] ?? null) !== $slug) {
                try {
                    $moved += $importer->remapServices((int) $pid, $slug);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
        Audit::log('whmcs.products_mapped', null, ['mapped' => count(array_filter($map)), 'kept_own_name' => $kept, 'services_moved' => $moved]);

        return redirect(route('admin.migrate').'#h-products')->with('status', 'Product mapping saved.'
            .($kept ? " {$kept} ".str('product')->plural($kept).' kept under the WHMCS name (not sold on the site).' : '')
            .($moved ? " {$moved} imported ".str('service')->plural($moved).' moved to the new plan.' : '')
            .' The next sync brings in their live services.');
    }

    /** "Keep WHMCS name" choices: group => label. Titan (email) and Google Workspace are two different products. */
    public const KEEP_GROUPS = ['vps' => 'VPS / server', 'email' => 'Business Email (Titan)', 'workspace' => 'Business Gmail (Google Workspace)', 'shared' => 'Web hosting'];

    /** Mapping list label of a plan group: the site's group name, plus which mail service it is. */
    public static function groupLabel(string $group): string
    {
        $name = (string) (config("ambition_pricing.groups.{$group}.name") ?: ucfirst(str_replace('-', ' ', $group)));

        return $name.match ($group) { 'email' => ' (Titan)', 'workspace' => ' (Google Workspace)', default => '' };
    }

    /** VPS for WHMCS "server" products or VPS-like names, email for mail-like names, else web hosting. */
    public static function guessGroup(array $product): string
    {
        $text = strtolower($product['name'].' '.($product['group'] ?? ''));

        return match (true) {
            ($product['type'] ?? '') === 'server' || (bool) preg_match('/\b(vps|kvm|server|dedicated|cloud vm)\b/', $text) => 'vps',
            (bool) preg_match('/gmail|google|workspace|g ?suite/', $text) => 'workspace',
            (bool) preg_match('/mail|titan|zimbra/', $text) => 'email',
            default => 'shared',
        };
    }

    /** The plan that keeps a WHMCS product's own name (not sold: inactive, no prices); reused when it already exists. */
    private function keptPlan(array $product, string $group): HostingPlan
    {
        $existing = HostingPlan::where('slug', 'like', 'whmcs-%')->where('legacy_whmcs_pid', $product['pid'])->first();
        if ($existing) {
            $existing->update(['group' => $group, 'name' => Str::limit($product['name'], 120, '')]);

            return $existing;
        }
        $base = 'whmcs-'.(Str::slug(Str::limit($product['name'], 60, '')) ?: 'product');
        $slug = HostingPlan::where('slug', $base)->exists() ? $base.'-'.$product['pid'] : $base;

        return HostingPlan::create([
            'group' => $group, 'slug' => $slug, 'name' => Str::limit($product['name'], 120, ''),
            'tagline' => 'Kept from WHMCS for imported services (not sold)', 'is_active' => false, 'sort_order' => 900,
            'legacy_whmcs_pid' => $product['pid'], 'default_cycle' => 'monthly',
        ]);
    }

    public function show(ImportRun $run): View
    {
        return view('admin.migrate-run', ['run' => $run->load('user')]);
    }

    /** Live sync on/off + interval (WhmcsSync). */
    public function sync(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'minutes' => ['required', 'integer', Rule::in(array_keys(WhmcsSync::INTERVALS))],
        ]);
        $on = (bool) ($data['enabled'] ?? false);
        if ($on && WhmcsSync::closed()) {
            return back()->with('error', 'WHMCS is marked closed, so there is nothing to sync. Undo "WHMCS is closed" first.');
        }
        WhmcsSync::set($on, (int) $data['minutes']);
        Audit::log('whmcs.sync_settings', null, ['enabled' => $on, 'minutes' => (int) $data['minutes']]);

        return redirect(route('admin.migrate').'#live-sync')->with('status', $on
            ? 'Live sync is on: changes made in WHMCS come here '.strtolower(WhmcsSync::INTERVALS[(int) $data['minutes']]).'.'
            : 'Live sync is off. Imported clients still get nothing from this app until you press "WHMCS is closed".');
    }

    /** Switch-over: "WHMCS is closed" hands billing and client emails for imported clients to this app (undo allowed). */
    public function switchOver(Request $request): RedirectResponse
    {
        $closed = $request->boolean('closed');
        if ($closed && WhmcsSync::busy()) { // a sync still writing would undo what closing settles
            return back()->with('error', WhmcsSync::busyMessage());
        }
        WhmcsSync::close($closed);
        Audit::log('whmcs.switch_over', null, ['closed' => $closed]);

        return redirect(route('admin.migrate').'#live-sync')->with('status', $closed
            ? 'Done: this app now bills, reminds and suspends imported clients too, and emails them. Live sync is off.'
            : 'Undone: imported clients are left to WHMCS again and get no email from this app. Do not run a sync now if a client already paid here: it would set those services back to what WHMCS says.');
    }

    /** Queues one sync for the scheduler (its own process, not the queue worker that sends mail and sets up orders). */
    public function syncNow(WhmcsImporter $importer): RedirectResponse
    {
        if (! $importer->check()['ok']) {
            return back()->with('error', 'The WHMCS database cannot be read. Check the database details under Source database.');
        }
        if (WhmcsSync::closed()) {
            return back()->with('error', 'WHMCS is marked closed: a sync would overwrite what changed here since.');
        }
        if (WhmcsSync::busy()) {
            return back()->with('error', WhmcsSync::busyMessage());
        }
        WhmcsSync::request();
        Audit::log('whmcs.sync_requested');

        return redirect(route('admin.migrate').'#live-sync')->with('status', 'Sync starts within a minute. Refresh to see it under Runs.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'steps' => ['required', 'array', 'min:1'],
            'steps.*' => [Rule::in(WhmcsImporter::STEPS)],
            'chunk' => ['nullable', 'integer', 'min:50', 'max:5000'],
            'mode' => ['required', Rule::in(['dry', 'import'])],
        ]);

        if (WhmcsSync::busy()) {
            return back()->with('error', WhmcsSync::busyMessage());
        }

        RunWhmcsImport::dispatch($data['steps'], (int) ($data['chunk'] ?? config('whmcs.chunk')), $data['mode'] === 'dry', $request->user()->id);

        return back()->with('status', $data['mode'] === 'dry'
            ? 'Dry run started. Nothing is saved; refresh to see the result below.'
            : 'Import started on the queue worker. Refresh to follow it below.');
    }
}
