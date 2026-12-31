@extends('layouts.admin', ['title' => 'Sales report'])

@php $periodLabel = \App\Services\Reports\SalesReport::PERIODS[$period][0]; @endphp

@section('admin')
<x-ui.page-header icon="chart-column" tone="violet" title="Sales report" description="Which plan and which domain extension sold, and how much renewed, from paid invoices. Amounts are before tax and kept per currency; INR, USD and EUR are never added together. Refunds are shown on their own and are not taken off the sales.">
    <x-slot:actions>
        <form method="GET" action="{{ route('admin.reports.sales.export') }}" data-no-busy><input type="hidden" name="period" value="{{ $period }}"><x-ui.button variant="outline" icon="download">Download CSV</x-ui.button></form>
    </x-slot:actions>
</x-ui.page-header>

<div class="mb-6">@include('admin.partials.period-switch', ['route' => 'admin.reports.sales'])</div>

<div class="grid grid-cols-[minmax(0,1fr)] gap-6">
@foreach ($sales as $code => $data)
    @php $t = $data['totals']; @endphp
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-sales-{{ $code }}" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title as="h2" id="h-sales-{{ $code }}">{{ $code }} · {{ $periodLabel }}</x-ui.card.title>
            <x-ui.card.description>Since {{ \App\Services\Reports\SalesReport::since($period)->format('j M Y') }}</x-ui.card.description>
        </x-ui.card.header>
        <dl class="grid grid-cols-2 border-b border-line-sky sm:grid-cols-4 sm:divide-x sm:divide-line-sky">
            <div class="px-4 py-4 sm:px-6"><dt class="text-xs font-semibold">New sales</dt><dd class="price mt-1 font-display text-xl font-bold text-ink">{{ number_format($t['new_units']) }}</dd></div>
            <div class="px-4 py-4 sm:px-6"><dt class="text-xs font-semibold">Renewals</dt><dd class="price mt-1 font-display text-xl font-bold text-ink">{{ number_format($t['renewals']) }}</dd></div>
            <div class="min-w-0 px-4 py-4 sm:px-6"><dt class="text-xs font-semibold">Total sales</dt><dd class="price mt-1 truncate font-display text-xl font-bold text-ink"><x-money :amount="$t['total']" :currency="$code" /></dd></div>
            <div class="min-w-0 px-4 py-4 sm:px-6"><dt class="text-xs font-semibold">Total refund</dt><dd class="price mt-1 truncate font-display text-xl font-bold text-ink"><x-money :amount="$t['refunds']" :currency="$code" /></dd></div>
        </dl>
        @include('admin.partials.sales-table', ['code' => $code, 'data' => $data, 'limit' => null, 'periodLabel' => $periodLabel, 'flush' => true])
    </x-ui.card>
@endforeach
</div>

@include('admin.partials.status-report', ['status' => $status])
@endsection
