@extends('layouts.admin', ['title' => $invoice->displayNumber()])

@section('admin')
<div class="flex flex-wrap items-center justify-between gap-4 print:hidden">
    <nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('admin.invoices') }}" class="font-semibold text-cobalt hover:underline">Invoices</a> <span aria-hidden="true">/</span> {{ $invoice->displayNumber() }}@if ($invoice->legacy_whmcs_invoice_id) <span class="pill-muted ml-2">WHMCS #{{ $invoice->legacy_whmcs_invoice_id }}</span>@endif</nav>
    <button type="button" class="btn-outline py-2 text-sm" data-print><x-lucide name="printer" class="size-4" />Print / save as PDF</button>
</div>

@if ($invoice->status === 'unpaid')
    <section class="card mt-6 p-6 print:hidden" aria-labelledby="h-record">
        <h2 id="h-record" class="text-xl font-bold">Record an offline payment</h2>
        <p class="mt-1 text-sm">For bank transfers, cheques or cash. Marks the full <x-money :amount="$invoice->total" :currency="$invoice->currency" /> as paid and runs the same activation as an online payment.</p>
        <form method="POST" action="{{ route('admin.invoices.paid', $invoice) }}" class="mt-4 flex flex-wrap items-end gap-3" novalidate data-confirm="Mark {{ $invoice->displayNumber() }} as paid?">
            @csrf
            <div>
                <label for="p-method" class="field-label">Method</label>
                <select id="p-method" name="method" class="field py-2.5">@foreach (['bank' => 'Bank transfer (NEFT/RTGS/IMPS)', 'upi' => 'UPI (direct)', 'cheque' => 'Cheque', 'cash' => 'Cash'] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
            </div>
            <x-form.field name="reference" label="Reference (UTR / cheque no.)" required />
            <button class="btn-primary">Mark paid</button>
        </form>
        <form method="POST" action="{{ route('admin.invoices.cancel', $invoice) }}" class="mt-4" data-confirm="Cancel {{ $invoice->displayNumber() }}?">
            @csrf
            <button class="text-sm font-semibold text-danger hover:underline">Cancel this invoice</button>
        </form>
    </section>
@endif

<p class="mt-6 text-sm print:hidden">Client: <a href="{{ route('admin.clients.show', $invoice->user) }}" class="font-semibold text-cobalt hover:underline">{{ $invoice->user->name }} ({{ $invoice->user->email }})</a></p>
@if ($invoice->isMassPay())
    @include('invoices.mass-pay', ['linkRoute' => 'admin.invoices.show'])
@else
    @include('invoices.document')
@endif
@endsection
