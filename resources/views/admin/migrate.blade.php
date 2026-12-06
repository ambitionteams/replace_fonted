@extends('layouts.admin', ['title' => 'WHMCS import'])

@php
    $labels = ['currencies' => 'Currencies', 'clients' => 'Clients (with their WHMCS passwords)', 'servers' => 'Servers', 'services' => 'Hosting services',
        'domains' => 'Domains', 'invoices' => 'Invoices and items', 'payments' => 'Payments', 'tickets' => 'Tickets and replies'];
@endphp

@section('admin')
<h1 class="text-3xl font-bold">WHMCS import</h1>
<p class="mt-1 max-w-3xl">Copies clients, services, domains, invoices, payments and tickets from the WHMCS database into this app. It only reads WHMCS.
    Every row is matched on its WHMCS id, so running it again updates records instead of duplicating them. Start with a dry run.</p>

<div class="mt-8 grid grid-cols-1 gap-6 xl:grid-cols-2">
    <section class="card p-6" aria-labelledby="h-source">
        <h2 id="h-source" class="text-xl font-bold">Source database</h2>
        <p class="mt-1 text-sm">Connection <span class="font-semibold text-ink">{{ config('whmcs.connection') }}</span>
            ({{ $connection['driver'] ?? 'not set' }}{{ isset($connection['host']) ? ', '.$connection['host'] : '' }}{{ isset($connection['database']) ? ' / '.basename((string) $connection['database']) : '' }}).
            Set <code class="font-mono text-sm">WHMCS_DB_*</code> in <code class="font-mono text-sm">.env</code>; a read-only database user is enough.</p>
        @if ($check['ok'])
            <dl class="mt-4 grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-4">
                @foreach ($check['counts'] as $table => $count)
                    <div><dt class="break-all">{{ $table }}</dt><dd class="price font-semibold text-ink">{{ $count === null ? 'missing' : number_format($count) }}</dd></div>
                @endforeach
            </dl>
        @else
            <p class="pill-bad mt-4 !inline-flex">Not connected</p>
            <p class="mt-2 break-words text-sm">{{ $check['error'] }}</p>
        @endif
        <p class="mt-5 text-sm">Product mapping: {{ $mapped }} WHMCS {{ \Illuminate\Support\Str::plural('product', $mapped) }} mapped to plans
            (<code class="font-mono text-sm">hosting_plans.legacy_whmcs_pid</code> or <code class="font-mono text-sm">WHMCS_PRODUCT_MAP</code>). Services of unmapped products are skipped and listed in the log.</p>
    </section>

    <section class="card p-6" aria-labelledby="h-run">
        <h2 id="h-run" class="text-xl font-bold">Run</h2>
        <form method="POST" action="{{ route('admin.migrate.store') }}" class="mt-4 space-y-4">
            @csrf
            <fieldset>
                <legend class="field-label">Steps</legend>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    @foreach ($steps as $step)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="steps[]" value="{{ $step }}" class="size-4 accent-cobalt" @checked(in_array($step, old('steps', $steps), true))> {{ $labels[$step] ?? $step }}</label>
                    @endforeach
                </div>
                @error('steps')<p class="field-error">{{ $message }}</p>@enderror
            </fieldset>
            <x-form.field name="chunk" label="Rows per batch" type="number" min="50" max="5000" :value="old('chunk', config('whmcs.chunk'))" class="max-w-40" />
            <div class="flex flex-wrap gap-3">
                <button name="mode" value="dry" class="btn-outline" @disabled(! $check['ok'])><x-lucide name="flask-conical" class="size-4" />Dry run</button>
                <button name="mode" value="import" class="btn-primary" data-confirm-click="Import into the live database? Run a dry run first." @disabled(! $check['ok'])><x-lucide name="database" class="size-4" />Import</button>
            </div>
            <p class="text-sm">Runs on the queue worker. For 10,000+ clients the command line is faster: <code class="break-all font-mono text-sm">php artisan whmcs:import --dry-run</code></p>
        </form>
    </section>
</div>

<section class="mt-8" aria-labelledby="h-runs">
    <h2 id="h-runs" class="text-xl font-bold">Runs</h2>
    <div class="card mt-4 overflow-x-auto p-2">
        <table class="data-table w-full min-w-[44rem]">
            <caption class="sr-only">Import runs</caption>
            <thead><tr><th scope="col">Run</th><th scope="col">Started</th><th scope="col">By</th><th scope="col">Status</th><th scope="col">Created / updated / skipped</th><th scope="col"><span class="sr-only">Log</span></th></tr></thead>
            <tbody>
                @forelse ($runs as $run)
                    @php $totals = collect($run->counts ?? [])->reduce(fn ($t, $c) => [$t[0] + ($c['created'] ?? 0), $t[1] + ($c['updated'] ?? 0), $t[2] + ($c['skipped'] ?? 0)], [0, 0, 0]); @endphp
                    <tr>
                        <td class="font-semibold text-ink">#{{ $run->id }}</td>
                        <td>{{ $run->started_at->format('j M Y, H:i') }}</td>
                        <td>{{ $run->user?->name ?? 'Command line' }}</td>
                        <td><x-status :status="$run->status" /></td>
                        <td class="price">{{ number_format($totals[0]) }} / {{ number_format($totals[1]) }} / {{ number_format($totals[2]) }}</td>
                        <td class="text-right"><a href="{{ route('admin.migrate.show', $run) }}" class="font-semibold text-cobalt hover:underline">Details<span class="sr-only"> of run {{ $run->id }}</span></a></td>
                    </tr>
                @empty
                    <tr><td colspan="6">No runs yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $runs->links('admin.partials.pager') }}
</section>
@endsection
