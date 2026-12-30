@extends('layouts.admin', ['title' => 'Transactions'])

@section('admin')
<x-ui.page-header icon="arrow-left-right" tone="cobalt" title="Transactions" description="Every payment in one place: invoice payments (online, manual bank / UPI, wallet) and wallet top-ups and adjustments. Search a client's email, an invoice number or a transaction ID to check whether a payment was recorded.">
    <x-slot:actions>
        <form method="GET" action="{{ route('admin.transactions.export') }}" class="inline-flex">
            @foreach (request()->only(['q', 'kind', 'status']) as $k => $v)
                @if (filled($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <x-ui.button type="submit" variant="outline" icon="download">Export CSV</x-ui.button>
        </form>
    </x-slot:actions>
</x-ui.page-header>

<form method="GET" class="mb-4 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs" role="search">
    <div class="flex flex-wrap items-end gap-3">
        <div class="grid min-w-0 flex-1 basis-64 gap-1.5 sm:max-w-lg">
            <x-ui.label for="t-q">Email, client #, invoice number or transaction ID</x-ui.label>
            <x-ui.input id="t-q" name="q" type="search" icon="search" :value="request('q')" placeholder="e.g. client@mail.com, AH/2026-27/00042, UTR 4123…" />
        </div>
        <div class="grid min-w-[12rem] gap-1.5">
            <x-ui.label for="t-kind">Kind</x-ui.label>
            <x-ui.select id="t-kind" name="kind" :options="\App\Http\Controllers\Admin\TransactionController::KINDS" :selected="request('kind')" />
        </div>
        <div class="grid min-w-[10rem] gap-1.5">
            <x-ui.label for="t-status">Status</x-ui.label>
            <x-ui.select id="t-status" name="status" :options="\App\Http\Controllers\Admin\TransactionController::STATUSES" :selected="request('status')" />
        </div>
        <div class="grid min-w-[7.5rem] gap-1.5">
            <x-ui.label for="t-per-page">Rows</x-ui.label>
            <x-ui.select id="t-per-page" name="per_page" :options="$perPageOptions" :selected="(string) $perPage" />
        </div>
        <x-ui.button variant="outline" icon="list-filter">Search</x-ui.button>
        @if (filled(request('q')) || filled(request('kind')) || filled(request('status')))<x-ui.button variant="ghost" :href="route('admin.transactions')">Reset</x-ui.button>@endif
    </div>
</form>

<x-ui.table label="Transactions" :empty="$rows->isEmpty()" :empty-title="filled(request('q')) ? 'Nothing found for “'.request('q').'”' : 'No transactions yet'" empty-icon="arrow-left-right">
    <x-slot:head><th scope="col">Date</th><th scope="col">Client</th><th scope="col">Invoice &amp; proof</th><th scope="col">Method</th><th scope="col">Transaction ID</th><th scope="col">By</th><th scope="col">Status</th><th scope="col" class="num">Amount</th></x-slot:head>
    @foreach ($rows as $r)
        <tr>
            <td class="whitespace-nowrap">{{ $r->created_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }}</td>
            <td class="min-w-44 max-w-[14rem]">@if ($r->user)<a href="{{ route('admin.clients.show', $r->user) }}" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $r->user->name }}</a><span class="block truncate text-xs" title="{{ $r->user->email }}">{{ $r->user->email }}@if ($r->user->client_number) · #{{ $r->user->client_number }}@endif</span>@endif</td>
            <td class="whitespace-nowrap text-sm">
                @if ($r->invoice)
                    <a href="{{ route('admin.invoices.show', $r->invoice) }}" class="font-medium text-cobalt hover:underline">{{ $r->invoice->displayNumber() }}</a>
                    @if ($r->proofs)<x-admin.staff-links :links="$r->proofs" class="mt-1 max-w-[12rem] text-xs" />@endif
                @elseif ($r->kind === 'wallet')
                    Wallet
                @endif
            </td>
            <td class="text-sm">{{ $r->method_label }}</td>
            <td class="min-w-56 max-w-[18rem] text-sm">@if ($r->display_reference)<x-copy :value="$r->display_reference" class="text-xs" />@else — @endif @if ($r->note)<span class="block truncate text-xs" title="{{ $r->note }}">{{ $r->note }}</span>@endif</td>
            <td class="whitespace-nowrap text-sm">{{ $r->staff?->name ?? $r->by_label ?? ($r->kind === 'invoice' && $r->method !== 'manual' ? 'Client (online)' : 'Client') }}</td>
            <td><x-ui.badge :variant="match ($r->status) { 'captured' => 'success', 'failed' => 'danger', 'refund_due' => 'warning', default => 'muted' }">{{ $r->status_label }}</x-ui.badge></td>
            <td @class(['num whitespace-nowrap font-semibold', 'text-emerald-strong' => $r->direction === 'in' && $r->status === 'captured', 'text-ink' => $r->direction !== 'in' || $r->status !== 'captured'])>{{ $r->direction === 'in' ? '+' : '−' }}<x-money :amount="$r->amount" :currency="$r->currency" /></td>
        </tr>
    @endforeach
</x-ui.table>

<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-ink-soft">
        Showing <span class="font-semibold text-ink">{{ $page->firstItem() ?? 0 }}–{{ $page->lastItem() ?? 0 }}</span>
        of <span class="font-semibold text-ink">{{ number_format($page->total()) }}</span> transactions
    </p>
    <div>{{ $page->links('admin.partials.pager') }}</div>
</div>
@endsection
