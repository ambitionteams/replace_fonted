<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Billing\BillingService;
use App\Services\Billing\CreditNotePdf;
use App\Services\Billing\InvoicePdf;
use App\Services\Billing\WalletService;
use App\Services\Payments\GatewayManager;
use Illuminate\Http\RedirectResponse;
use App\Support\ClientSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Invoice list, the GST tax invoice (print / save as PDF), and paying an invoice with a gateway. */
class InvoiceController extends Controller
{
    use Concerns;

    public function __construct(private readonly BillingService $billing, private readonly GatewayManager $gateways) {}

    public function index(Request $request): View
    {
        $q = ClientSearch::term($request->query('q'));

        return view('dashboard.invoices.index', [
            'q' => $q,
            'invoices' => ClientSearch::invoices($request->user()->invoices()->where(fn ($w) => $w->billable()->orWhere('type', 'topup')->orWhere('status', 'unpaid')), $q)
                ->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function show(Invoice $invoice): View
    {
        $this->own($invoice);
        $invoice->load('items', 'payments', 'topUp', 'creditNotes');

        return view('dashboard.invoices.show', [
            'invoice' => $invoice,
            'gateways' => $invoice->status === 'unpaid' ? $this->gateways->forCurrency($invoice->currency) : [],
            'walletPrice' => $walletPrice = $invoice->status === 'unpaid' ? app(WalletService::class)->priceOf($invoice) : 0.0,
            'walletCanPay' => $invoice->status === 'unpaid' && app(WalletService::class)->canPay($invoice->user, $walletPrice, $invoice->currency),
        ]);
    }

    public function pdf(Invoice $invoice, InvoicePdf $pdf): Response
    {
        $this->own($invoice);
        abort_if($invoice->isMassPay(), 404);

        return response($pdf->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename($invoice).'"',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function creditNotePdf(Invoice $invoice, CreditNote $creditNote, CreditNotePdf $pdf): Response
    {
        $this->own($invoice);
        abort_unless($creditNote->invoice_id === $invoice->id, 404);

        return response($pdf->render($creditNote), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename($creditNote).'"',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /** "Pay all": one combined payment for every unpaid invoice in the billing currency, then its payment page. */
    public function payAll(Request $request): RedirectResponse
    {
        $user = $request->user();
        $currency = $request->validate(['currency' => ['nullable', 'string', 'size:3']])['currency'] ?? $this->billing->currencyFor($user);
        $invoice = $this->billing->massPay($user, strtoupper($currency));

        if (! $invoice) {
            return redirect()->route('dashboard.invoices')->with('status', 'Nothing to pay. You are all paid up.');
        }

        return redirect()->route('dashboard.invoices.show', $invoice)->with('status', $invoice->isMassPay()
            ? 'One payment for '.$invoice->items()->count().' invoices. Each invoice is marked paid and gets its own number.'
            : 'You have one unpaid invoice: pay it here.');
    }

    public function pay(Request $request, Invoice $invoice): Response
    {
        $this->own($invoice);
        abort_unless($invoice->status === 'unpaid', 404);
        $data = $request->validate(['gateway' => ['required', Rule::in([...array_keys($this->gateways->forCurrency($invoice->currency)), 'wallet'])]]);

        if ($data['gateway'] === 'wallet') {
            $wallet = app(WalletService::class);
            if (! $wallet->canPay($request->user(), $wallet->priceOf($invoice), $invoice->currency)) {
                return back()->withErrors(['gateway' => 'Your wallet balance is not enough for this invoice.']);
            }
            $wallet->payInvoice($invoice);

            return redirect()->route('dashboard.invoices.show', $invoice)->with('status', 'Paid from your wallet. Thank you.');
        }

        try {
            return $this->gateways->find($data['gateway'], $invoice->currency)->begin($invoice);
        } catch (Throwable $e) {
            Log::error('Could not start payment.', ['invoice' => $invoice->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'We could not reach the payment gateway. Please try again in a minute.');
        }
    }

    /** Razorpay Checkout posts the payment id and signature here when the customer completes payment. */
    public function razorpayCallback(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->own($invoice);
        $data = $request->validate([
            'razorpay_payment_id' => ['required', 'string', 'max:64'],
            'razorpay_order_id' => ['required', 'string', 'max:64'],
            'razorpay_signature' => ['required', 'string', 'max:128'],
        ]);

        $attempt = Payment::where(['invoice_id' => $invoice->id, 'gateway' => 'razorpay', 'gateway_order_id' => $data['razorpay_order_id']])->first();
        if (! $attempt || ! $this->gateways->razorpay()->verifyPayment($data['razorpay_order_id'], $data['razorpay_payment_id'], $data['razorpay_signature'])) {
            return redirect()->route('dashboard.invoices.show', $invoice)->with('error', 'We could not verify that payment. If money left your account, contact billing and we will sort it out.');
        }

        $invoice = $this->billing->markPaid($invoice, 'razorpay', $data['razorpay_payment_id'], (float) $attempt->amount, $attempt->currency, $data['razorpay_order_id'], $data);

        return $this->paid($invoice);
    }

    /** Stripe sends the customer back here; the session is re-read from Stripe, never trusted from the URL. */
    public function stripeReturn(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->own($invoice);
        $id = (string) $request->query('session_id');
        abort_unless(Payment::where(['invoice_id' => $invoice->id, 'gateway' => 'stripe', 'gateway_order_id' => $id])->exists(), 404);

        try {
            $session = $this->gateways->stripe()->session($id);
        } catch (Throwable) {
            return redirect()->route('dashboard.invoices.show', $invoice)->with('error', 'We are confirming your payment with Stripe. Refresh this page in a minute.');
        }

        if (($session['payment_status'] ?? null) === 'paid' && (string) ($session['metadata']['invoice_id'] ?? '') === (string) $invoice->id) {
            $invoice = $this->billing->markPaid($invoice, 'stripe', $session['payment_intent'] ?? $session['id'], $session['amount_total'] / 100, strtoupper($session['currency']), $session['id'], ['session' => $session['id']]);
        }

        return $this->paid($invoice);
    }

    /** Dodo Payments sends the customer back here; the payment is re-read from Dodo via API. */
    public function dodoReturn(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->own($invoice);
        abort_unless(Payment::where(['invoice_id' => $invoice->id, 'gateway' => 'dodo'])->exists(), 404);

        $paymentId = (string) ($request->query('payment_id') ?: $request->query('session_id'));
        if ($paymentId !== '' && ! $invoice->isPaid()) {
            try {
                $payment = $this->gateways->dodo()->payment($paymentId);
                if (($payment['status'] ?? null) === 'succeeded'
                    && (string) ($payment['metadata']['invoice_id'] ?? '') === (string) $invoice->id) {
                    $amountMinor = (float) ($payment['total_amount'] ?? $payment['amount'] ?? 0);
                    $invoice = $this->billing->markPaid(
                        $invoice,
                        'dodo',
                        (string) ($payment['payment_id'] ?? $paymentId),
                        $amountMinor / 100,
                        strtoupper((string) ($payment['currency'] ?? $invoice->currency)),
                        $payment['checkout_session_id'] ?? null,
                        ['payment_id' => $paymentId]
                    );
                }
            } catch (Throwable) {
                return redirect()->route('dashboard.invoices.show', $invoice)
                    ->with('error', 'We are confirming your payment with Dodo Payments. Refresh this page in a minute.');
            }
        }

        return $this->paid($invoice);
    }

    /** Test-mode simulator: never reachable when APP_ENV=production. */
    public function testComplete(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->own($invoice);
        abort_unless(isset($this->gateways->forCurrency($invoice->currency)['test']), 404);
        $outcome = $request->validate(['outcome' => ['required', Rule::in(['success', 'failure'])]])['outcome'];

        if ($outcome === 'failure') {
            Payment::create(['invoice_id' => $invoice->id, 'gateway' => 'test', 'currency' => $invoice->currency, 'amount' => $invoice->balance(), 'status' => 'failed', 'payload' => ['simulated' => true]]);

            return redirect()->route('dashboard.invoices.show', $invoice)->with('error', 'The simulated payment failed. Nothing was charged; you can try again.');
        }

        if ($invoice->isPaid()) {
            return $this->paid($invoice); // pressed twice: one simulated payment, not a second one to refund
        }
        $invoice = $this->billing->markPaid($invoice, 'test', 'test_'.Str::lower(Str::random(20)), $invoice->balance(), $invoice->currency, null, ['simulated' => true]);

        return $this->paid($invoice);
    }

    private function paid(Invoice $invoice): RedirectResponse
    {
        $redirect = redirect()->route('dashboard.invoices.show', $invoice);

        return $invoice->isPaid()
            ? $redirect->with('status', 'Payment received, thank you. Invoice '.$invoice->displayNumber().' is ready to print or save as PDF.')
            : $redirect->with('error', 'We have not received this payment yet. If money left your account, it will show here within a few minutes.');
    }
}
