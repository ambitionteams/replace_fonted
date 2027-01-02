@extends('layouts.admin', ['title' => 'GST computation for CA'])

@php
    $label = $month->format('F Y');
    $query = array_filter(['month' => $month->format('Y-m'), 'only_id' => $onlyWithId ? 1 : null]);
    $money = fn (float $n) => number_format($n, 2, '.', '');
    $seller = config('billing.states')[config('billing.seller_state')] ?? null;
@endphp

@section('admin')
<x-ui.page-header icon="table" tone="emerald-strong" title="GST computation for CA" description="Every invoice paid in one month with 18% GST on it, by payment date. Choose the month, look at the three checks, then download the Excel sheet.">
    <x-slot:actions>
        <form method="GET" action="{{ route('admin.reports.gst.download') }}" data-no-busy>
            @foreach ($query as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <x-ui.button variant="primary" icon="download" :disabled="$sheet['rows'] === []">Download {{ $month->format('M Y') }}</x-ui.button>
        </form>
    </x-slot:actions>
</x-ui.page-header>

<div class="mb-6 flex flex-wrap items-end gap-3 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs">
    <form method="GET" class="flex flex-wrap items-end gap-3">
        <div class="grid gap-1.5">
            <x-ui.label for="g-month">Month</x-ui.label>
            <x-ui.input id="g-month" name="month" type="month" :value="$month->format('Y-m')" max="{{ now('Asia/Kolkata')->format('Y-m') }}" required />
        </div>
        @if ($noId)<div class="pb-2"><x-ui.checkbox id="g-only-id" name="only_id" value="1" label="Leave out bills without a transaction ID" :checked="$onlyWithId" /></div>@endif
        <x-ui.button variant="outline" icon="list-filter">Show</x-ui.button>
    </form>
    <form method="POST" action="{{ route('admin.reports.gst.code') }}" class="flex flex-wrap items-end gap-3 sm:ml-auto">
        @csrf @method('PUT')
        <div class="grid w-36 gap-1.5">
            <x-ui.label for="g-code">CA client code</x-ui.label>
            <x-ui.input id="g-code" name="client_code" :value="old('client_code', $clientCode)" maxlength="20" autocomplete="off" :invalid="$errors->has('client_code')" />
        </div>
        <x-ui.button variant="outline" icon="check">Save</x-ui.button>
        @error('client_code')<p role="alert" class="w-full text-sm font-medium text-danger">{{ $message }}</p>@enderror
    </form>
</div>

@if ($running)<x-ui.alert variant="warning" class="mb-6" title="{{ $label }} is not over yet">Payments still come in. Download it again on the 1st of next month.</x-ui.alert>@endif
@unless ($seller)<x-ui.alert variant="destructive" class="mb-6" title="Our own GSTIN is not set">Without it every bill counts as Central. Enter it in Settings, Brand.</x-ui.alert>@endunless

@foreach ($sheet['totals'] as $code => $t)
    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-ui.stat :label="'Bills in the sheet'.($code === 'INR' ? '' : ', '.$code)" :value="number_format($t['count'])" icon="receipt-text" />
        <x-ui.stat label="Taxable value" :value="number_format($t['taxable'], 2)" icon="calculator" tone="indigo" :hint="$code" />
        <x-ui.stat label="GST" :value="number_format($t['igst'] + $t['cgst'] + $t['sgst'], 2)" icon="percent" tone="violet" :hint="'IGST '.number_format($t['igst'], 2).', CGST '.number_format($t['cgst'], 2).', SGST '.number_format($t['sgst'], 2)" />
        <x-ui.stat label="Total bill value" :value="number_format($t['total'], 2)" icon="wallet" tone="emerald" :hint="$code" />
    </div>
@endforeach

<section aria-labelledby="h-checks" class="mb-6">
    <h2 id="h-checks" class="mb-3 font-display text-lg font-semibold text-ink">Checked three ways</h2>
    <div class="grid gap-3">
        @foreach ($checks as $check)
            <x-ui.alert :variant="match ($check['ok']) { true => 'success', false => 'warning', null => 'default' }" :title="$check['title']">
                {{ $check['text'] }}
                @if ($check['lines'])
                    <details class="mt-2" @if (count($check['lines']) <= 10) open @endif>
                        <summary class="cursor-pointer font-semibold">{{ count($check['lines']) }} to look at</summary>
                        <ul class="mt-2 grid max-h-80 list-disc gap-1 overflow-y-auto pl-5">@foreach ($check['lines'] as $line)<li>{{ $line }}</li>@endforeach</ul>
                    </details>
                @endif
            </x-ui.alert>
        @endforeach
    </div>
</section>

@if ($noId)
    <section aria-labelledby="h-no-id" class="mb-6">
        <h2 id="h-no-id" class="mb-1 font-display text-lg font-semibold text-ink">{{ count($noId) }} {{ $onlyWithId ? 'not in the sheet' : 'in the sheet' }}: GST paid, but no transaction ID</h2>
        <p class="mb-3 text-sm">The payment was entered without an ID, or the bill was paid with WHMCS credit. They {{ $onlyWithId ? 'are left out now' : 'count like every other bill; tick the box above to leave them out' }}.</p>
        <x-ui.table label="Bills without a transaction ID" max-height="24rem">
            <x-slot:head><th scope="col">Date</th><th scope="col">Bill no</th><th scope="col">Name</th><th scope="col">State</th><th scope="col" class="num">GST</th><th scope="col" class="num">Total bill value</th></x-slot:head>
            @foreach ($noId as $r)
                <tr><td>{{ \Illuminate\Support\Carbon::parse($r['date'])->format('j/m/Y') }}</td><td><a href="{{ route('admin.invoices.show', $r['id']) }}" class="font-semibold text-cobalt hover:underline">{{ $r['bill'] }}</a></td><td>{{ $r['name'] }}</td><td>{{ $r['state'] }}</td><td class="num">{{ $money($r['tax']) }}</td><td class="num">{{ $money($r['total']) }} {{ $r['currency'] }}</td></tr>
            @endforeach
        </x-ui.table>
    </section>
@endif

<section aria-labelledby="h-sheet">
    <h2 id="h-sheet" class="mb-1 font-display text-lg font-semibold text-ink">{{ \App\Services\Reports\GstSheetFile::title($month) }}</h2>
    <p class="mb-3 text-sm">FY {{ \App\Services\Reports\GstSheetFile::year($month) }}. Local = {{ $seller ?? 'our own state' }}, Central = every other state.
        @foreach ($noGst as $reason => $count) Left out: {{ $count }} ({{ lcfirst($reason) }}).@endforeach</p>
    <x-ui.table label="GST computation" :empty="$rows->isEmpty()" empty-title="No GST payments in this month" empty-icon="table">
        <x-slot:head>
            @foreach (\App\Services\Reports\GstSheetFile::HEADS as $i => $head)<th scope="col" @class(['num' => $i >= 9])>{{ $head }}</th>@endforeach
        </x-slot:head>
        @foreach ($rows as $r)
            <tr>
                <td>{{ $r['no'] }}</td>
                <td>Sale</td>
                <td class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($r['date'])->format('j/m/Y') }}</td>
                <td><a href="{{ route('admin.invoices.show', $r['id']) }}" class="font-semibold text-cobalt hover:underline">{{ $r['bill'] }}</a></td>
                <td>{{ $r['state'] }}</td>
                <td class="text-ink">{{ $r['name'] }}</td>
                <td>{{ $r['gstin'] }}</td>
                <td>{{ $r['rate'] + 0 }}%</td>
                <td>{{ $r['sale'] }}</td>
                @foreach (['taxable', 'igst', 'cgst', 'sgst'] as $key)<td class="num">{{ $money($r[$key]) }}</td>@endforeach
                <td class="num whitespace-nowrap font-semibold text-ink">{{ $money($r['total']) }} {{ $r['currency'] }}</td>
            </tr>
        @endforeach
    </x-ui.table>
    <x-ui.pagination :paginator="$rows" class="mt-4" />
</section>
@endsection
