<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\UsdtPayment;
use App\Services\Auth\Totp;
use App\Services\Billing\BillingService;
use App\Services\Usdt\UsdtPayments;
use App\Services\Usdt\UsdtSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Paying in USDT: choose the network, send the exact amount to our address, and the page confirms it by itself. */
class UsdtController extends Controller
{
    use Concerns;

    public function __construct(private readonly UsdtPayments $payments, private readonly UsdtSettings $settings) {}

    /** POST: add funds to the wallet. */
    public function store(Request $request, BillingService $billing): RedirectResponse
    {
        abort_unless($this->settings->enabled(), 404);
        $data = $request->validate([
            'network' => ['required', Rule::in(array_keys($this->settings->addresses()))],
            'amount' => ['required', 'numeric', 'min:'.$this->settings->minimum(), 'max:'.config('usdt.max_amount')],
        ], [
            'network.required' => 'Choose the network you send from.',
            'amount.min' => 'The smallest amount is '.$this->settings->minimum().' USDT.',
        ]);
        $user = $request->user();

        return redirect()->route('dashboard.usdt.show', $this->payments->forWallet($user, $data['network'], (float) $data['amount'], $user->wallet_currency ?? $billing->currencyFor($user)));
    }

    /** GET: choose the network for an invoice. */
    public function invoice(Invoice $invoice): View|RedirectResponse
    {
        $this->own($invoice);
        if ($invoice->status !== 'unpaid' || ! $this->settings->enabled()) {
            return redirect()->route('dashboard.invoices.show', $invoice);
        }

        return view('dashboard.usdt.invoice', ['invoice' => $invoice, 'usdt' => $this->payments->usdtFor($invoice), 'networks' => array_keys($this->settings->addresses())]);
    }

    public function storeInvoice(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->own($invoice);
        abort_unless($invoice->status === 'unpaid' && $this->settings->enabled(), 404);
        $data = $request->validate(['network' => ['required', Rule::in(array_keys($this->settings->addresses()))]], ['network.required' => 'Choose the network you send from.']);

        return redirect()->route('dashboard.usdt.show', $this->payments->forInvoice($invoice, $data['network']));
    }

    public function show(UsdtPayment $payment, Totp $qr): View
    {
        $this->own($payment);

        return view('dashboard.usdt.show', ['payment' => $payment->load('invoice'), 'qr' => $payment->isOpen() ? $qr->qrSvg($payment->address, 208) : null]);
    }

    /** Asked by the open page every few seconds. */
    public function status(UsdtPayment $payment): JsonResponse
    {
        $this->own($payment);
        if ($payment->isOpen()) {
            $this->payments->checkSoon();
        }

        return response()->json(['status' => $payment->refresh()->status]);
    }

    public function claim(Request $request, UsdtPayment $payment): RedirectResponse
    {
        $this->own($payment);
        $data = $request->validate(['tx' => ['required', 'string', 'max:80']], ['tx.required' => 'Paste the transaction ID.']);

        return redirect()->route('dashboard.usdt.show', $payment)->with('status', $this->payments->claim($payment, $data['tx']));
    }
}
