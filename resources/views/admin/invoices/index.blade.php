@extends('layouts.admin', ['title' => 'Invoices'])

@php $canManage = auth()->user()->hasPermission('invoices.manage'); @endphp

@section('admin')
<x-ui.page-header icon="receipt-indian-rupee" tone="amber-strong" title="Invoices" description="Every invoice, paid or due, and one for each time wallet funds were added (W-…, not counted in the totals). Open one to record an offline payment or cancel it.">
    <x-slot:actions>
        @if (auth()->user()->hasPermission('invoices.manage'))<x-ui.button variant="primary" icon="plus" :href="route('admin.invoices.create')">Create invoice</x-ui.button>@endif
        <form method="GET" action="{{ route('admin.invoices.export') }}" class="inline-flex">
            @foreach (request()->only(\App\Http\Controllers\Admin\InvoiceController::FILTERS) as $k => $v)
                @if (filled($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <x-ui.button type="submit" variant="outline" icon="download">Export CSV</x-ui.button>
        </form>
    </x-slot:actions>
</x-ui.page-header>

@include('admin.partials.search', [
    'placeholder' => 'Invoice number, transaction ID, client or domain',
    'selected' => ['per_page' => (string) $perPage],
    'filters' => [
        'status' => ['Status', ['' => 'All', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue', 'paid' => 'Paid', 'partially_refunded' => 'Partially refunded', 'refunded' => 'Refunded', 'cancelled' => 'Cancelled', 'refund_due' => 'Refund due']],
        'per_page' => ['Rows', $perPageOptions],
    ],
    'advanced' => [
        'item' => ['Line item description', 'text', 'Domain or plan, e.g. example.com'],
        'client' => ['Client', 'text', 'Name, email or #client number'],
        'gateway' => ['Payment method', 'select', $gateways],
        'total_min' => ['Total from', 'number', '0.00'],
        'total_max' => ['Total to', 'number', ''],
        'date_from' => ['Invoice date from', 'date'],
        'date_to' => ['Invoice date to', 'date'],
        'due_from' => ['Due date from', 'date'],
        'due_to' => ['Due date to', 'date'],
        'paid_from' => ['Date paid from', 'date'],
        'paid_to' => ['Date paid to', 'date'],
    ],
])

{{-- What the filters found: count, per status, amounts per currency --}}
<section aria-label="Search summary" class="mb-4 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border border-line-sky bg-cloud px-4 py-2.5 text-sm">
    <span class="font-semibold text-ink"><span class="price">{{ number_format($summary['count']) }}</span> {{ str('invoice')->plural($summary['count']) }} found</span>
    @foreach ($summary['byStatus'] as $st => $n)
        <span class="inline-flex items-center gap-1.5"><x-status :status="$st" /> <span class="price text-ink-soft">{{ number_format($n) }}</span></span>
    @endforeach
    @foreach ($summary['byCurrency'] as $cur => $amounts)
        <span class="text-ink-soft">{{ $cur }}: total <x-money :amount="$amounts['total']" :currency="$cur" class="font-semibold text-ink" /> · paid <x-money :amount="$amounts['paid']" :currency="$cur" class="font-semibold text-emerald-strong" /> · unpaid <x-money :amount="$amounts['unpaid']" :currency="$cur" class="font-semibold text-amber-strong" /></span>
    @endforeach
</section>

@if ($canManage)
    @include('admin.partials.bulk-bar', [
        'formId' => 'invoices-bulk-form',
        'action' => route('admin.invoices.bulk'),
        'options' => [
            'remind' => 'Send payment reminder',
            'cancel' => 'Cancel unpaid invoices',
        ],
        'paginator' => $invoices,
        'noun' => 'invoices',
        'selectAllId' => 'invoices-select-all',
        'rowClass' => 'invoice-row-check',
    ])
@endif

<x-ui.table label="Invoices" :empty="$invoices->isEmpty()" empty-title="No invoices match" empty-icon="receipt-indian-rupee">
    <x-slot:head>
        @if ($canManage)
            <th scope="col" class="w-10"><input type="checkbox" id="invoices-select-all" aria-label="Select all invoices on this page" class="size-4 rounded border-line-strong text-cobalt focus:ring-cobalt"></th>
        @endif
        <th scope="col">Invoice</th>
        <th scope="col">Client</th>
        <th scope="col">Date</th>
        <th scope="col">Due</th>
        <th scope="col" class="num">Total</th>
        <th scope="col">Status</th>
    </x-slot:head>
    @foreach ($invoices as $invoice)
        <tr>
            @if ($canManage)
                <td>
                    <input type="checkbox" name="ids[]" value="{{ $invoice->id }}" form="invoices-bulk-form"
                           aria-label="Select {{ $invoice->displayNumber() }}" class="invoice-row-check size-4 rounded border-line-strong text-cobalt focus:ring-cobalt">
                </td>
            @endif
            <td class="whitespace-nowrap"><a href="{{ route('admin.invoices.show', $invoice) }}" class="font-semibold text-cobalt hover:underline">{{ $invoice->displayNumber() }}</a></td>
            <td class="max-w-[14rem]"><span class="block truncate" title="{{ $invoice->user->email }}">{{ $invoice->user->email }}</span></td>
            <td class="whitespace-nowrap">{{ $invoice->created_at->timezone('Asia/Kolkata')->format('j M Y') }}</td>
            <td class="whitespace-nowrap">{{ $invoice->due_at->format('j M Y') }}</td>
            <td class="num whitespace-nowrap font-semibold text-ink"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td>
            <td><x-status :status="$invoice->status === 'unpaid' && $invoice->due_at->lt(today()) ? 'overdue' : $invoice->status" /></td>
        </tr>
    @endforeach
</x-ui.table>

<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-ink-soft">
        Showing <span class="font-semibold text-ink">{{ $invoices->firstItem() ?? 0 }}–{{ $invoices->lastItem() ?? 0 }}</span>
        of <span class="font-semibold text-ink">{{ number_format($invoices->total()) }}</span> invoices
    </p>
    <div>{{ $invoices->links('admin.partials.pager') }}</div>
</div>
@endsection
