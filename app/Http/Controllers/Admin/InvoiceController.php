<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\InvoiceReminder;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\Billing\BillingService;
use App\Services\Billing\CreditNotePdf;
use App\Services\Billing\InvoiceEditor;
use App\Services\Billing\InvoicePdf;
use App\Services\Billing\RefundService;
use App\Support\AdminTable;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $perPage = AdminTable::perPage($request);

        return view('admin.invoices.index', [
            'q' => trim((string) $request->query('q')),
            'perPage' => $perPage,
            'perPageOptions' => AdminTable::perPageOptions(),
            'invoices' => $this->filteredQuery($request)->paginate($perPage)->withQueryString(),
            'summary' => $this->summary($request),
            'gateways' => self::GATEWAYS,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filteredQuery($request);
        Audit::log('invoice.exported', null, ['filters' => $request->only(self::FILTERS)]);

        return AdminTable::streamCsv(
            'invoices-'.now()->format('Y-m-d').'.csv',
            [
                'ID', 'Invoice #', 'Type', 'Client #', 'Client Name', 'Client Email',
                'Date', 'Due Date', 'Paid Date', 'Subtotal', 'CGST', 'SGST', 'IGST', 'Total', 'Currency', 'Status',
            ],
            function () use ($query) {
                foreach ($query->cursor() as $invoice) {
                    $status = $invoice->status === 'unpaid' && $invoice->due_at?->lt(today()) ? 'overdue' : $invoice->status;
                    yield [
                        $invoice->id,
                        $invoice->displayNumber(),
                        $invoice->type,
                        $invoice->user?->client_number ? '#'.$invoice->user->client_number : '',
                        $invoice->user?->name ?? '',
                        $invoice->user?->email ?? '',
                        $invoice->created_at?->copy()->timezone('Asia/Kolkata')->toDateString() ?? '',
                        $invoice->due_at?->toDateString() ?? '',
                        $invoice->paid_at?->copy()->timezone('Asia/Kolkata')->toDateString() ?? '',
                        number_format((float) $invoice->subtotal, 2, '.', ''),
                        number_format((float) $invoice->cgst, 2, '.', ''),
                        number_format((float) $invoice->sgst, 2, '.', ''),
                        number_format((float) $invoice->igst, 2, '.', ''),
                        number_format((float) $invoice->total, 2, '.', ''),
                        $invoice->currency,
                        $status,
                    ];
                }
            }
        );
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bulk_action' => ['required', Rule::in(['remind', 'cancel'])],
            'ids' => ['required', 'array', 'min:1', 'max:'.max(AdminTable::PER_PAGE)],
            'ids.*' => ['integer'],
        ], [
            'ids.required' => 'Select at least one invoice first.',
        ]);

        $invoices = Invoice::with('user')->whereIn('id', $data['ids'])->get();
        $processed = 0;
        $skipped = 0;

        foreach ($invoices as $invoice) {
            if ($invoice->status !== 'unpaid') {
                $skipped++;
                continue;
            }

            if ($data['bulk_action'] === 'cancel') {
                $invoice->update(['status' => 'cancelled']);
                app(BillingService::class)->cancelMassPaysIncluding($invoice);
                Audit::log('invoice.cancelled', $invoice);
            } else {
                $isOverdue = $invoice->due_at?->lt(today()) ?? false;
                $kind = $isOverdue ? 'overdue' : 'reminder';
                $days = $isOverdue ? 0 : max(0, (int) today()->diffInDays($invoice->due_at, false));
                Mail::to($invoice->user)->send(new InvoiceReminder($invoice, $kind, $days));
            }
            $processed++;
        }

        Audit::log('invoice.bulk_action', null, [
            'action' => $data['bulk_action'],
            'selected' => $invoices->count(),
            'processed' => $processed,
            'skipped' => $skipped,
        ]);

        $verb = $data['bulk_action'] === 'cancel' ? 'Cancelled' : 'Sent reminders for';
        $msg = "{$verb} {$processed} ".str('invoice')->plural($processed).'.';
        if ($skipped > 0) {
            $msg .= " {$skipped} skipped (only unpaid invoices apply).";
        }

        return back()->with($processed > 0 ? 'status' : 'error', $msg);
    }

    public function show(Invoice $invoice): View
    {
        return view('admin.invoices.show', ['invoice' => $invoice->load('items', 'payments', 'user', 'topUp', 'creditNotes.issuedBy')]);
    }

    /** Staff correct the number of one paid invoice (owner 2026-12-30). Unique, audited; unpaid and WHMCS invoices have no number of ours. */
    public function number(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->canChangeNumber(), 404);
        $data = $request->validateWithBag('number', [
            'number' => ['required', 'string', 'regex:'.\App\Support\InvoiceNumber::PATTERN, function (string $attribute, mixed $value, \Closure $fail) use ($invoice) {
                if (\App\Support\InvoiceNumber::isUsed((string) $value, $invoice->id)) {
                    $fail('Another invoice already has this number.');
                }
            }],
        ], ['number.regex' => 'Use up to 16 letters, digits, - _ / . or #, without spaces.']);
        $from = $invoice->number;
        $invoice->update(['number' => $data['number']]);
        Audit::log('invoice.number_changed', $invoice, ['from' => $from, 'to' => $data['number']]);

        return back()->with('status', "Invoice number changed from {$from} to {$data['number']}.");
    }

    /** Staff edit an invoice (owner 2026-12-30): see App\Services\Billing\InvoiceEditor for what may change when. */
    public function update(Request $request, Invoice $invoice, InvoiceEditor $editor): RedirectResponse
    {
        abort_unless(InvoiceEditor::canEdit($invoice), 404);
        $data = $request->validateWithBag('edit', [
            'lines' => ['required', 'array', 'max:200'],
            'lines.*.description' => ['required', 'string', 'max:255', 'not_regex:'.InvoiceItem::LINK],
            'lines.*.amount' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'due_at' => ['nullable', 'date_format:Y-m-d', 'after:2020-01-01', 'before:+2 years'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['lines.*.description.required' => 'Write a description for every line.', 'lines.*.description.not_regex' => 'Web addresses are never printed on an invoice: leave them out.']);

        return back()->with('status', $editor->update($invoice, $data) ? $invoice->fresh()->displayNumber().' is saved.' : 'Nothing changed.');
    }

    /** The popup after a service got another domain or plan: put it on the ticked invoice lines too. */
    public function lines(Request $request, InvoiceEditor $editor): RedirectResponse
    {
        $data = $request->validate([
            'pick' => ['nullable', 'array', 'max:20'],
            'pick.*' => ['integer'],
            'text' => ['nullable', 'array', 'max:20'],
            'text.*' => ['nullable', 'string', 'max:255', 'not_regex:'.InvoiceItem::LINK],
        ]);
        $texts = collect($data['text'] ?? [])->only($data['pick'] ?? [])->filter()->all();
        $n = $editor->reword($texts);

        return back()->with('status', $n ? $n.' invoice '.str('line')->plural($n).' changed.' : 'The invoices stay as they are.');
    }

    public function pdf(Invoice $invoice, InvoicePdf $pdf): Response
    {
        abort_if($invoice->isMassPay(), 404);

        return response($pdf->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename($invoice).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function creditNotePdf(Invoice $invoice, CreditNote $creditNote, CreditNotePdf $pdf): Response
    {
        abort_unless($creditNote->invoice_id === $invoice->id, 404);

        return response($pdf->render($creditNote), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename($creditNote).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function refund(Request $request, Invoice $invoice, RefundService $refunds): RedirectResponse
    {
        abort_unless(in_array($invoice->status, ['paid', 'partially_refunded'], true) && $invoice->type === 'tax', 404);

        $data = $request->validateWithBag('refund', [
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', Rule::in(array_keys(CreditNote::METHODS))],
            'reference' => ['required_unless:method,wallet', 'nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'reference.required_unless' => 'Enter the gateway refund ID or bank/UPI reference (leave empty only when crediting wallet).',
        ]);

        try {
            $note = $refunds->issue(
                $invoice,
                $request->user(),
                (float) $data['amount'],
                $data['method'],
                $data['reason'],
                $data['reference'] ?? null
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e->errorBag('refund'); // show it in the refund form, like the request validation above
        }

        return back()->with('status', "Issued credit note {$note->number} for {$note->currency} ".number_format((float) $note->total, 2).'.');
    }

    /** Records an offline payment (bank transfer, cheque, cash) through the same idempotent path as the gateways. */
    public function markPaid(Request $request, Invoice $invoice, BillingService $billing): RedirectResponse
    {
        abort_unless($invoice->status === 'unpaid', 404);
        $data = $request->validate([
            'method' => ['required', Rule::in(array_keys(\App\Models\Payment::RECEIVED_BY))],
            'reference' => ['required', 'string', 'max:80'],
        ]);
        \App\Support\TransactionIds::once($data['reference'], fn () => $billing->markPaid($invoice, 'manual', 'manual-'.$invoice->id.'-'.$data['reference'], $invoice->balance(), $invoice->currency,
            null, ['method' => $data['method'], 'reference' => $data['reference'], 'recorded_by' => $request->user()->id]));
        Audit::log('invoice.marked_paid', $invoice, $data);

        return back()->with('status', 'Payment recorded. The invoice is paid and its services are being activated.');
    }

    /** Staff sent a payment back that came for a closed invoice (refund done at the gateway or bank): takes it off the to-do list. */
    public function refundDone(Request $request, Invoice $invoice, \App\Models\Payment $payment): RedirectResponse
    {
        abort_unless($payment->invoice_id === $invoice->id && $payment->status === 'refund_due', 404);
        $data = $request->validateWithBag('refundDone', ['reference' => ['required', 'string', 'max:80']], ['reference.required' => 'Enter the refund ID or UTR.']);
        $payment->update(['status' => 'refunded', 'payload' => ($payment->payload ?? []) + ['refund_reference' => $data['reference'], 'refunded_by' => $request->user()->id]]);
        Audit::log('payment.refunded', $invoice, ['transaction' => $payment->reference(), 'refund' => $data['reference'], 'amount' => (float) $payment->amount, 'currency' => $payment->currency]);

        return back()->with('status', 'Noted: this payment was sent back to the client.');
    }

    public function cancel(Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->status === 'unpaid', 404);
        $invoice->update(['status' => 'cancelled']);
        app(BillingService::class)->cancelMassPaysIncluding($invoice);
        Audit::log('invoice.cancelled', $invoice);

        return back()->with('status', 'Invoice cancelled.');
    }

    /** Every list filter (kept by Export CSV and the pager). */
    public const FILTERS = ['q', 'status', 'item', 'client', 'gateway', 'date_from', 'date_to', 'due_from', 'due_to', 'paid_from', 'paid_to', 'total_min', 'total_max'];

    /** Payment method filter: our gateways and the WHMCS module names they carry (Advanced search). */
    public const GATEWAYS = ['' => 'Any', 'razorpay' => 'Razorpay', 'stripe' => 'Stripe', 'paypal' => 'PayPal', 'upi' => 'UPI',
        'bank' => 'Bank transfer', 'wallet' => 'Wallet / credit', 'cashfree' => 'Cashfree', 'payu' => 'PayU', 'phonepe' => 'PhonePe', 'dodo' => 'Dodo'];

    private function filteredQuery(Request $request): Builder
    {
        $status = $request->query('status');
        $q = trim(ltrim(trim((string) $request->query('q')), '#'));
        $item = trim((string) $request->query('item'));
        $gateway = array_key_exists((string) $request->query('gateway'), self::GATEWAYS) ? (string) $request->query('gateway') : '';

        return Invoice::with('user')
            ->when($status === 'overdue', fn ($query) => $query->where('status', 'unpaid')->whereDate('due_at', '<', today()))
            // Money that arrived for an invoice already paid or cancelled: it goes back to the client.
            ->when($status === 'refund_due', fn ($query) => $query->whereHas('payments', fn ($p) => $p->where('status', 'refund_due')))
            ->when($status && ! in_array($status, ['overdue', 'refund_due'], true), fn ($query) => $query->where('status', $status))
            // Search box: invoice number or ID, transaction ID of its payment, client email or name, or a line item (domain name, plan) like WHMCS.
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('number', 'like', "%{$q}%")->orWhere('id', Invoice::idFromNumber($q) ?? -1)->orPaidWith($q)
                ->orWhere('legacy_whmcs_invoice_id', ctype_digit($q) ? (int) $q : -1)
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))
                ->orWhereHas('items', fn ($i) => $i->where('description', 'like', "%{$q}%"))))
            ->when($item !== '', fn ($query) => $query->whereHas('items', fn ($i) => $i->where('description', 'like', "%{$item}%")))
            ->tap(fn ($query) => AdminTable::client($query, $request->query('client')))
            ->when($gateway !== '', fn ($query) => $query->whereHas('payments', fn ($p) => $p->where(fn ($w) => $w
                ->where('gateway', 'like', "%{$gateway}%")
                ->orWhere('payload', 'like', '%"whmcs_gateway":"%'.$gateway.'%')
                ->when($gateway === 'wallet', fn ($x) => $x->orWhere('payload', 'like', '%"whmcs_gateway":"credit%')))))
            ->tap(fn ($query) => AdminTable::dateRange($query, $request, 'created_at', 'date'))
            ->tap(fn ($query) => AdminTable::dateRange($query, $request, 'due_at', 'due'))
            ->tap(fn ($query) => AdminTable::dateRange($query, $request, 'paid_at', 'paid'))
            ->tap(fn ($query) => AdminTable::amountRange($query, $request, 'total', 'total'))
            ->latest('id');
    }

    /** Totals of the filtered list: how many invoices, and the amount per currency, paid and unpaid. */
    private function summary(Request $request): array
    {
        $rows = $this->filteredQuery($request)->reorder()->setEagerLoads([])
            ->selectRaw('currency, status, type, count(*) as n, sum(total) as amount')->groupBy('currency', 'status', 'type')->get();
        $sales = $rows->where('type', '!=', 'topup'); // wallet funds are counted when they pay an invoice

        return [
            'count' => (int) $rows->sum('n'),
            'byStatus' => $rows->groupBy('status')->map(fn ($r) => (int) $r->sum('n'))->sortDesc()->all(),
            'byCurrency' => $sales->groupBy('currency')->map(fn ($r) => [
                'total' => round((float) $r->sum('amount'), 2),
                'paid' => round((float) $r->whereIn('status', \App\Services\Reports\SalesReport::SOLD)->sum('amount'), 2), // refunded ones were paid too
                'unpaid' => round((float) $r->where('status', 'unpaid')->sum('amount'), 2),
            ])->all(),
        ];
    }
}
