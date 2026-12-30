@extends('layouts.admin', ['title' => $invoice->displayNumber()])

@section('admin')
<x-ui.page-header icon="receipt-indian-rupee" tone="amber-strong" :title="$invoice->displayNumber()" :breadcrumb="[['Invoices', route('admin.invoices')], [$invoice->displayNumber()]]" class="print:hidden">
    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
        <x-status :status="$invoice->status === 'unpaid' && $invoice->due_at->lt(today()) ? 'overdue' : $invoice->status" />
        @if ($invoice->legacy_whmcs_invoice_id)<x-ui.badge variant="muted">WHMCS #{{ $invoice->legacy_whmcs_invoice_id }}</x-ui.badge>@endif
        <span>Client: <a href="{{ route('admin.clients.show', $invoice->user) }}" class="font-semibold text-cobalt hover:underline">{{ $invoice->user->name }} ({{ $invoice->user->email }})</a></span>
    </div>
    <x-slot:actions>
        @if (\App\Http\Controllers\Admin\ManualInvoiceController::canEmail($invoice) && auth()->user()->hasPermission('invoices.manage'))
            <form method="POST" action="{{ route('admin.invoices.email', $invoice) }}" class="inline-flex" data-confirm="Email {{ $invoice->displayNumber() }} to {{ $invoice->user->email }}?">
                @csrf
                <x-ui.button type="submit" variant="primary" icon="send">Email to client</x-ui.button>
            </form>
        @endif
        @if (\App\Services\Billing\InvoiceEditor::canEdit($invoice) && auth()->user()->hasPermission('invoices.manage'))
            <x-ui.button type="button" variant="outline" icon="pencil" data-dialog-open="inv-edit">Edit invoice</x-ui.button>
        @endif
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

@if (\App\Services\Billing\InvoiceEditor::canEdit($invoice) && auth()->user()->hasPermission('invoices.manage'))
    @include('admin.invoices.edit-dialog')
@endif

@if ($invoice->status === 'unpaid')
    @if (auth()->user()->hasPermission('invoices.mark_paid'))
    <x-ui.card as="section" class="mb-6 print:hidden" aria-labelledby="h-record" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-record">Record an offline payment</x-ui.card.title>
            <x-ui.card.description>For bank transfers, cheques or cash. Marks the full <x-money :amount="$invoice->balance()" :currency="$invoice->currency" /> as paid and runs the same activation as an online payment.</x-ui.card.description>
        </x-ui.card.header>
        <form method="POST" action="{{ route('admin.invoices.paid', $invoice) }}" class="flex flex-wrap items-end gap-4 p-6" novalidate data-confirm="Mark {{ $invoice->displayNumber() }} as paid?">
            @csrf
            <x-ui.field name="method" id="p-method" label="Method" type="select" class="min-w-56" :options="['bank' => 'Bank transfer (NEFT/RTGS/IMPS)', 'upi' => 'UPI (direct)', 'cheque' => 'Cheque', 'cash' => 'Cash']" />
            <x-form.field name="reference" label="Reference (UTR / cheque no.)" class="min-w-56 flex-1 sm:max-w-sm" required />
            <x-ui.button variant="primary" icon="check">Mark paid</x-ui.button>
        </form>
    </x-ui.card>
    @endif
    <x-ui.dialog.confirm id="inv-cancel" :title="'Cancel '.$invoice->displayNumber().'?'" :action="route('admin.invoices.cancel', $invoice)" confirm="Cancel invoice" cancel="Keep invoice">
        The client can no longer pay it. Items on it that were never set up stay unpaid.
    </x-ui.dialog.confirm>
@endif

@foreach ($invoice->payments->where('status', 'refund_due') as $due)
    <x-ui.alert variant="warning" class="mb-6 print:hidden" title="Payment to refund">
        <p><x-money :amount="$due->amount" :currency="$due->currency" /> arrived by {{ $due->methodLabel() }} on {{ $due->updated_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }}, when this invoice was already closed or had another amount left to pay. Send it back to the client at the gateway or bank.</p>
        @if ($due->reference() !== '')<p class="mt-1">Transaction ID: <x-copy :value="$due->reference()" /></p>@endif
        @if (auth()->user()->hasPermission('invoices.refund'))
            <form method="POST" action="{{ route('admin.invoices.refund-done', [$invoice, $due]) }}" class="mt-3 flex flex-wrap items-end gap-3" novalidate data-confirm="Was this payment really sent back to the client?">
                @csrf
                <x-form.field name="reference" :id="'rd-'.$due->id" label="Refund ID or UTR" bag="refundDone" maxlength="80" autocomplete="off" required class="min-w-56" />
                <x-ui.button variant="outline" icon="check">Refund sent</x-ui.button>
            </form>
        @endif
    </x-ui.alert>
@endforeach

@if ($invoice->staffLinks())
    <x-ui.alert variant="info" icon="link" class="mb-6 print:hidden" title="Links on this invoice (staff only)">
        <p class="mb-2">Written on a line in WHMCS (for example a payment screenshot). The client's invoice, PDF and emails never show them. All of them are listed under <a href="{{ route('admin.transactions.proofs') }}" class="font-semibold text-cobalt hover:underline">Transactions: Payment proofs</a>.</p>
        <x-admin.staff-links :links="$invoice->staffLinks()" />
    </x-ui.alert>
@endif

@if ($invoice->canChangeNumber() && auth()->user()->hasPermission('invoices.manage'))
    <details class="mb-6 rounded-xl border border-line-sky bg-paper px-5 py-3 print:hidden" @if ($errors->number->any()) open @endif>
        <summary class="cursor-pointer text-sm font-semibold text-ink">Change invoice number</summary>
        <form method="POST" action="{{ route('admin.invoices.number', $invoice) }}" class="mt-3 flex flex-wrap items-end gap-3 pb-2" novalidate data-confirm="Change the number of this invoice?">
            @csrf @method('PUT')
            <x-form.field name="number" id="inv-number" label="Invoice number" :value="old('number', $invoice->number)" bag="number" maxlength="16" autocomplete="off" required class="min-w-56" :hint="$invoice->isGst() ? 'This is a GST invoice: do not change it after it was sent or filed.' : null" />
            <x-ui.button variant="outline" icon="check">Save number</x-ui.button>
        </form>
    </details>
@endif

@if ($invoice->isMassPay())
    @include('invoices.mass-pay', ['linkRoute' => 'admin.invoices.show'])
@else
    @include('invoices.document')
@endif

@if (in_array($invoice->status, ['paid', 'partially_refunded'], true) && $invoice->type === 'tax' && $invoice->refundableRemaining() > 0 && auth()->user()->hasPermission('invoices.refund'))
    <x-ui.card as="section" class="mt-6 print:hidden" aria-labelledby="h-refund" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-refund" class="flex items-center gap-2"><x-lucide name="rotate-ccw" class="size-5 text-cobalt" />Issue refund &amp; GST credit note</x-ui.card.title>
            <x-ui.card.description>
                Remaining refundable: <strong class="price text-ink"><x-money :amount="$invoice->refundableRemaining()" :currency="$invoice->currency" /></strong>.
                Generates a sequential FY GST credit note and reverses GST proportionally (wallet refunds credit the client immediately).
            </x-ui.card.description>
        </x-ui.card.header>
        <form method="POST" action="{{ route('admin.invoices.refund', $invoice) }}" class="grid gap-4 p-6" novalidate data-confirm="Issue refund and GST credit note on {{ $invoice->displayNumber() }}?">
            @csrf
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
                <x-ui.field name="amount" id="rf-amount" bag="refund" label="Refund total ({{ $invoice->currency }})" type="number" step="0.01" min="0.01"
                    :max="$invoice->refundableRemaining()" :value="$invoice->refundableRemaining()" input-class="price" required />

                <x-ui.field name="method" id="rf-method" bag="refund" label="Refund method" type="select" :options="\App\Models\CreditNote::METHODS" />

                <x-ui.field name="reference" id="rf-ref" bag="refund" label="Gateway / UTR reference"
                    placeholder="rfnd_... or UTR (optional for wallet)" input-class="font-mono" />

                <x-ui.field name="reason" id="rf-reason" bag="refund" label="Reason"
                    placeholder="Service cancelled within guarantee" required />
            </div>
            <div>
                <x-ui.button type="submit" variant="primary" icon="rotate-ccw">Issue refund &amp; credit note</x-ui.button>
            </div>
        </form>
    </x-ui.card>
@endif

@if ($invoice->creditNotes->isNotEmpty())
    <x-ui.card as="section" class="mt-6 print:hidden" aria-labelledby="h-credit-notes" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-credit-notes">Credit notes issued</x-ui.card.title>
            <x-ui.card.description>Official GST credit notes recorded against this invoice.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.table flush label="Credit notes">
            <x-slot:head><th scope="col">Credit Note #</th><th scope="col">Date</th><th scope="col">Method</th><th scope="col">Reason</th><th scope="col" class="num">Total</th><th scope="col"><span class="sr-only">PDF</span></th></x-slot:head>
            @foreach ($invoice->creditNotes as $cn)
                <tr>
                    <td class="whitespace-nowrap font-semibold text-ink">{{ $cn->number }}</td>
                    <td class="whitespace-nowrap">{{ $cn->issued_at?->timezone('Asia/Kolkata')->format('j M Y') }}</td>
                    <td class="text-sm">
                        <span class="block font-medium text-ink">{{ $cn->methodLabel() }}</span>
                        @if ($cn->reference)
                            <span class="block font-mono text-xs text-ink-soft">{{ $cn->reference }}</span>
                        @endif
                    </td>
                    <td class="max-w-[20rem] text-sm">{{ $cn->reason }}</td>
                    <td class="num whitespace-nowrap font-semibold text-ink"><x-money :amount="$cn->total" :currency="$cn->currency" /></td>
                    <td class="text-right whitespace-nowrap">
                        <form method="GET" action="{{ route('admin.invoices.credit-note.pdf', [$invoice, $cn]) }}" class="inline-flex">
                            <x-ui.button type="submit" variant="outline" size="sm" icon="download">PDF</x-ui.button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    </x-ui.card>
@endif
@endsection
