@extends('layouts.admin', ['title' => 'WHMCS import'])

@php
    $labels = ['currencies' => 'Currencies', 'clients' => 'Clients (with their WHMCS passwords)', 'servers' => 'Servers', 'services' => 'Hosting services',
        'domains' => 'Domains', 'invoices' => 'Invoices and items', 'orders' => 'Orders', 'payments' => 'Payments', 'tickets' => 'Tickets and replies'];
@endphp

@section('admin')
<x-ui.page-header icon="database" tone="cyan" title="WHMCS import" description="Copies clients, services, domains, invoices, payments and tickets from the WHMCS database into this app. It only reads WHMCS. Every row is matched on its WHMCS id, so running it again updates records instead of duplicating them. Start with a dry run." />

<div class="grid grid-cols-[minmax(0,1fr)] gap-6 xl:grid-cols-2">
    <x-ui.card as="section" id="source" class="min-w-0 scroll-mt-24" aria-labelledby="h-source" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-source">Source database</x-ui.card.title>
            <x-ui.card.description>Connection <span class="font-semibold text-ink">{{ config('whmcs.connection') }}</span>
                ({{ $connection['driver'] ?? 'not set' }}{{ isset($connection['host']) ? ', '.$connection['host'] : '' }}{{ isset($connection['database']) ? ' / '.basename((string) $connection['database']) : '' }}).
                Enter the WHMCS database below. Use a MySQL user with only the SELECT permission, so this app can read WHMCS but never change it.</x-ui.card.description>
            <x-ui.card.action>@if ($check['ok'])<x-ui.badge variant="success" dot>Connected</x-ui.badge>@else<x-ui.badge variant="danger" dot>Not connected</x-ui.badge>@endif</x-ui.card.action>
        </x-ui.card.header>
        <div class="p-6">
            @if ($check['ok'])
                <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    @foreach ($check['counts'] as $table => $count)
                        <div class="min-w-0 rounded-lg bg-ice/70 px-3 py-2"><dt class="break-all font-mono text-xs">{{ $table }}</dt><dd class="price font-semibold text-ink">{{ $count === null ? 'missing' : number_format($count) }}</dd></div>
                    @endforeach
                </dl>
                <p class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                    <span>WHMCS counts and products read {{ \Illuminate\Support\Carbon::parse($check['read_at'] ?? now())->diffForHumans() }} (kept 10 minutes so this page opens fast).</span>
                    <a href="{{ route('admin.migrate', ['fresh' => 1]) }}" class="inline-flex items-center gap-1.5 font-semibold text-cobalt hover:underline"><x-lucide name="refresh-cw" class="size-4" />Refresh WHMCS counts</a>
                </p>
            @else
                <x-ui.alert variant="destructive" title="Not connected"><span class="break-words">{{ $check['error'] }}</span></x-ui.alert>
            @endif
            <p class="mt-5 text-sm">Product mapping: {{ $mapped }} WHMCS {{ \Illuminate\Support\Str::plural('product', $mapped) }} mapped to plans
                (map them under Product mapping below). Services of unmapped products are skipped and listed in the log.</p>

            <form method="POST" action="{{ route('admin.migrate.source') }}" class="mt-6 grid gap-4 border-t border-line-sky pt-6" autocomplete="off">
                @csrf
                <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_8rem]">
                    <x-ui.field name="whmcs_db_host" label="Host" :value="$source['values']['whmcs_db_host']" required hint="Same server as WHMCS: localhost." />
                    <x-ui.field name="whmcs_db_port" label="Port" type="number" :value="$source['values']['whmcs_db_port']" required min="1" max="65535" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field name="whmcs_db_database" label="Database name" :value="$source['values']['whmcs_db_database']" required hint="Full name from cPanel, e.g. account_whmcs." />
                    <x-ui.field name="whmcs_db_username" label="Read-only username" :value="$source['values']['whmcs_db_username']" required autocomplete="off" />
                </div>
                <x-ui.field name="whmcs_db_password" label="Password" type="password" autocomplete="new-password" :required="! $source['password_saved']"
                    :hint="$source['password_saved'] ? 'Saved. Leave blank to keep it.' : 'Stored encrypted. It is never shown again.'" />
                <x-ui.field name="whmcs_cc_hash" label="Encryption hash (optional)" type="password" autocomplete="off"
                    :hint="$source['hash_saved'] ? 'Saved. Leave blank to keep it.' : '$cc_encryption_hash from the WHMCS configuration.php. Needed only to bring over the hosting account passwords. Stored encrypted.'" />
                <div class="flex flex-wrap gap-3">
                    <x-ui.button variant="primary" icon="save">Save and test</x-ui.button>
                    @if ($source['saved'])
                        <x-ui.button type="button" variant="outline" icon="trash-2" data-dialog-open="forget-source">Remove</x-ui.button>
                    @endif
                </div>
            </form>
            @if ($source['saved'])
                <x-ui.dialog id="forget-source" title="Remove the WHMCS database details?" description="Imports and Live sync stop until you enter them again. Imported records stay." size="sm">
                    <form method="POST" action="{{ route('admin.migrate.source.forget') }}" id="forget-source-form">@csrf @method('DELETE')</form>
                    <x-slot:footer>
                        <x-ui.button type="button" variant="outline" data-dialog-close>Cancel</x-ui.button>
                        <x-ui.button variant="destructive" icon="trash-2" form="forget-source-form">Remove</x-ui.button>
                    </x-slot:footer>
                </x-ui.dialog>
            @endif
        </div>
    </x-ui.card>

    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-run" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-run">Run</x-ui.card.title>
            <x-ui.card.description>Runs on the queue worker. For 10,000+ clients the command line is faster: <code class="break-all font-mono">php artisan whmcs:import --dry-run</code></x-ui.card.description>
        </x-ui.card.header>
        <form method="POST" action="{{ route('admin.migrate.store') }}" class="grid gap-5 p-6">
            @csrf
            <fieldset>
                <legend class="mb-3 text-sm font-semibold text-ink">Steps</legend>
                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                    @foreach ($steps as $step)
                        <x-ui.checkbox name="steps[]" :value="$step" :id="'step-'.$step" :label="$labels[$step] ?? $step" :checked="in_array($step, old('steps', $steps), true)" />
                    @endforeach
                </div>
                @error('steps')<p class="mt-2 text-sm font-medium text-danger">{{ $message }}</p>@enderror
            </fieldset>
            <x-form.field name="chunk" label="Rows per batch" type="number" min="50" max="5000" :value="old('chunk', config('whmcs.chunk'))" class="max-w-40" />
            <div class="flex flex-wrap gap-3 border-t border-line-sky pt-5">
                <x-ui.button variant="outline" name="mode" value="dry" icon="flask-conical" :disabled="! $check['ok']">Dry run</x-ui.button>
                <x-ui.button type="button" variant="primary" icon="database" data-dialog-open="import-live" :disabled="! $check['ok']">Import</x-ui.button>
            </div>
            <x-ui.dialog id="import-live" title="Import into the live database?" description="Run a dry run first. Records are matched on their WHMCS ids, so a second run updates instead of duplicating." size="sm">
                <x-slot:footer>
                    <x-ui.button type="button" variant="outline" data-dialog-close>Cancel</x-ui.button>
                    <x-ui.button variant="primary" name="mode" value="import" icon="database">Import now</x-ui.button>
                </x-slot:footer>
            </x-ui.dialog>
        </form>
    </x-ui.card>
</div>

<x-ui.card as="section" id="live-sync" class="mt-6 min-w-0 scroll-mt-24" aria-labelledby="h-sync" :padding="false">
    <x-ui.card.header border>
        <x-ui.card.title id="h-sync">Live sync</x-ui.card.title>
        <x-ui.card.description>While WHMCS is still running, changes made there (new clients, orders, renewals, paid invoices, suspensions, domains, ticket replies) come here by themselves.
            It only reads WHMCS and runs in the background at low priority, so the website stays fast.</x-ui.card.description>
        <x-ui.card.action>@if ($sync['on'])<x-ui.badge variant="success" dot>On</x-ui.badge>@else<x-ui.badge variant="muted" dot>Off</x-ui.badge>@endif</x-ui.card.action>
    </x-ui.card.header>
    <div class="grid gap-6 p-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <form method="POST" action="{{ route('admin.migrate.sync') }}" class="grid content-start gap-4">
            @csrf
            <x-ui.switch name="enabled" value="1" id="sync-on" :checked="$sync['on']" label="Sync from WHMCS automatically"
                description="Reads only active and suspended services, live domains, and paid, unpaid or refunded invoices. It stops by itself when you press WHMCS is closed below." />
            <div class="grid gap-1.5">
                <label for="sync-minutes" class="text-sm font-semibold text-ink">How often</label>
                <x-ui.select id="sync-minutes" name="minutes" :options="\App\Support\WhmcsSync::INTERVALS" :selected="(string) $sync['minutes']" class="max-w-60" />
            </div>
            <div class="flex flex-wrap gap-3">
                <x-ui.button variant="primary" icon="save">Save</x-ui.button>
            </div>
        </form>
        <div class="grid content-start gap-4">
            <dl class="grid gap-2 text-sm">
                <div class="flex flex-wrap gap-x-2"><dt class="font-semibold text-ink">Last sync:</dt>
                    <dd>@if ($sync['last'])
                        {{ $sync['last']->started_at->diffForHumans() }}, <x-status :status="$sync['last']->status" />
                        @php $t = $sync['last']->totals(); @endphp
                        <span class="block">{{ number_format($t['created']) }} new, {{ number_format($t['updated']) }} checked, <span @class(['font-semibold text-danger' => $t['errors'] > 0])>{{ number_format($t['errors']) }} errors</span>
                            · <a href="{{ route('admin.migrate.show', $sync['last']) }}" class="font-semibold text-cobalt hover:underline">Details</a></span>
                    @else Never @endif</dd></div>
                @if ($sync['requested'])<div><x-ui.badge variant="info" dot>Sync requested: starts within a minute</x-ui.badge></div>@endif
            </dl>
            <form method="POST" action="{{ route('admin.migrate.sync-now') }}">
                @csrf
                <x-ui.button variant="outline" icon="refresh-cw" :disabled="! $check['ok'] || $sync['requested']">Sync now</x-ui.button>
            </form>
            <p class="text-sm">Something deleted in WHMCS is not deleted here. A service cancelled or terminated in WHMCS is updated here.</p>
        </div>
    </div>
    <div class="grid gap-4 border-t border-line-sky p-6 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center">
        @if ($sync['closed'])
            <x-ui.alert variant="success" title="WHMCS is closed">This app bills, reminds, suspends and emails every client, imported ones too. Live sync is off.</x-ui.alert>
            <form method="POST" action="{{ route('admin.migrate.switch-over') }}">@csrf<input type="hidden" name="closed" value="0">
                <x-ui.button variant="outline" icon="undo-2">Undo</x-ui.button></form>
        @else
            <x-ui.alert variant="info" title="Imported clients get nothing from this app yet">Until you press "WHMCS is closed", clients imported from WHMCS get no email from here
                (no invoices, reminders, overdue notices or mass mail) and are never billed or suspended here: WHMCS still does that. New clients who sign up here are handled here as usual.</x-ui.alert>
            <x-ui.button type="button" variant="primary" icon="power" data-dialog-open="whmcs-closed">WHMCS is closed</x-ui.button>
            <x-ui.dialog id="whmcs-closed" title="Close WHMCS and take over here?" description="Press this only on the day WHMCS stops. Run one last sync first. From then on this app raises renewal invoices, sends reminders and suspends overdue services for every imported client, and Live sync is switched off." size="sm">
                <form method="POST" action="{{ route('admin.migrate.switch-over') }}" id="whmcs-closed-form">@csrf<input type="hidden" name="closed" value="1"></form>
                <x-slot:footer>
                    <x-ui.button type="button" variant="outline" data-dialog-close>Cancel</x-ui.button>
                    <x-ui.button variant="primary" icon="power" form="whmcs-closed-form">Yes, WHMCS is closed</x-ui.button>
                </x-slot:footer>
            </x-ui.dialog>
        @endif
    </div>
</x-ui.card>

@if ($products)
    <section class="mt-8" aria-labelledby="h-products">
        <h2 id="h-products" class="font-display text-xl font-semibold text-ink">Product mapping</h2>
        <p class="mt-1 max-w-3xl text-sm">Only active and suspended services are imported, so only products with some in that column need a plan here. Pick today's plan for each product, or <span class="font-semibold text-ink">Keep WHMCS name</span> when the old name (an old VPS or business mail plan) does not match any plan: a plan with that name is made only for these services and is never sold on the site. Press Save mapping; the next sync brings their services in.</p>
        @php $unmappedLive = collect($products)->filter(fn ($p) => ! $p['plan'] && $p['live'] > 0)->count(); @endphp
        <div class="mt-3 mb-4 flex flex-wrap items-center gap-3">
            @if ($unmappedLive)
                <x-ui.button variant="outline" icon="wand-sparkles" form="product-map" name="auto" value="1">Keep WHMCS names for all {{ $unmappedLive }} unmapped</x-ui.button>
                <p class="text-sm">VPS / server products become VPS, Gmail / Google products Business Gmail (Google Workspace), other mail Business Email (Titan), the rest Web hosting. Change any of them below afterwards.</p>
            @else
                <x-ui.badge variant="success" dot>Every product with live services has a plan</x-ui.badge>
            @endif
        </div>
        <form method="POST" action="{{ route('admin.migrate.products') }}" id="product-map">@csrf</form>
        <x-ui.table label="WHMCS products">
            <x-slot:head><th scope="col">WHMCS pid</th><th scope="col">Product</th><th scope="col" class="num">Services</th><th scope="col" class="num">Active / suspended</th><th scope="col">Plan here</th></x-slot:head>
            @foreach ($products as $p)
                <tr>
                    <td class="price font-semibold text-ink">{{ $p['pid'] }}</td>
                    <td>{{ $p['name'] }}@if ($p['group'])<span class="block text-xs">{{ $p['group'] }}</span>@endif</td>
                    <td class="num">{{ number_format($p['services']) }}</td>
                    <td class="num">{{ number_format($p['live']) }}</td>
                    <td><div class="flex flex-wrap items-center gap-2">
                        <x-ui.select :id="'map-'.$p['pid']" :name="'map['.$p['pid'].']'" form="product-map" :aria-label="'Plan for '.$p['name']"
                            :options="['' => 'Not mapped'] + collect(\App\Http\Controllers\Admin\MigrateController::KEEP_GROUPS)->mapWithKeys(fn ($label, $g) => ['keep:'.$g => 'Keep WHMCS name as '.$label])->all() + $plans" :selected="(string) $p['plan']" class="min-w-48 max-w-72" />
                        @if (! $p['plan'] && $p['live'] > 0)<x-ui.badge variant="warning" dot>Not mapped</x-ui.badge>@endif
                    </div></td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4"><x-ui.button variant="primary" icon="save" form="product-map">Save mapping</x-ui.button></div>
    </section>
@endif

<section class="mt-8" aria-labelledby="h-runs">
    <h2 id="h-runs" class="mb-4 font-display text-xl font-semibold text-ink">Runs</h2>
    <x-ui.table label="Import runs" :empty="$runs->isEmpty()" empty-title="No runs yet" empty-text="Start with a dry run above." empty-icon="database">
        <x-slot:head><th scope="col">Run</th><th scope="col">Started</th><th scope="col">By</th><th scope="col">Status</th><th scope="col" class="num">Created / updated / skipped / errors</th><th scope="col"><span class="sr-only">Log</span></th></x-slot:head>
        @foreach ($runs as $run)
            @php $totals = array_values($run->totals()); @endphp
            <tr>
                <td class="font-semibold text-ink">#{{ $run->id }}</td>
                <td class="whitespace-nowrap">{{ $run->started_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }}</td>
                <td>{{ $run->user?->name ?? (($run->options['sync'] ?? false) ? 'Live sync' : 'Command line') }}</td>
                <td><x-status :status="$run->status" /></td>
                <td class="num whitespace-nowrap">{{ number_format($totals[0]) }} / {{ number_format($totals[1]) }} / {{ number_format($totals[2]) }} / <span @class(['font-semibold text-danger' => $totals[3] > 0])>{{ number_format($totals[3]) }}</span></td>
                <td class="text-right"><x-ui.button variant="ghost" size="sm" icon-right="arrow-right" :href="route('admin.migrate.show', $run)">Details<span class="sr-only"> of run {{ $run->id }}</span></x-ui.button></td>
            </tr>
        @endforeach
    </x-ui.table>
    <div class="mt-4">{{ $runs->links('admin.partials.pager') }}</div>
</section>
@endsection
