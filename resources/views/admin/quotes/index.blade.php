@extends('layouts.admin', ['title' => 'Quotes'])

@php $canManage = auth()->user()->hasPermission('quotes.manage'); @endphp

@section('admin')
<x-ui.page-header icon="file-text" tone="violet" title="Quotes" description="Custom sales quotes with automatic GST / export tax calculation. Clients accept in one click to raise a payable invoice.">
    @if ($canManage)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('admin.quotes.create')">New quote</x-ui.button>
        </x-slot:actions>
    @endif
</x-ui.page-header>

@include('admin.partials.search', [
    'placeholder' => 'Quote #, subject, client name or email',
    'selected' => ['per_page' => (string) $perPage],
    'filters' => [
        'status' => ['Status', ['' => 'All', 'draft' => 'Draft', 'sent' => 'Sent', 'accepted' => 'Accepted', 'converted' => 'Converted', 'declined' => 'Declined', 'expired' => 'Expired']],
        'per_page' => ['Rows', $perPageOptions],
    ],
])

<x-ui.table label="Quotes" :empty="$quotes->isEmpty()" empty-title="No quotes yet" empty-text="Create a custom quote for bulk plans, dedicated servers, or custom migrations." empty-icon="file-text">
    <x-slot:head><th scope="col">Quote #</th><th scope="col">Subject</th><th scope="col">Client</th><th scope="col">Valid until</th><th scope="col" class="num">Total</th><th scope="col">Status</th><th scope="col">Invoice</th></x-slot:head>
    @foreach ($quotes as $quote)
        <tr>
            <td class="whitespace-nowrap"><a href="{{ route('admin.quotes.show', $quote) }}" class="font-semibold text-cobalt hover:underline">{{ $quote->number }}</a></td>
            <td class="min-w-48 max-w-[20rem]"><span class="block truncate font-semibold text-ink" title="{{ $quote->subject }}">{{ $quote->subject }}</span></td>
            <td class="max-w-[14rem]">
                <span class="block truncate font-medium text-ink">{{ $quote->user?->name }}</span>
                <span class="block truncate text-xs text-ink-soft" title="{{ $quote->user?->email }}">{{ $quote->user?->email }}</span>
            </td>
            <td class="whitespace-nowrap">{{ $quote->valid_until?->format('j M Y') }}</td>
            <td class="num whitespace-nowrap font-semibold text-ink"><x-money :amount="$quote->total" :currency="$quote->currency" /></td>
            <td><x-status :status="$quote->isExpired() ? 'expired' : $quote->status" /></td>
            <td class="whitespace-nowrap">
                @if ($quote->invoice)
                    <a href="{{ route('admin.invoices.show', $quote->invoice) }}" class="text-sm font-semibold text-cobalt hover:underline">{{ $quote->invoice->displayNumber() }}</a>
                @else
                    <span class="text-xs text-ink-soft">—</span>
                @endif
            </td>
        </tr>
    @endforeach
</x-ui.table>

<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-ink-soft">
        Showing <span class="font-semibold text-ink">{{ $quotes->firstItem() ?? 0 }}–{{ $quotes->lastItem() ?? 0 }}</span>
        of <span class="font-semibold text-ink">{{ number_format($quotes->total()) }}</span> quotes
    </p>
    <div>{{ $quotes->links('admin.partials.pager') }}</div>
</div>
@endsection
