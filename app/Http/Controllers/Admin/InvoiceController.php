<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\Billing\BillingService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $q = trim((string) $request->query('q'));

        return view('admin.invoices.index', [
            'q' => $q,
            'invoices' => Invoice::with('user')
                ->when($status === 'overdue', fn ($query) => $query->where('status', 'unpaid')->whereDate('due_at', '<', today()))
                ->when($status && $status !== 'overdue', fn ($query) => $query->where('status', $status))
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('number', 'like', "%{$q}%")->orWhere('id', ctype_digit($q) ? (int) $q : -1)
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%"))))
                ->latest('id')->paginate(50)->withQueryString(),
        ]);
    }

    public function show(Invoice $invoice): View
    {
        return view('admin.invoices.show', ['invoice' => $invoice->load('items', 'payments', 'user')]);
    }

    /** Records an offline payment (bank transfer, cheque, cash) through the same idempotent path as the gateways. */
    public function markPaid(Request $request, Invoice $invoice, BillingService $billing): RedirectResponse
    {
        abort_unless($invoice->status === 'unpaid', 404);
        $data = $request->validate([
            'method' => ['required', Rule::in(['bank', 'upi', 'cheque', 'cash'])],
            'reference' => ['required', 'string', 'max:80'],
        ]);
        $billing->markPaid($invoice, 'manual', 'manual-'.$invoice->id.'-'.$data['reference'], (float) $invoice->total, $invoice->currency,
            null, ['method' => $data['method'], 'reference' => $data['reference'], 'recorded_by' => $request->user()->id]);
        Audit::log('invoice.marked_paid', $invoice, $data);

        return back()->with('status', 'Payment recorded. The invoice is paid and its services are being activated.');
    }

    public function cancel(Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->status === 'unpaid', 404);
        $invoice->update(['status' => 'cancelled']);
        Audit::log('invoice.cancelled', $invoice);

        return back()->with('status', 'Invoice cancelled.');
    }
}
