<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Billing\BillingService;
use App\Services\Payments\GatewayManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Gateway webhooks (CSRF-exempt, signature-verified). They catch payments whose browser never came back.
 * BillingService::markPaid() is idempotent, so a webhook arriving after the callback changes nothing.
 */
class WebhookController extends Controller
{
    public function __construct(private readonly BillingService $billing, private readonly GatewayManager $gateways) {}

    public function razorpay(Request $request): JsonResponse
    {
        if (! $this->gateways->razorpay()->verifyWebhook($request->getContent(), (string) $request->header('X-Razorpay-Signature'))) {
            return response()->json(['error' => 'invalid signature'], 400);
        }

        $event = $request->json()->all();
        $payment = $event['payload']['payment']['entity'] ?? null;

        if (in_array($event['event'] ?? null, ['payment.captured', 'order.paid'], true) && $payment && ($payment['status'] ?? null) === 'captured') {
            $attempt = Payment::where(['gateway' => 'razorpay', 'gateway_order_id' => $payment['order_id'] ?? null])->first();
            if ($attempt) {
                $this->billing->markPaid($attempt->invoice, 'razorpay', $payment['id'], $payment['amount'] / 100, $payment['currency'], $payment['order_id'], $payment);
            }
        }

        return response()->json(['ok' => true]);
    }

    public function stripe(Request $request): JsonResponse
    {
        if (! $this->gateways->stripe()->verifyWebhook($request->getContent(), (string) $request->header('Stripe-Signature'))) {
            return response()->json(['error' => 'invalid signature'], 400);
        }

        $event = $request->json()->all();
        $session = $event['data']['object'] ?? [];

        if (in_array($event['type'] ?? null, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)
            && ($session['payment_status'] ?? null) === 'paid'
            && ($invoice = Invoice::find($session['metadata']['invoice_id'] ?? null))) {
            $this->billing->markPaid($invoice, 'stripe', $session['payment_intent'] ?? $session['id'], $session['amount_total'] / 100, strtoupper($session['currency']), $session['id'], ['session' => $session['id']]);
        }

        return response()->json(['ok' => true]);
    }
}
