@extends('layouts.admin', ['title' => 'Payment proofs'])

@section('admin')
<x-ui.page-header icon="link" tone="cobalt" title="Payment proofs" :breadcrumb="[['Transactions', route('admin.transactions')], ['Payment proofs']]" description="Links written on invoices in WHMCS (payment screenshots, uploaded proofs), each next to its invoice, client, amount and payment. Only staff see them: the client's invoice, PDF and emails never show a link.">
    <x-slot:actions>
        <x-ui.button variant="outline" icon="arrow-left-right" :href="route('admin.transactions')">All transactions</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<form method="GET" class="mb-4 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs" role="search">
    <div class="flex flex-wrap items-end gap-3">
        <div class="grid min-w-0 flex-1 basis-64 gap-1.5 sm:max-w-lg">
            <x-ui.label for="p-q">Invoice number, WHMCS invoice ID, client or part of the link</x-ui.label>
            <x-ui.input id="p-q" name="q" type="search" icon="search" :value="request('q')" placeholder="e.g. 133979, client@mail.com, mega.nz" />
        </div>
        <div class="grid min-w-[7.5rem] gap-1.5">
            <x-ui.label for="p-per-page">Rows</x-ui.label>
            <x-ui.select id="p-per-page" name="per_page" :options="$perPageOptions" :selected="(string) $perPage" />
        </div>
        <x-ui.button variant="outline" icon="list-filter">Search</x-ui.button>
        @if (filled(request('q')))<x-ui.button variant="ghost" :href="route('admin.transactions.proofs')">Reset</x-ui.button>@endif
    </div>
</form>

<x-ui.table label="Payment proofs" :empty="$page->isEmpty()" :empty-title="filled(request('q')) ? 'Nothing found for “'.request('q').'”' : 'No invoice has a link on it'" empty-icon="link">
    <x-slot:head><th scope="col">Invoice</th><th scope="col">Client</th><th scope="col">Link</th><th scope="col">Payment</th><th scope="col">Status</th><th scope="col" class="num">Total</th></x-slot:head>
    @foreach ($page as $invoice)
        @php $payment = $invoice->payments->sortByDesc('id')->first(); @endphp
        <tr>
            <td class="whitespace-nowrap">
                <a href="{{ route('admin.invoices.show', $invoice) }}" class="font-semibold text-cobalt hover:underline">{{ $invoice->displayNumber() }}</a>
                <span class="block text-xs">{{ $invoice->created_at?->timezone('Asia/Kolkata')->format('j M Y') }}@if ($invoice->legacy_whmcs_invoice_id) · WHMCS #{{ $invoice->legacy_whmcs_invoice_id }}@endif</span>
            </td>
            <td class="min-w-44 max-w-[14rem]">@if ($invoice->user)<a href="{{ route('admin.clients.show', $invoice->user) }}" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $invoice->user->name }}</a><span class="block truncate text-xs" title="{{ $invoice->user->email }}">{{ $invoice->user->email }}@if ($invoice->user->client_number) · #{{ $invoice->user->client_number }}@endif</span>@endif</td>
            <td class="min-w-56 max-w-[22rem] text-sm"><x-admin.staff-links :links="$invoice->staffLinks()" /></td>
            <td class="text-sm">
                @if ($payment)
                    {{ $payment->methodLabel() }}
                    <span class="block font-mono text-xs text-ink">{{ $payment->reference() ?: 'No transaction ID' }}</span>
                @else
                    <span class="text-ink-soft">Not paid</span>
                @endif
            </td>
            <td><x-status :status="$invoice->status" /></td>
            <td class="num whitespace-nowrap font-semibold text-ink"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td>
        </tr>
    @endforeach
</x-ui.table>

<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-ink-soft">
        Showing <span class="font-semibold text-ink">{{ $page->firstItem() ?? 0 }}–{{ $page->lastItem() ?? 0 }}</span>
        of <span class="font-semibold text-ink">{{ number_format($page->total()) }}</span> invoices with a link
    </p>
    <div>{{ $page->links('admin.partials.pager') }}</div>
</div>
@endsection
