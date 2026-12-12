@extends('layouts.admin', ['title' => 'Wallet'])

@section('admin')
<x-ui.page-header icon="wallet" tone="emerald-strong" title="Wallet" description="Every wallet movement across all clients. To add funds, open the client and use Wallet on their page; a top-up always needs the payment's transaction ID.">
    <x-slot:actions>
        <form method="GET" action="{{ route('admin.wallet.export') }}" class="inline-flex">
            @foreach (request()->only(['q', 'source']) as $k => $v)
                @if (filled($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <x-ui.button type="submit" variant="outline" icon="download">Export CSV</x-ui.button>
        </form>
    </x-slot:actions>
</x-ui.page-header>

<section class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Held in wallets">
    @forelse ($totals as $row)
        <x-ui.stat :label="'Held in wallets ('.$row->wallet_currency.')'" icon="wallet" tone="emerald" :hint="$row->clients.' '.\Illuminate\Support\Str::plural('client', $row->clients)"><x-money :amount="$row->total" :currency="$row->wallet_currency" /></x-ui.stat>
    @empty
        <x-ui.stat label="Held in wallets" icon="wallet" tone="emerald" value="0" hint="No client holds a wallet balance." />
    @endforelse
</section>

<form method="GET" class="mb-4 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs" role="search">
    <div class="flex flex-wrap items-end gap-3">
        <div class="grid min-w-0 flex-1 basis-56 gap-1.5 sm:max-w-md">
            <x-ui.label for="w-q">Client or transaction ID</x-ui.label>
            <x-ui.input id="w-q" name="q" type="search" icon="search" :value="request('q')" />
        </div>
        <div class="grid min-w-[9.5rem] gap-1.5">
            <x-ui.label for="w-source">Type</x-ui.label>
            <x-ui.select id="w-source" name="source" :options="['' => 'All'] + \App\Models\WalletTransaction::SOURCES" :selected="request('source')" />
        </div>
        <div class="grid min-w-[7.5rem] gap-1.5">
            <x-ui.label for="w-per-page">Rows</x-ui.label>
            <x-ui.select id="w-per-page" name="per_page" :options="$perPageOptions" :selected="(string) $perPage" />
        </div>
        <x-ui.button variant="outline" icon="list-filter">Filter</x-ui.button>
        @if (filled(request('q')) || filled(request('source')))<x-ui.button variant="ghost" :href="route('admin.wallet')">Reset</x-ui.button>@endif
    </div>
</form>

<x-ui.table label="Wallet transactions" :empty="$transactions->isEmpty()" empty-title="No wallet transactions yet" empty-icon="wallet">
    <x-slot:head><th scope="col">Date</th><th scope="col">Client</th><th scope="col">Type</th><th scope="col">Transaction ID / note</th><th scope="col">By</th><th scope="col" class="num">Amount</th><th scope="col" class="num">Balance</th></x-slot:head>
    @foreach ($transactions as $t)
        <tr>
            <td class="whitespace-nowrap">{{ $t->created_at->format('j M Y, H:i') }}</td>
            <td class="min-w-44 max-w-[14rem]">@if ($t->user)<a href="{{ route('admin.clients.show', $t->user) }}" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $t->user->name }}</a><span class="block truncate text-xs" title="{{ $t->user->email }}">{{ $t->user->email }}</span>@endif</td>
            <td><x-ui.badge :variant="$t->type === 'credit' ? 'success' : 'muted'">{{ $t->label() }}</x-ui.badge>@if ($t->method)<span class="mt-0.5 block text-xs">{{ \App\Models\WalletTransaction::METHODS[$t->method] ?? $t->method }}</span>@endif</td>
            <td class="max-w-[16rem] text-sm"><span class="block truncate font-mono text-ink" title="{{ $t->reference }}">{{ $t->reference }}</span>@if ($t->note)<span class="block truncate text-xs" title="{{ $t->note }}">{{ $t->note }}</span>@endif</td>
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
@endsection
