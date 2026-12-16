@extends('layouts.admin', ['title' => 'SaluteHost reports'])

@php
    use App\Services\SaluteHost\SaluteHostReport;
    $r = $report;
    $na = 'Not available: this part of the SaluteHost database could not be read.';
    $adminLink = collect(\App\Support\OtherDashboards::all())->first(fn ($d) => str_contains(strtolower($d['name'].' '.$d['url']), 'salutehost'));
    $statusList = fn (?array $counts) => collect($counts ?? [])->map(fn ($n, $s) => ['label' => ucfirst((string) ($s ?: 'none')), 'n' => $n]);
@endphp

@section('admin')
<x-ui.page-header icon="building-2" tone="cyan" title="SaluteHost reports" description="Figures read from the SaluteHost database: sales, domains, hosting, VPS and WHM servers. Read-only: nothing on SaluteHost is changed from here. Only Administrators see this page.">
    @if ($adminLink)
        <x-slot:actions>
            <x-ui.button variant="outline" icon="external-link" :href="$adminLink['url']" target="_blank" rel="noopener noreferrer">Open {{ $adminLink['name'] }} admin</x-ui.button>
        </x-slot:actions>
    @endif
</x-ui.page-header>

@if ($error)
    <x-ui.alert variant="destructive" title="The SaluteHost database did not answer" class="mb-6">{{ $error }} Check the details under Database login below.</x-ui.alert>
@endif

@if ($r)
    {{-- Period --}}
    <form method="GET" action="{{ route('admin.salutehost') }}" class="mb-6 flex flex-wrap items-end gap-3 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs">
        <div class="grid min-w-[11rem] gap-1.5">
            <x-ui.label for="sh-period">Period</x-ui.label>
            <x-ui.select id="sh-period" name="period" :options="\App\Http\Controllers\Admin\SaluteHostController::PERIODS" :selected="$period" />
        </div>
        <div class="grid gap-1.5">
            <x-ui.label for="sh-from">From</x-ui.label>
            <x-ui.input id="sh-from" name="from" type="date" :value="$from->format('Y-m-d')" />
        </div>
        <div class="grid gap-1.5">
            <x-ui.label for="sh-to">To</x-ui.label>
            <x-ui.input id="sh-to" name="to" type="date" :value="$to->format('Y-m-d')" />
        </div>
        <x-ui.button variant="primary" icon="search">Show</x-ui.button>
        <p class="basis-full text-sm">Showing <span class="font-semibold text-ink">{{ $from->format('j M Y') }} to {{ $to->format('j M Y') }}</span>. Dates are used when the period is "Choose dates".</p>
    </form>

    {{-- Headline numbers --}}
    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat label="Sales (paid orders)" icon="indian-rupee" tone="emerald" :hint="$r['sales'] ? number_format($r['sales']['orders']).' paid orders' : null">
            @if ($r['sales'])<x-money :amount="$r['sales']['total']" currency="INR" />@else — @endif
        </x-ui.stat>
        <x-ui.stat label="New clients" icon="user-plus" tone="cobalt" :value="$r['clients'] ? number_format($r['clients']['new']) : '—'" :hint="$r['clients'] ? number_format($r['clients']['total']).' clients in all' : null" />
        <x-ui.stat label="Unpaid / pending orders" icon="clock" tone="amber" :value="$r['pending_orders'] !== null ? number_format($r['pending_orders']) : '—'" hint="in this period" />
        <x-ui.stat label="Open tickets" icon="life-buoy" tone="rose" :value="$r['tickets'] !== null ? number_format($r['tickets']) : '—'" hint="right now" />
    </div>

    <div class="grid grid-cols-[minmax(0,1fr)] gap-6">
        {{-- What sold --}}
        <x-ui.card as="section" :padding="false" aria-labelledby="h-sold">
            <x-ui.card.header border>
                <x-ui.card.title as="h2" id="h-sold">What sold</x-ui.card.title>
                <x-ui.card.description>From paid orders between {{ $from->format('j M') }} and {{ $to->format('j M Y') }}. Amounts are order prices in INR.</x-ui.card.description>
            </x-ui.card.header>
            @if ($r['sales'])
                <div class="grid grid-cols-[minmax(0,1fr)] gap-6 p-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <x-ui.table label="Sales by product">
                        <x-slot:head><th scope="col">Product</th><th scope="col" class="num">How many</th><th scope="col" class="num">Amount</th></x-slot:head>
                        @foreach (SaluteHostReport::KINDS as $kind => [$label])
                            <tr><td>{{ $label }}</td><td class="num">{{ number_format($r['sales']['kinds'][$kind]['count']) }}</td><td class="num"><x-money :amount="$r['sales']['kinds'][$kind]['amount']" currency="INR" /></td></tr>
                        @endforeach
                    </x-ui.table>
                    <div class="grid content-start gap-4">
                        <div>
                            <h3 class="text-sm font-semibold text-ink">Domain extensions</h3>
                            <ul class="mt-2 flex flex-wrap gap-2">
                                @forelse ($r['sales']['tlds'] as $tld => $n)
                                    <li><x-ui.badge variant="outline">{{ $tld }} · {{ $n }}</x-ui.badge></li>
                                @empty
                                    <li class="text-sm">No domains in this period.</li>
                                @endforelse
                            </ul>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-ink">Paid with</h3>
                            <ul class="mt-2 grid gap-1 text-sm">
                                @forelse ($r['sales']['methods'] as $method => $n)
                                    <li class="flex justify-between gap-3"><span>{{ ucfirst((string) $method) }}</span><span class="price font-semibold text-ink">{{ $n }}</span></li>
                                @empty
                                    <li>No paid orders in this period.</li>
                                @endforelse
                            </ul>
                        </div>
                    </div>
                </div>
            @else
                <p class="p-6 text-sm">{{ $na }}</p>
            @endif
        </x-ui.card>

        {{-- Month by month --}}
        <x-ui.card as="section" :padding="false" aria-labelledby="h-months">
            <x-ui.card.header border>
                <x-ui.card.title as="h2" id="h-months">Month by month</x-ui.card.title>
                <x-ui.card.description>The last 12 months of paid orders, newest first: how many of each were sold.</x-ui.card.description>
            </x-ui.card.header>
            @if ($r['months'])
                <x-ui.table label="Month by month" flush>
                    <x-slot:head>
                        <th scope="col">Month</th><th scope="col" class="num">Orders</th><th scope="col" class="num">Sales</th>
                        <th scope="col" class="num">Domains new</th><th scope="col" class="num">Domain renewals</th><th scope="col" class="num">Transfers</th>
                        <th scope="col" class="num">Hosting new</th><th scope="col" class="num">Hosting renewals</th><th scope="col" class="num">VPS new</th><th scope="col" class="num">VPS renewals</th>
                    </x-slot:head>
                    @foreach ($r['months'] as $m)
                        <tr>
                            <td class="whitespace-nowrap font-semibold text-ink">{{ $m['label'] }}</td><td class="num">{{ $m['orders'] }}</td><td class="num"><x-money :amount="$m['total']" currency="INR" /></td>
                            <td class="num">{{ $m['domain_register'] }}</td><td class="num">{{ $m['domain_renew'] }}</td><td class="num">{{ $m['domain_transfer'] }}</td>
                            <td class="num">{{ $m['hosting_new'] }}</td><td class="num">{{ $m['hosting_renew'] }}</td><td class="num">{{ $m['vps_new'] }}</td><td class="num">{{ $m['vps_renew'] }}</td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @else
                <p class="p-6 text-sm">{{ $na }}</p>
            @endif
        </x-ui.card>

        {{-- What they have now --}}
        <div class="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-3">
            <x-ui.card as="section" title="Domains" description="All domains on SaluteHost by status, right now.">
                @if ($r['domains'])
                    <ul class="grid gap-1.5 text-sm">
                        @foreach ($statusList($r['domains']['by_status']) as $row)<li class="flex justify-between gap-3"><span>{{ $row['label'] }}</span><span class="price font-semibold text-ink">{{ number_format($row['n']) }}</span></li>@endforeach
                    </ul>
                    <p class="mt-4 text-sm font-semibold text-ink">Expiring in 30 days: {{ $r['domains']['expiring'] }}</p>
                    <ul class="mt-1 grid gap-1 text-sm">
                        @foreach ($r['domains']['expiring_list'] as $d)<li class="flex justify-between gap-3"><span class="truncate">{{ $d->domain_name }}</span><span class="whitespace-nowrap">{{ \Carbon\Carbon::parse($d->expiry_date)->format('j M Y') }}</span></li>@endforeach
                    </ul>
                @else <p class="text-sm">{{ $na }}</p> @endif
            </x-ui.card>
            <x-ui.card as="section" title="Hosting" description="Hosting accounts by status, and active plans.">
                @if ($r['hosting'])
                    <ul class="grid gap-1.5 text-sm">
                        @foreach ($statusList($r['hosting']['by_status']) as $row)<li class="flex justify-between gap-3"><span>{{ $row['label'] }}</span><span class="price font-semibold text-ink">{{ number_format($row['n']) }}</span></li>@endforeach
                    </ul>
                    <p class="mt-4 text-sm font-semibold text-ink">Active and suspended, by plan</p>
                    <ul class="mt-1 grid gap-1 text-sm">
                        @forelse ($r['hosting']['by_plan'] as $plan => $n)<li class="flex justify-between gap-3"><span class="truncate">{{ $plan }}</span><span class="price">{{ $n }}</span></li>@empty<li>None yet.</li>@endforelse
                    </ul>
                @else <p class="text-sm">{{ $na }}</p> @endif
            </x-ui.card>
            <x-ui.card as="section" title="VPS (Hermes)" description="VPS servers by status, and where the live ones run.">
                @if ($r['vps'])
                    <ul class="grid gap-1.5 text-sm">
                        @foreach ($statusList($r['vps']['by_status']) as $row)<li class="flex justify-between gap-3"><span>{{ $row['label'] }}</span><span class="price font-semibold text-ink">{{ number_format($row['n']) }}</span></li>@endforeach
                    </ul>
                    <p class="mt-4 text-sm font-semibold text-ink">By region</p>
                    <ul class="mt-1 grid gap-1 text-sm">
                        @forelse ($r['vps']['by_region'] as $region => $n)<li class="flex justify-between gap-3"><span>{{ strtoupper((string) $region) }}</span><span class="price">{{ $n }}</span></li>@empty<li>None yet.</li>@endforelse
                    </ul>
                @else <p class="text-sm">{{ $na }}</p> @endif
            </x-ui.card>
        </div>

        {{-- WHM servers --}}
        <x-ui.card as="section" :padding="false" aria-labelledby="h-whm">
            <x-ui.card.header border>
                <x-ui.card.title as="h2" id="h-whm">WHM servers</x-ui.card.title>
                <x-ui.card.description>Each SaluteHost WHM server and the hosting accounts SaluteHost has placed on it (from its own records).</x-ui.card.description>
            </x-ui.card.header>
            @if ($r['servers'] !== null)
                <x-ui.table label="WHM servers" flush :empty="$r['servers'] === []" empty-title="No WHM servers on SaluteHost">
                    <x-slot:head><th scope="col">Server</th><th scope="col">Status</th><th scope="col" class="num">Active</th><th scope="col" class="num">Suspended</th><th scope="col" class="num">Pending</th><th scope="col" class="min-w-48">Used of limit</th></x-slot:head>
                    @foreach ($r['servers'] as $s)
                        @php $used = $s['active'] + $s['suspended']; @endphp
                        <tr>
                            <td><span class="font-semibold text-ink">{{ $s['name'] }}</span>@if ($s['default']) <x-ui.badge variant="outline">Default</x-ui.badge>@endif<span class="block text-xs">{{ $s['host'] }}@if ($s['ip']) · {{ $s['ip'] }}@endif</span></td>
                            <td><x-status :status="$s['status']" /></td>
                            <td class="num">{{ $s['active'] }}</td><td class="num">{{ $s['suspended'] }}</td><td class="num">{{ $s['pending'] }}</td>
                            <td><x-ui.progress :value="$used" :max="max(1, $s['max'])" :show-value="$used.' of '.$s['max']" /></td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @else
                <p class="p-6 text-sm">{{ $na }}</p>
            @endif
        </x-ui.card>

        {{-- Wallet --}}
        @if ($r['wallet'])
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-ui.stat label="Held in client wallets" icon="wallet" tone="violet"><x-money :amount="$r['wallet']['held']" currency="INR" /></x-ui.stat>
                <x-ui.stat label="Clients with wallet funds" icon="users" tone="indigo" :value="number_format($r['wallet']['holders'])" />
                <x-ui.stat label="Wallet funds added" icon="circle-plus" tone="emerald" hint="in this period"><x-money :amount="$r['wallet']['added']" currency="INR" /></x-ui.stat>
            </div>
        @endif

        {{-- Recent orders --}}
        <x-ui.card as="section" :padding="false" aria-labelledby="h-recent">
            <x-ui.card.header border>
                <x-ui.card.title as="h2" id="h-recent">Latest paid orders</x-ui.card.title>
                <x-ui.card.description>Up to 25 of the newest paid orders in this period.</x-ui.card.description>
            </x-ui.card.header>
            @if ($r['recent'] !== null)
                <x-ui.table label="Latest paid orders" flush :empty="$r['recent'] === []" empty-title="No paid orders in this period">
                    <x-slot:head><th scope="col">Order</th><th scope="col">Date</th><th scope="col">Client</th><th scope="col">What</th><th scope="col">Paid with</th><th scope="col" class="num">Total</th></x-slot:head>
                    @foreach ($r['recent'] as $o)
                        <tr>
                            <td class="font-semibold text-ink">#{{ $o['id'] }}</td>
                            <td class="whitespace-nowrap">{{ \Carbon\Carbon::parse($o['date'])->format('j M Y') }}</td>
                            <td class="max-w-[14rem] truncate">{{ $o['email'] }}</td>
                            <td class="min-w-56 text-sm">{{ \Illuminate\Support\Str::limit($o['lines'], 240) ?: '—' }}</td>
                            <td class="text-sm">{{ ucfirst((string) $o['method']) }}@if ($o['reference'])<span class="block font-mono text-xs">{{ \Illuminate\Support\Str::limit($o['reference'], 28) }}</span>@endif</td>
                            <td class="num"><x-money :amount="$o['total']" currency="INR" /></td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @else
                <p class="p-6 text-sm">{{ $na }}</p>
            @endif
        </x-ui.card>
    </div>
@endif

{{-- Database login --}}
@php $f = $form; $bag = $errors->getBag('connection'); @endphp
<details id="connection" class="mt-6 rounded-xl border border-line-sky bg-paper shadow-xs" @if (! $r || $bag->any()) open @endif>
    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-5">
        <span><span class="font-display text-lg font-semibold text-ink">Database login</span>
            <span class="block text-sm">@if ($r) Connected to <span class="font-mono text-xs text-ink">{{ $f['values']['salutehost_db_database'] ?: 'SaluteHost' }}</span>, read-only. @else Connect the SaluteHost database once; then this page fills itself. @endif</span></span>
        <x-lucide name="chevron-down" class="size-5 text-ink-soft" />
    </summary>
    <div class="grid gap-5 border-t border-line-sky p-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <div class="text-sm">
            <p class="font-semibold text-ink">How to make a read-only login (2 minutes)</p>
            <ol class="mt-2 grid list-decimal gap-1.5 pl-5">
                <li>Log in to the <span class="font-semibold text-ink">SaluteHost cPanel</span> and open <span class="font-semibold text-ink">MySQL Databases</span>.</li>
                <li>Under "Add new user", make a user (for example <span class="font-mono text-xs text-ink">report</span>) with a strong password.</li>
                <li>Under "Add user to database", pick that user and the SaluteHost database, then tick <span class="font-semibold text-ink">SELECT only</span>, nothing else.</li>
                <li>Enter the database name and the user exactly as cPanel shows them (with the prefix, like <span class="font-mono text-xs text-ink">salute_db</span>). Host stays <span class="font-mono text-xs text-ink">localhost</span>: both sites are on this server.</li>
            </ol>
            <p class="mt-3">Even so, this page opens every connection as read-only. The password is saved encrypted and never shown again.</p>
        </div>
        <form method="POST" action="{{ route('admin.salutehost.connection') }}" class="grid gap-3" novalidate>
            @csrf @method('PUT')
            @if ($bag->any())<x-ui.alert variant="destructive" title="Check the details">{{ $bag->first() }}</x-ui.alert>@endif
            <div class="grid grid-cols-[minmax(0,1fr)_7rem] gap-3">
                <x-ui.field bag="connection" name="salutehost_db_host" id="sh-host" label="Host" :value="old('salutehost_db_host', $f['values']['salutehost_db_host'])" required />
                <x-ui.field bag="connection" name="salutehost_db_port" id="sh-port" label="Port" :value="old('salutehost_db_port', $f['values']['salutehost_db_port'])" required />
            </div>
            <x-ui.field bag="connection" name="salutehost_db_database" id="sh-db" label="Database name" :value="old('salutehost_db_database', $f['values']['salutehost_db_database'])" required />
            <x-ui.field bag="connection" name="salutehost_db_username" id="sh-user" label="Read-only user" :value="old('salutehost_db_username', $f['values']['salutehost_db_username'])" required />
            <x-ui.field bag="connection" name="salutehost_db_password" id="sh-pass" label="Password" type="password" autocomplete="new-password" :placeholder="$f['password_saved'] ? 'Saved: leave empty to keep it' : ''" :required="! $f['password_saved']" />
            <div class="flex flex-wrap gap-2">
                <x-ui.button variant="primary" icon="plug">Save and connect</x-ui.button>
            </div>
        </form>
    </div>
    @if ($f['saved'])
        <form method="POST" action="{{ route('admin.salutehost.forget') }}" class="border-t border-line-sky px-5 py-3" data-confirm="Remove the SaluteHost database login?">
            @csrf @method('DELETE')
            <x-ui.button variant="ghost" size="sm" icon="trash-2">Remove database login</x-ui.button>
        </form>
    @endif
</details>
@endsection
