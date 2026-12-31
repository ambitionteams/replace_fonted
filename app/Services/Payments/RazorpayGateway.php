<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Razorpay Standard Checkout (INR: UPI, RuPay, cards, net banking, wallets).
 * begin() creates a Razorpay order for what is left to pay on the invoice; the checkout modal posts back a signature that
 * RazorpayGateway::verifyPayment() checks. The payment.captured webhook is the safety net.
 */
class RazorpayGateway implements PaymentGateway
{
    private const API = 'https://api.razorpay.com/v1';

    public function __construct(private readonly PaymentGatewaySettings $settings) {}

    public function key(): string
    {
        return 'razorpay';
    }

    public function label(): string
    {
        return 'Razorpay';
    }

    public function methods(): string
    {
        return 'UPI, RuPay, cards, net banking and wallets';
    }

    public function available(): bool
    {
        return $this->settings->isEnabled('razorpay')
            && filled($this->settings->razorpayKeyId())
            && filled($this->settings->razorpayKeySecret());
    }

    public function supports(string $currency): bool
    {
        return strtoupper($currency) === 'INR';
    }

    public function begin(Invoice $invoice): Response
    {
        $keyId = (string) $this->settings->razorpayKeyId();
        $keySecret = (string) $this->settings->razorpayKeySecret();

        $order = Http::withBasicAuth($keyId, $keySecret)
            ->timeout(15)
            ->post(self::API.'/orders', [
                'amount' => self::minor($invoice->balance()),
                'currency' => $invoice->currency,
                'receipt' => 'invoice-'.$invoice->id,
                'notes' => ['invoice_id' => (string) $invoice->id],
            ])->throw()->json();

        Payment::create([
            'invoice_id' => $invoice->id, 'gateway' => $this->key(), 'gateway_order_id' => $order['id'],
            'currency' => $invoice->currency, 'amount' => $invoice->balance(), 'status' => 'created',
        ]);

        return response()->view('billing.pay-razorpay', [
            'invoice' => $invoice,
            'options' => [
                'key' => $keyId,
                'order_id' => $order['id'],
                'amount' => $order['amount'],
                'currency' => $order['currency'],
                'name' => config('ambition.brand'),
                'description' => $invoice->displayNumber(),
                'prefill' => ['name' => $invoice->user->name, 'email' => $invoice->user->email, 'contact' => (string) $invoice->user->phone],
                'theme' => ['color' => '#2563EB'],
            ],
        ]);
    }

    /** Checkout handler signature: HMAC-SHA256 of "order_id|payment_id" with the key secret. */
    public function verifyPayment(string $orderId, string $paymentId, string $signature): bool
    {
        $expected = hash_hmac('sha256', $orderId.'|'.$paymentId, (string) $this->settings->razorpayKeySecret());

        return hash_equals($expected, $signature);
    }

    /** X-Razorpay-Signature: HMAC-SHA256 of the raw body with the webhook secret. */
    public function verifyWebhook(string $body, string $signature): bool
    {
        $secret = (string) $this->settings->razorpayWebhookSecret();

        return $secret !== '' && hash_equals(hash_hmac('sha256', $body, $secret), $signature);
    }

    /** @return array{ok:bool, message:string} */
    public function testConnection(): array
    {
        $keyId = $this->settings->razorpayKeyId();
        $keySecret = $this->settings->razorpayKeySecret();
        if (! $keyId || ! $keySecret) {
            return ['ok' => false, 'message' => 'Save Razorpay Key ID and Key Secret first.'];
        }

        try {
            $res = Http::withBasicAuth($keyId, $keySecret)->timeout(10)->get(self::API.'/orders', ['count' => 1]);
            if ($res->successful()) {
                return ['ok' => true, 'message' => 'Razorpay API credentials verified (HTTP '.$res->status().').'];
            }

            return ['ok' => false, 'message' => 'Razorpay returned HTTP '.$res->status().': '.$res->json('error.description', 'Check Key ID and Key Secret.')];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Could not reach Razorpay: '.\App\Support\ErrorText::of($e)];
        }
    }

    public static function minor(float|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
