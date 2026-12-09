<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunWhmcsImport;
use App\Models\ImportRun;
use App\Services\Whmcs\WhmcsImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** /admin/migrate-whmcs: source check, dry run / import (queued), and the log of every run. */
class MigrateController extends Controller
{
    public function index(WhmcsImporter $importer): View
    {
        return view('admin.migrate', [
            'check' => $importer->check(),
            'steps' => WhmcsImporter::STEPS,
            'runs' => ImportRun::with('user')->latest('id')->paginate(20),
            'connection' => config('database.connections.'.config('whmcs.connection')),
            'mapped' => count(config('whmcs.products', [])) + \App\Models\HostingPlan::whereNotNull('legacy_whmcs_pid')->count(),
            'products' => $this->products($importer),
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

    public function show(ImportRun $run): View
    {
        return view('admin.migrate-run', ['run' => $run->load('user')]);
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
