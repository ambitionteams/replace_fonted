<?php

namespace App\Services\Payments;

use App\Models\SiteSetting;
use App\Services\Brand\BrandService;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Admin-managed payment gateway settings stored in site_settings, with config/services.php (.env) fallback.
 * All API secrets and webhook secrets are encrypted at rest and write-only (never returned to Blade views or forms).
 */
class PaymentGatewaySettings
{
    public function __construct(private readonly BrandService $brand) {}

    public function isEnabled(string $gateway): bool
    {
        $saved = $this->brand->saved();
        $key = "pg_{$gateway}_enabled";
        if (array_key_exists($key, $saved)) {
            return $saved[$key] === '1';
        }

        // Backward-compatible default: online gateways stay enabled if their env keys exist; offline stays off until enabled.
        return $gateway !== 'offline';
    }

    public function isTestMode(string $gateway): bool
    {
        $saved = $this->brand->saved();
        $key = "pg_{$gateway}_test_mode";
        if (array_key_exists($key, $saved)) {
            return $saved[$key] === '1';
        }

        return (bool) config("services.{$gateway}.test_mode", false);
    }

    public function razorpayKeyId(): ?string
    {
        return $this->plain('pg_razorpay_key_id', 'services.razorpay.key_id');
    }

    public function razorpayKeySecret(): ?string
    {
        return $this->secret('pg_razorpay_key_secret', 'services.razorpay.key_secret');
    }

    public function razorpayWebhookSecret(): ?string
    {
        return $this->secret('pg_razorpay_webhook_secret', 'services.razorpay.webhook_secret');
    }

    public function stripeSecret(): ?string
    {
        return $this->secret('pg_stripe_secret', 'services.stripe.secret');
    }

    public function stripeWebhookSecret(): ?string
    {
        return $this->secret('pg_stripe_webhook_secret', 'services.stripe.webhook_secret');
    }

    public function dodoApiKey(): ?string
    {
        return $this->secret('pg_dodo_api_key', 'services.dodo.api_key');
    }

    public function dodoWebhookSecret(): ?string
    {
        return $this->secret('pg_dodo_webhook_secret', 'services.dodo.webhook_secret');
    }

    public function dodoProductId(): ?string
    {
        return $this->plain('pg_dodo_product_id', 'services.dodo.product_id');
    }

    /** @return array{enabled:bool, title:string, upi_id:string, bank_details:string, instructions:string} */
    public function offlineDetails(): array
    {
        $saved = $this->brand->saved();
        $title = trim((string) ($saved['pg_offline_title'] ?? '')) ?: 'Bank transfer / UPI';
        $upiId = trim((string) ($saved['pg_offline_upi_id'] ?? ''));
        $bankDetails = trim((string) ($saved['pg_offline_bank_details'] ?? ''));
        $instructions = trim((string) ($saved['pg_offline_instructions'] ?? ''));

        $enabled = $this->isEnabled('offline') && ($upiId !== '' || $bankDetails !== '' || $instructions !== '');

        return [
            'enabled' => $enabled,
            'title' => $title,
            'upi_id' => $upiId,
            'bank_details' => $bankDetails,
            'instructions' => $instructions,
        ];
    }

    /**
     * UI-safe gateway form state (booleans & public IDs only — never raw secrets).
     *
     * @return array<string, array<string, mixed>>
     */
    public function form(): array
    {
        $saved = $this->brand->saved();
        $offline = $this->offlineDetails();

        return [
            'razorpay' => [
                'enabled' => $this->isEnabled('razorpay'),
                'key_id' => (string) ($this->razorpayKeyId() ?? ''),
                'has_key_secret' => filled($this->razorpayKeySecret()),
                'key_secret_saved' => ! empty($saved['pg_razorpay_key_secret']),
                'has_webhook_secret' => filled($this->razorpayWebhookSecret()),
                'webhook_secret_saved' => ! empty($saved['pg_razorpay_webhook_secret']),
                'configured' => filled($this->razorpayKeyId()) && filled($this->razorpayKeySecret()),
            ],
            'stripe' => [
                'enabled' => $this->isEnabled('stripe'),
                'has_secret' => filled($this->stripeSecret()),
                'secret_saved' => ! empty($saved['pg_stripe_secret']),
                'has_webhook_secret' => filled($this->stripeWebhookSecret()),
                'webhook_secret_saved' => ! empty($saved['pg_stripe_webhook_secret']),
                'configured' => filled($this->stripeSecret()),
            ],
            'dodo' => [
                'enabled' => $this->isEnabled('dodo'),
                'test_mode' => $this->isTestMode('dodo'),
                'product_id' => (string) ($this->dodoProductId() ?? ''),
                'has_api_key' => filled($this->dodoApiKey()),
                'api_key_saved' => ! empty($saved['pg_dodo_api_key']),
                'has_webhook_secret' => filled($this->dodoWebhookSecret()),
                'webhook_secret_saved' => ! empty($saved['pg_dodo_webhook_secret']),
                'configured' => filled($this->dodoApiKey()),
            ],
            'offline' => [
                'enabled' => $this->isEnabled('offline'),
                'title' => $offline['title'],
                'upi_id' => $offline['upi_id'],
                'bank_details' => $offline['bank_details'],
                'instructions' => $offline['instructions'],
                'configured' => $offline['upi_id'] !== '' || $offline['bank_details'] !== '' || $offline['instructions'] !== '',
            ],
        ];
    }

    /**
     * Persists plain settings and encrypted write-only secrets for a gateway, then flushes BrandService cache.
     *
     * @param  array<string, string|null>  $plain
     * @param  array<string, string|null>  $secrets
     * @param  list<string>  $clear
     */
    public function save(array $plain, array $secrets = [], array $clear = []): void
    {
        foreach ($plain as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => is_string($value) ? trim($value) : ($value ?? '')]);
        }

        foreach ($clear as $key) {
            SiteSetting::where('key', $key)->delete();
        }

        foreach ($secrets as $key => $value) {
            $trimmed = is_string($value) ? trim($value) : '';
            if ($trimmed !== '') {
                SiteSetting::updateOrCreate(['key' => $key], ['value' => Crypt::encryptString($trimmed)]);
            }
        }

        $this->brand->flush();
        $this->brand->apply();
    }

    private function plain(string $settingKey, string $configPath): ?string
    {
        $saved = $this->brand->saved()[$settingKey] ?? null;
        if (is_string($saved) && trim($saved) !== '') {
            return trim($saved);
        }

        $fallback = config($configPath);

        return is_string($fallback) && trim($fallback) !== '' ? trim($fallback) : null;
    }

    private function secret(string $settingKey, string $configPath): ?string
    {
        $saved = $this->brand->saved()[$settingKey] ?? null;
        if (is_string($saved) && $saved !== '') {
            try {
                $plain = Crypt::decryptString($saved);

                return trim($plain) !== '' ? $plain : null;
            } catch (Throwable) {
                return null;
            }
        }

        $fallback = config($configPath);

        return is_string($fallback) && trim($fallback) !== '' ? trim($fallback) : null;
    }
}
