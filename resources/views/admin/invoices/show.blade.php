@extends('layouts.admin', ['title' => $invoice->displayNumber()])

@section('admin')
<x-ui.page-header :title="$invoice->displayNumber()" :breadcrumb="[['Invoices', route('admin.invoices')], [$invoice->displayNumber()]]" class="print:hidden">
    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
        <x-status :status="$invoice->status === 'unpaid' && $invoice->due_at->lt(today()) ? 'overdue' : $invoice->status" />
        @if ($invoice->legacy_whmcs_invoice_id)<x-ui.badge variant="muted">WHMCS #{{ $invoice->legacy_whmcs_invoice_id }}</x-ui.badge>@endif
        <span>Client: <a href="{{ route('admin.clients.show', $invoice->user) }}" class="font-semibold text-cobalt hover:underline">{{ $invoice->user->name }} ({{ $invoice->user->email }})</a></span>
    </div>
    <x-slot:actions>
        @if (! $invoice->isMassPay())
            <form method="GET" action="{{ route('admin.invoices.pdf', $invoice) }}" class="inline-flex">
                <x-ui.button type="submit" variant="outline" icon="download">Download PDF</x-ui.button>
            </form>
        @endif
        <x-ui.button type="button" variant="outline" icon="printer" data-print>Print / save as PDF</x-ui.button>
        @if ($invoice->status === 'unpaid')
            <x-ui.button type="button" variant="destructive-outline" icon="ban" data-dialog-open="inv-cancel">Cancel invoice</x-ui.button>
        @endif
    </x-slot:actions>
</x-ui.page-header>

@if ($invoice->status === 'unpaid')
    <x-ui.card as="section" class="mb-6 print:hidden" aria-labelledby="h-record" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-record">Record an offline payment</x-ui.card.title>
            <x-ui.card.description>For bank transfers, cheques or cash. Marks the full <x-money :amount="$invoice->total" :currency="$invoice->currency" /> as paid and runs the same activation as an online payment.</x-ui.card.description>
        </x-ui.card.header>
        <form method="POST" action="{{ route('admin.invoices.paid', $invoice) }}" class="flex flex-wrap items-end gap-4 p-6" novalidate data-confirm="Mark {{ $invoice->displayNumber() }} as paid?">
            @csrf
            <x-ui.field name="method" id="p-method" label="Method" type="select" class="min-w-56" :options="['bank' => 'Bank transfer (NEFT/RTGS/IMPS)', 'upi' => 'UPI (direct)', 'cheque' => 'Cheque', 'cash' => 'Cash']" />
            <x-form.field name="reference" label="Reference (UTR / cheque no.)" class="min-w-56 flex-1 sm:max-w-sm" required />
            <x-ui.button variant="primary" icon="check">Mark paid</x-ui.button>
        </form>
    </x-ui.card>
    <x-ui.dialog.confirm id="inv-cancel" :title="'Cancel '.$invoice->displayNumber().'?'" :action="route('admin.invoices.cancel', $invoice)" confirm="Cancel invoice" cancel="Keep invoice">
        The client can no longer pay it. Items on it that were never set up stay unpaid.
    </x-ui.dialog.confirm>
@endif

@if ($invoice->isMassPay())
    @include('invoices.mass-pay', ['linkRoute' => 'admin.invoices.show'])
@else
    @include('invoices.document')
@endif
@endsection
