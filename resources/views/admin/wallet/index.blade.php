@extends('layouts.admin', ['title' => 'Wallet'])

@section('admin')
<x-ui.page-header icon="wallet" tone="emerald-strong" title="Wallet" description="Which clients have money in their wallet and how much. Add funds after the sales team has the payment: a top-up always needs the payment's transaction ID, and one transaction ID can be used only once.">
    <x-slot:actions>
        <form method="GET" action="{{ route('admin.wallet.export') }}" class="inline-flex">
            @foreach (request()->only(['q', 'source']) as $k => $v)
                @if (filled($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <x-ui.button type="submit" variant="outline" icon="download">Export CSV</x-ui.button>
        </form>
        <x-ui.button variant="outline" icon="badge-check" :href="route('admin.wallet.usdt')">USDT payments</x-ui.button>
        @can('invoices.view')<x-ui.button variant="outline" icon="arrow-left-right" :href="route('admin.transactions')">All transactions</x-ui.button>@endcan
    </x-slot:actions>
</x-ui.page-header>

<section class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Held in wallets">
    @forelse ($totals as $row)
        @php($fromWhmcs = min((float) $row->total, max(0, (float) ($imported[$row->wallet_currency] ?? 0))))
        <x-ui.stat :label="'Held in wallets ('.$row->wallet_currency.')'" icon="wallet" tone="emerald"
            :hint="$row->clients.' '.\Illuminate\Support\Str::plural('client', $row->clients).' can pay with it'.($fromWhmcs > 0 ? ' · '.app(\App\Services\Pricing\PricingService::class)->format($fromWhmcs, $row->wallet_currency, 2).' of it is credit they already had in WHMCS' : '')"><x-money :amount="$row->total" :currency="$row->wallet_currency" /></x-ui.stat>
    @empty
        <x-ui.stat label="Held in wallets" icon="wallet" tone="emerald" value="0" hint="No client holds a wallet balance." />
    @endforelse
</section>

@can('wallet.topup')
<x-ui.card as="section" id="add-funds" class="mb-6 scroll-mt-24" :padding="false" aria-labelledby="h-add-funds">
    <x-ui.card.header border>
        <x-ui.card.title id="h-add-funds" class="flex items-center gap-3"><span class="tile-chip" style="--tile: var(--color-emerald-strong)"><x-lucide name="circle-plus" class="size-5" /></span>Add funds to a client's wallet</x-ui.card.title>
        <x-ui.card.description>After the sales team has the payment (UPI, bank, card…), find the client and enter the amount with the payment's transaction ID. It is saved with your name in Transactions and the audit log.</x-ui.card.description>
    </x-ui.card.header>
    <x-ui.card.content class="pt-6">
        @if ($fundClient)
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line-sky bg-ice/60 p-4">
                <div>
                    <p class="font-semibold text-ink">{{ $fundClient->name }}@if ($fundClient->client_number) <span class="font-normal text-ink-soft">· Client #{{ $fundClient->client_number }}</span>@endif</p>
                    <p class="text-sm">{{ $fundClient->email }} · Wallet balance: <x-money :amount="$fundClient->wallet_balance ?? 0" :currency="$fundClient->wallet_currency ?? app(\App\Services\Billing\BillingService::class)->currencyFor($fundClient)" /></p>
                </div>
                <x-ui.button size="sm" variant="ghost" icon="x" :href="route('admin.wallet').'#add-funds'">Change client</x-ui.button>
            </div>
            @if ($errors->any())
                <x-ui.alert variant="destructive" icon="circle-alert" class="mb-5" title="Not saved">{{ $errors->first() }}</x-ui.alert>
            @endif
            <form method="POST" action="{{ route('admin.clients.wallet', $fundClient) }}" class="grid gap-4 md:grid-cols-2" novalidate>
                @csrf
                <input type="hidden" name="action" value="topup">
                <input type="hidden" name="from" value="wallet">
                <div class="grid grid-cols-[minmax(0,1fr)_6.5rem] gap-3">
                    <x-ui.field name="amount" id="af-amount" label="Amount received" type="number" step="0.01" min="0.01" inputmode="decimal" required />
                    <x-ui.field name="currency" id="af-currency" label="Currency" type="select" :options="collect(array_keys(app(\App\Services\Pricing\PricingService::class)->currencies()))->mapWithKeys(fn ($c) => [$c => $c])->all()" :value="$fundClient->wallet_currency ?? app(\App\Services\Billing\BillingService::class)->currencyFor($fundClient)" />
                </div>
                <x-ui.field name="method" id="af-method" label="Paid by" type="select" :options="['' => 'Choose'] + \App\Models\WalletTransaction::METHODS" required />
                <x-ui.field name="reference" id="af-ref" label="Transaction ID" required maxlength="120" input-class="font-mono" autocomplete="off" placeholder="UTR / UPI ref. no. / bank reference" hint="Required. Each transaction ID can be used only once (wallet or invoice)." />
                <x-ui.field name="note" id="af-note" label="Note (optional)" maxlength="255" placeholder="e.g. Paid on WhatsApp to sales" />
                <div class="md:col-span-2"><x-ui.button variant="primary" icon="check">Add funds</x-ui.button></div>
            </form>
        @else
            <form method="GET" action="{{ route('admin.wallet') }}#add-funds" class="flex flex-wrap items-end gap-3" role="search">
                <div class="grid min-w-0 flex-1 basis-64 gap-1.5 sm:max-w-lg">
                    <x-ui.label for="af-find">Find the client</x-ui.label>
                    <x-ui.input id="af-find" name="find" type="search" icon="search" :value="$find" placeholder="Email, name, client #, domain or support PIN" />
                </div>
                <x-ui.button variant="outline" icon="search">Find</x-ui.button>
            </form>
            @if ($find !== '')
                @if ($matches->isEmpty())
                    <p class="mt-4 text-sm">No client found for “{{ $find }}”.</p>
                @else
                    <ul class="mt-4 divide-y divide-line-sky rounded-xl border border-line-sky">
                        @foreach ($matches as $m)
                            <li class="flex flex-wrap items-center justify-between gap-3 p-3.5">
                                <div class="min-w-0"><p class="font-semibold text-ink">{{ $m->name }}@if ($m->client_number) <span class="font-normal text-ink-soft">· #{{ $m->client_number }}</span>@endif</p><p class="truncate text-sm">{{ $m->email }}@if ($m->company) · {{ $m->company }}@endif</p></div>
                                <x-ui.button size="sm" variant="soft" icon="wallet" :href="route('admin.wallet', ['client' => $m->id]).'#add-funds'">Add funds</x-ui.button>
                            </li>
                        @endforeach
                    </ul>
                    @if ($matches->count() >= 20)<p class="mt-2 text-xs">Showing the first 20 matches. Type more to narrow it down.</p>@endif
                @endif
            @endif
        @endif
    </x-ui.card.content>
</x-ui.card>
@endcan
<nav class="mb-4 flex flex-wrap gap-2" aria-label="Wallet views">
    <x-ui.button :variant="$tab === 'clients' ? 'soft' : 'ghost'" icon="users" :href="route('admin.wallet')" :aria-current="$tab === 'clients' ? 'page' : null">Clients with funds ({{ number_format($holders->total()) }})</x-ui.button>
    <x-ui.button :variant="$tab === 'history' ? 'soft' : 'ghost'" icon="history" :href="route('admin.wallet', ['tab' => 'history'])" :aria-current="$tab === 'history' ? 'page' : null">Wallet history</x-ui.button>
</nav>

@if ($tab === 'clients')
<form method="GET" class="mb-4 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs" role="search">
    <div class="flex flex-wrap items-end gap-3">
        <div class="grid min-w-0 flex-1 basis-56 gap-1.5 sm:max-w-md">
            <x-ui.label for="w-who">Find a client</x-ui.label>
            <x-ui.input id="w-who" name="who" type="search" icon="search" :value="$who" placeholder="Email, name, client # or domain" />
        </div>
        <div class="grid min-w-[7.5rem] gap-1.5">
            <x-ui.label for="w-per-page-c">Rows</x-ui.label>
            <x-ui.select id="w-per-page-c" name="per_page" :options="$perPageOptions" :selected="(string) $perPage" />
        </div>
        <x-ui.button variant="outline" icon="list-filter">Search</x-ui.button>
        @if ($who !== '')<x-ui.button variant="ghost" :href="route('admin.wallet')">Reset</x-ui.button>@endif
    </div>
</form>

<x-ui.table label="Clients with funds" :empty="$holders->isEmpty()" :empty-title="$who !== '' ? 'No client with funds matches “'.$who.'”' : 'No client has money in the wallet'" empty-icon="wallet">
    <x-slot:head><th scope="col">Client</th><th scope="col" class="num">Balance</th><th scope="col">Where it came from</th><th scope="col">Last movement</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
    @foreach ($holders as $h)
        @php($fromWhmcs = min((float) $h->wallet_balance, max(0, (float) ($opening[$h->id] ?? 0))))
        <tr>
            <td class="min-w-52"><a href="{{ route('admin.clients.show', $h) }}#wallet" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $h->name }}</a><span class="block truncate text-xs" title="{{ $h->email }}">{{ $h->email }}@if ($h->client_number) · #{{ $h->client_number }}@endif</span></td>
            <td class="num whitespace-nowrap font-semibold text-emerald-strong"><x-money :amount="$h->wallet_balance" :currency="$h->wallet_currency ?? 'INR'" /></td>
            <td class="text-sm">
                @if ($fromWhmcs >= (float) $h->wallet_balance - 0.005)
                    <x-ui.badge variant="muted">WHMCS credit</x-ui.badge>
                @elseif ($fromWhmcs > 0)
                    <x-ui.badge variant="muted">WHMCS credit <x-money :amount="$fromWhmcs" :currency="$h->wallet_currency ?? 'INR'" /></x-ui.badge> <x-ui.badge variant="success">Added here</x-ui.badge>
                @else
                    <x-ui.badge variant="success">Added here</x-ui.badge>
                @endif
            </td>
            <td class="whitespace-nowrap text-sm">{{ isset($lastMove[$h->id]) ? \Illuminate\Support\Carbon::parse($lastMove[$h->id])->timezone('Asia/Kolkata')->format('j M Y') : '—' }}</td>
            <td class="text-right">
                <div class="flex justify-end gap-2">
                    @can('wallet.topup')<x-ui.button size="sm" variant="soft" icon="circle-plus" :href="route('admin.wallet', ['client' => $h->id]).'#add-funds'">Add funds</x-ui.button>@endcan
                    <x-ui.button size="sm" variant="ghost" icon="history" :href="route('admin.wallet', ['tab' => 'history', 'q' => $h->email])">History</x-ui.button>
                </div>
            </td>
        </tr>
    @endforeach
</x-ui.table>

<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-ink-soft">
        Showing <span class="font-semibold text-ink">{{ $holders->firstItem() ?? 0 }}–{{ $holders->lastItem() ?? 0 }}</span>
        of <span class="font-semibold text-ink">{{ number_format($holders->total()) }}</span> clients with funds
    </p>
    <div>{{ $holders->links('admin.partials.pager') }}</div>
</div>
@else
<form method="GET" class="mb-4 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs" role="search">
    <input type="hidden" name="tab" value="history">
    <div class="flex flex-wrap items-end gap-3">
        <div class="grid min-w-0 flex-1 basis-56 gap-1.5 sm:max-w-md">
            <x-ui.label for="w-q">Client or transaction ID</x-ui.label>
            <x-ui.input id="w-q" name="q" type="search" icon="search" :value="request('q')" />
        </div>
        <div class="grid min-w-[9.5rem] gap-1.5">
            <x-ui.label for="w-source">Type</x-ui.label>
            <x-ui.select id="w-source" name="source" :options="['' => 'All made here'] + \App\Models\WalletTransaction::SOURCES" :selected="request('source')" />
        </div>
        <div class="grid min-w-[7.5rem] gap-1.5">
            <x-ui.label for="w-per-page">Rows</x-ui.label>
            <x-ui.select id="w-per-page" name="per_page" :options="$perPageOptions" :selected="(string) $perPage" />
        </div>
        <x-ui.button variant="outline" icon="list-filter">Filter</x-ui.button>
        @if (filled(request('q')) || filled(request('source')))<x-ui.button variant="ghost" :href="route('admin.wallet', ['tab' => 'history'])">Reset</x-ui.button>@endif
    </div>
    <p class="mt-2 text-xs">Credit balances carried over from WHMCS are not listed here: choose the type “{{ \App\Models\WalletTransaction::SOURCES['imported'] }}” to see them.</p>
</form>
<x-ui.table label="Wallet transactions" :empty="$transactions->isEmpty()" empty-title="No wallet transactions yet" empty-icon="wallet">
    <x-slot:head><th scope="col">Date</th><th scope="col">Client</th><th scope="col">Type</th><th scope="col">Transaction ID / note</th><th scope="col">By</th><th scope="col" class="num">Amount</th><th scope="col" class="num">Balance</th></x-slot:head>
    @foreach ($transactions as $t)
        <tr>
            <td class="whitespace-nowrap">{{ $t->created_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }}</td>
            <td class="min-w-44 max-w-[14rem]">@if ($t->user)<a href="{{ route('admin.clients.show', $t->user) }}" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $t->user->name }}</a><span class="block truncate text-xs" title="{{ $t->user->email }}">{{ $t->user->email }}</span>@endif</td>
            <td><x-ui.badge :variant="$t->type === 'credit' ? 'success' : 'muted'">{{ $t->label() }}</x-ui.badge>@if ($t->method)<span class="mt-0.5 block text-xs">{{ \App\Models\WalletTransaction::METHODS[$t->method] ?? $t->method }}</span>@endif</td>
            <td class="min-w-56 max-w-[18rem] text-sm">@if ($t->reference)<x-copy :value="$t->reference" class="text-xs" />@endif @if ($t->note)<span class="block truncate text-xs" title="{{ $t->note }}">{{ $t->note }}</span>@endif</td>
            <td class="text-sm whitespace-nowrap">{{ $t->staff?->name ?? 'Client' }}</td>
            <td @class(['num whitespace-nowrap font-semibold', 'text-emerald-strong' => $t->type === 'credit', 'text-ink' => $t->type === 'debit'])>{{ $t->type === 'credit' ? '+' : '−' }}<x-money :amount="$t->amount" :currency="$t->currency" /></td>
            <td class="num whitespace-nowrap"><x-money :amount="$t->balance_after" :currency="$t->currency" /></td>
        </tr>
    @endforeach
</x-ui.table>

<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-ink-soft">
        Showing <span class="font-semibold text-ink">{{ $transactions->firstItem() ?? 0 }}–{{ $transactions->lastItem() ?? 0 }}</span>
        of <span class="font-semibold text-ink">{{ number_format($transactions->total()) }}</span> transactions
    </p>
    <div>{{ $transactions->links('admin.partials.pager') }}</div>
</div>
@endif
@endsection
