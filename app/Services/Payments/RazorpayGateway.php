<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

/**
 * Razorpay Standard Checkout (INR: UPI, RuPay, cards, net banking, wallets).
 * begin() creates a Razorpay order for the invoice total; the checkout modal posts back a signature that
 * RazorpayGateway::verifyPayment() checks. The payment.captured webhook is the safety net.
 */
class RazorpayGateway implements PaymentGateway
{
    private const API = 'https://api.razorpay.com/v1';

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
        return filled(config('services.razorpay.key_id')) && filled(config('services.razorpay.key_secret'));
    }

    public function supports(string $currency): bool
    {
        return $currency === 'INR';
    }

    public function begin(Invoice $invoice): Response
    {
        $order = Http::withBasicAuth(config('services.razorpay.key_id'), config('services.razorpay.key_secret'))
            ->timeout(15)
            ->post(self::API.'/orders', [
                'amount' => self::minor($invoice->total),
                'currency' => $invoice->currency,
                'receipt' => 'invoice-'.$invoice->id,
                'notes' => ['invoice_id' => (string) $invoice->id],
            ])->throw()->json();

        Payment::create([
            'invoice_id' => $invoice->id, 'gateway' => $this->key(), 'gateway_order_id' => $order['id'],
            'currency' => $invoice->currency, 'amount' => $invoice->total, 'status' => 'created',
        ]);

        return response()->view('billing.pay-razorpay', [
            'invoice' => $invoice,
            'options' => [
                'key' => config('services.razorpay.key_id'),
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
        $expected = hash_hmac('sha256', $orderId.'|'.$paymentId, (string) config('services.razorpay.key_secret'));

        return hash_equals($expected, $signature);
    }

    /** X-Razorpay-Signature: HMAC-SHA256 of the raw body with the webhook secret. */
    public function verifyWebhook(string $body, string $signature): bool
    {
        $secret = (string) config('services.razorpay.webhook_secret');

        return $secret !== '' && hash_equals(hash_hmac('sha256', $body, $secret), $signature);
    }

    public static function minor(float|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
