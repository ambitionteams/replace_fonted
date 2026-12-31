<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Stripe Checkout (USD / EUR cards for international customers: every active currency except INR, which is Razorpay's). begin() opens a hosted Checkout Session; the
 * return URL re-reads the session from Stripe (never trusting the query string) and the
 * checkout.session.completed webhook is the safety net.
 */
class StripeGateway implements PaymentGateway
{
    private const API = 'https://api.stripe.com/v1';

    /** Seconds a webhook timestamp may be old. */
    private const TOLERANCE = 300;

    public function __construct(private readonly PaymentGatewaySettings $settings) {}

    public function key(): string
    {
        return 'stripe';
    }

    public function label(): string
    {
        return 'Stripe';
    }

    public function methods(): string
    {
        return 'Visa, Mastercard, American Express and wallets';
    }

    public function available(): bool
    {
        return $this->settings->isEnabled('stripe') && filled($this->settings->stripeSecret());
    }

    public function supports(string $currency): bool
    {
        return in_array(strtoupper($currency), app(\App\Services\Billing\TaxCalculator::class)->foreignCurrencies(), true);
    }

    public function begin(Invoice $invoice): Response
    {
        $session = Http::withToken((string) $this->settings->stripeSecret())->asForm()->timeout(15)
            ->post(self::API.'/checkout/sessions', [
                'mode' => 'payment',
                'client_reference_id' => (string) $invoice->id,
                'customer_email' => $invoice->user->email,
                'success_url' => route('invoices.stripe.return', $invoice).'?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => route('dashboard.invoices.show', $invoice),
                'metadata' => ['invoice_id' => (string) $invoice->id],
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => strtolower($invoice->currency),
                        'unit_amount' => RazorpayGateway::minor($invoice->balance()),
                        'product_data' => ['name' => config('ambition.brand').' '.$invoice->displayNumber()],
                    ],
                ]],
            ])->throw()->json();

        Payment::create([
            'invoice_id' => $invoice->id, 'gateway' => $this->key(), 'gateway_order_id' => $session['id'],
            'currency' => $invoice->currency, 'amount' => $invoice->balance(), 'status' => 'created',
        ]);

        return redirect()->away($session['url']);
    }

    public function session(string $id): array
    {
        return Http::withToken((string) $this->settings->stripeSecret())->timeout(15)
            ->get(self::API.'/checkout/sessions/'.rawurlencode($id))->throw()->json();
    }

    /** Stripe-Signature: "t=<unix>,v1=<hmac>"; HMAC-SHA256 of "<t>.<raw body>" with the endpoint secret. */
    public function verifyWebhook(string $body, string $header): bool
    {
        $secret = (string) $this->settings->stripeWebhookSecret();
        $parts = [];
        foreach (explode(',', $header) as $pair) {
            [$k, $v] = array_pad(explode('=', trim($pair), 2), 2, '');
            $parts[$k][] = $v;
        }
        $t = (int) ($parts['t'][0] ?? 0);
        if ($secret === '' || ! $t || abs(time() - $t) > self::TOLERANCE) {
            return false;
        }
        $expected = hash_hmac('sha256', $t.'.'.$body, $secret);

        foreach ($parts['v1'] ?? [] as $sig) {
            if (hash_equals($expected, $sig)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{ok:bool, message:string} */
    public function testConnection(): array
    {
        $secret = $this->settings->stripeSecret();
        if (! $secret) {
            return ['ok' => false, 'message' => 'Save your Stripe Secret Key first.'];
        }

        try {
            $res = Http::withToken($secret)->timeout(10)->get(self::API.'/balance');
            if ($res->successful()) {
                return ['ok' => true, 'message' => 'Stripe API credentials verified (HTTP '.$res->status().').'];
            }

            return ['ok' => false, 'message' => 'Stripe returned HTTP '.$res->status().': '.$res->json('error.message', 'Check your Secret Key.')];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Could not reach Stripe: '.\App\Support\ErrorText::of($e)];
        }
    }
}
