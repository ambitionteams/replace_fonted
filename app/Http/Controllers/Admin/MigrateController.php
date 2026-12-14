<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunWhmcsImport;
use App\Models\ImportRun;
use App\Services\Whmcs\WhmcsImporter;
use App\Services\Whmcs\WhmcsSource;
use App\Support\Audit;
use App\Support\WhmcsSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** /admin/migrate-whmcs: source check, dry run / import (queued), and the log of every run. */
class MigrateController extends Controller
{
    public function index(WhmcsImporter $importer, WhmcsSource $source): View
    {
        return view('admin.migrate', [
            'check' => $importer->check(),
            'steps' => WhmcsImporter::STEPS,
            'runs' => ImportRun::with('user')->latest('id')->paginate(20),
            'connection' => config('database.connections.'.config('whmcs.connection')),
            'mapped' => count(config('whmcs.products', [])) + \App\Models\HostingPlan::whereNotNull('legacy_whmcs_pid')->count(),
            'products' => $this->products($importer),
            'source' => $source->form(),
            'plans' => \App\Models\HostingPlan::orderBy('group')->orderBy('sort_order')->get(['slug', 'name', 'group'])
                ->mapWithKeys(fn ($p) => [$p->slug => ucfirst(str_replace('-', ' ', $p->group)).': '.$p->name.' ('.$p->slug.')'])->all(),
            'sync' => ['closed' => WhmcsSync::closed(), 'on' => WhmcsSync::enabled(), 'minutes' => WhmcsSync::minutes(), 'last' => WhmcsSync::lastRun(), 'requested' => WhmcsSync::requested()],
        ]);
    }

    /** WHMCS products and the plan each maps to; empty when the source cannot be read. */
    private function products(WhmcsImporter $importer): array
    {
        try {
            return $importer->products();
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
        Audit::log('whmcs.source_removed');

        return redirect(route('admin.migrate').'#source')->with('status', 'The WHMCS database details were removed from this app.');
    }

    /** Product mapping saved here instead of WHMCS_PRODUCT_MAP in .env. */
    public function mapProducts(Request $request, WhmcsSource $source): RedirectResponse
    {
        $data = $request->validate([
            'map' => ['nullable', 'array'],
            'map.*' => ['nullable', 'string', Rule::exists('hosting_plans', 'slug')],
        ]);
        $map = collect($data['map'] ?? [])->filter(fn ($slug, $pid) => is_numeric($pid))->all();
        $source->saveMap($map);
        Audit::log('whmcs.products_mapped', null, ['mapped' => count(array_filter($map))]);

        return redirect(route('admin.migrate').'#h-products')->with('status', 'Product mapping saved. Run the services step again to bring in their services.');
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
        WhmcsSync::close($closed);
        Audit::log('whmcs.switch_over', null, ['closed' => $closed]);

        return redirect(route('admin.migrate').'#live-sync')->with('status', $closed
            ? 'Done: this app now bills, reminds and suspends imported clients too, and emails them. Live sync is off.'
            : 'Undone: imported clients are left to WHMCS again and get no email from this app.');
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
            return back()->with('error', 'An import is already running. Wait for it to finish.');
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

        if (ImportRun::where('status', 'running')->where('started_at', '>', now()->subHour())->exists()) {
            return back()->with('error', 'An import is already running. Wait for it to finish.');
        }

        RunWhmcsImport::dispatch($data['steps'], (int) ($data['chunk'] ?? config('whmcs.chunk')), $data['mode'] === 'dry', $request->user()->id);

        return back()->with('status', $data['mode'] === 'dry'
            ? 'Dry run started. Nothing is saved; refresh to see the result below.'
            : 'Import started on the queue worker. Refresh to follow it below.');
    }
}
