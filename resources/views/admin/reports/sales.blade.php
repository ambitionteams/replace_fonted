@extends('layouts.admin', ['title' => 'Sales report'])

@php $periodLabel = \App\Services\Reports\SalesReport::PERIODS[$period][0]; @endphp

@section('admin')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold">Sales report</h1>
        <p class="mt-1 max-w-2xl">Which plan and which domain extension sold, and how much renewed, from paid invoices. Amounts are before tax and kept per currency; INR, USD and EUR are never added together.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        @include('admin.partials.period-switch', ['route' => 'admin.reports.sales'])
        <form method="GET" action="{{ route('admin.reports.sales.export') }}"><input type="hidden" name="period" value="{{ $period }}"><button class="btn-outline px-3 py-2 text-sm"><x-lucide name="download" class="size-4" />Download CSV</button></form>
    </div>
</div>

@foreach ($sales as $code => $data)
    @php $t = $data['totals']; @endphp
    <section class="card mt-6 p-6" aria-labelledby="h-sales-{{ $code }}">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 id="h-sales-{{ $code }}" class="text-xl font-bold">{{ $code }} · {{ $periodLabel }}</h2>
                <p class="text-sm">Since {{ \App\Services\Reports\SalesReport::since($period)->format('j M Y') }}</p>
            </div>
            <dl class="grid grid-cols-3 gap-4 text-sm">
                <div><dt>New sales</dt><dd class="mt-0.5 font-semibold text-ink tabular-nums">{{ number_format($t['new_units']) }}</dd></div>
                <div><dt>Renewals</dt><dd class="mt-0.5 font-semibold text-ink tabular-nums">{{ number_format($t['renewals']) }}</dd></div>
                <div><dt>Total</dt><dd class="mt-0.5 font-semibold text-ink"><x-money :amount="$t['total']" :currency="$code" /></dd></div>
            </dl>
        </div>
        <div class="mt-4">@include('admin.partials.sales-table', ['code' => $code, 'data' => $data, 'limit' => null, 'periodLabel' => $periodLabel])</div>
    </section>
@endforeach

@include('admin.partials.status-report', ['status' => $status])
@endsection
