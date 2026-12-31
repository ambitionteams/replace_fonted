<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Dodo Payments hosted Checkout Sessions (INR, USD, EUR: global cards, Apple Pay, Google Pay, wallets).
 * Uses Standard Webhooks verification (webhook-id, webhook-timestamp, webhook-signature) and server-side lookup on return.
 */
class DodoGateway implements PaymentGateway
{
    private const TOLERANCE = 300;

    public function __construct(private readonly PaymentGatewaySettings $settings) {}

    public function key(): string
    {
        return 'dodo';
    }

    public function label(): string
    {
        return 'Dodo Payments';
    }

    public function methods(): string
    {
        return 'Global cards, Apple Pay, Google Pay & local wallets';
    }

    public function available(): bool
    {
        return $this->settings->isEnabled('dodo') && filled($this->settings->dodoApiKey());
    }

    public function supports(string $currency): bool
    {
        return in_array(strtoupper($currency), ['INR', 'USD', 'EUR'], true);
    }

    public function baseUrl(): string
    {
        return $this->settings->isTestMode('dodo')
            ? 'https://test.dodopayments.com'
            : 'https://live.dodopayments.com';
    }

    public function begin(Invoice $invoice): Response
    {
        $amount = RazorpayGateway::minor($invoice->balance());
        $productId = $this->settings->dodoProductId() ?: 'invoice';

        $res = Http::withToken((string) $this->settings->dodoApiKey())->timeout(15)
            ->post($this->baseUrl().'/checkouts', [
                'billing_currency' => strtoupper($invoice->currency),
                'customer' => ['email' => $invoice->user->email, 'name' => $invoice->user->name],
                'return_url' => route('invoices.dodo.return', $invoice),
                'metadata' => [
                    'invoice_id' => (string) $invoice->id,
                    'invoice_number' => $invoice->displayNumber(),
                ],
                'product_cart' => [[
                    'product_id' => $productId,
                    'quantity' => 1,
                    'amount' => $amount,
                ]],
            ])->throw()->json();

        $sessionId = (string) ($res['session_id'] ?? $res['payment_id'] ?? '');
        $url = (string) ($res['checkout_url'] ?? $res['payment_link'] ?? '');
        if ($url === '') {
            throw new RuntimeException('Dodo Payments did not return a checkout URL.');
        }

        Payment::create([
            'invoice_id' => $invoice->id,
            'gateway' => $this->key(),
            'gateway_order_id' => $sessionId !== '' ? $sessionId : null,
            'currency' => $invoice->currency,
            'amount' => $invoice->balance(),
            'status' => 'created',
        ]);

        return redirect()->away($url);
    }

    public function payment(string $id): array
    {
        return Http::withToken((string) $this->settings->dodoApiKey())->timeout(15)
            ->get($this->baseUrl().'/payments/'.rawurlencode($id))
            ->throw()->json();
    }

    /**
     * Standard Webhooks signature check:
     * Signed payload = "{webhook-id}.{webhook-timestamp}.{raw-body}", base64 HMAC-SHA256 with decoded whsec_ key.
     */
    public function verifyWebhook(string $body, string $webhookId, string $timestamp, string $signatureHeader): bool
    {
        $secret = (string) $this->settings->dodoWebhookSecret();
        $ts = (int) $timestamp;
        if ($secret === '' || $webhookId === '' || ! $ts || abs(time() - $ts) > self::TOLERANCE) {
            return false;
        }

        $key = str_starts_with($secret, 'whsec_')
            ? (base64_decode(substr($secret, 6), true) ?: $secret)
            : $secret;

        $expected = base64_encode(hash_hmac('sha256', "{$webhookId}.{$timestamp}.{$body}", $key, true));

        foreach (preg_split('/\s+/', trim($signatureHeader)) ?: [] as $part) {
            if (str_starts_with($part, 'v1,') && hash_equals($expected, substr($part, 3))) {
                return true;
            }
        }

        return false;
    }

    /** @return array{ok:bool, message:string} */
    public function testConnection(): array
    {
        $key = $this->settings->dodoApiKey();
        if (! $key) {
            return ['ok' => false, 'message' => 'Save your Dodo Payments API Key first.'];
        }

        try {
            $res = Http::withToken($key)->timeout(10)->get($this->baseUrl().'/products', ['page_size' => 1]);
            if ($res->successful()) {
                $env = $this->settings->isTestMode('dodo') ? 'Test/Sandbox' : 'Live';

                return ['ok' => true, 'message' => "Dodo Payments ({$env}) API verified (HTTP {$res->status()})."];
            }

            return ['ok' => false, 'message' => 'Dodo Payments returned HTTP '.$res->status().': '.($res->json('message') ?? 'Check API Key and Test Mode.')];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Could not reach Dodo Payments: '.\App\Support\ErrorText::of($e)];
        }
    }
}
