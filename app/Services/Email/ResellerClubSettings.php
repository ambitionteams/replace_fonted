<?php

namespace App\Services\Email;

use App\Models\SiteSetting;
use App\Services\Brand\BrandService;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * ResellerClub account used to buy email products (Titan Business Email, Google Workspace) for clients.
 * Saved in site_settings at /{admin path}/settings#email-provider. The API key is encrypted and write-only.
 */
class ResellerClubSettings
{
    public const KEY = 'resellerclub_api_key';

    /** setting key => default */
    public const KEYS = [
        'resellerclub_reseller_id' => '',
        'resellerclub_customer_id' => '',
        'resellerclub_sandbox' => '0',
        'resellerclub_auto' => '1',         // buy automatically after payment when the balance allows
        'resellerclub_min_balance' => '0',  // keep at least this much in the ResellerClub balance
        'resellerclub_panel_url' => '',
    ];

    public function __construct(private readonly BrandService $brand) {}

    public function value(string $key): string
    {
        return trim((string) ($this->brand->saved()[$key] ?? self::KEYS[$key] ?? ''));
    }

    public function resellerId(): string
    {
        return $this->value('resellerclub_reseller_id');
    }

    public function customerId(): string
    {
        return $this->value('resellerclub_customer_id');
    }

    public function sandbox(): bool
    {
        return $this->value('resellerclub_sandbox') === '1';
    }

    public function automatic(): bool
    {
        return $this->value('resellerclub_auto') !== '0';
    }

    public function minBalance(): float
    {
        return max(0.0, (float) $this->value('resellerclub_min_balance'));
    }

    public function panelUrl(): string
    {
        return $this->value('resellerclub_panel_url') ?: (string) config('email_providers.resellerclub.panel_url');
    }

    public function apiKey(): ?string
    {
        $saved = $this->brand->saved()[self::KEY] ?? null;
        if (! $saved) {
            return null;
        }
        try {
            return Crypt::decryptString($saved);
        } catch (Throwable) {
            return null; // APP_KEY changed: enter the key again
        }
    }

    public function hasApiKey(): bool
    {
        return ! empty($this->brand->saved()[self::KEY] ?? null);
    }

    /** Reseller ID + API key are needed; the customer ID is optional (blank: one ResellerClub customer per client). */
    public function configured(): bool
    {
        return $this->resellerId() !== '' && $this->apiKey() !== null;
    }

    public function form(): array
    {
        $values = [];
        foreach (array_keys(self::KEYS) as $key) {
            $values[$key] = $this->value($key);
        }

        return ['values' => $values, 'key_saved' => $this->hasApiKey(), 'configured' => $this->configured(), 'panel_url' => $this->panelUrl()];
    }

    public function save(array $values, ?string $apiKey = null, bool $clearKey = false): void
    {
        foreach (array_intersect_key($values, self::KEYS) as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => trim((string) $value)]);
        }
        if ($clearKey) {
            SiteSetting::where('key', self::KEY)->delete();
        } elseif (filled($apiKey)) {
            SiteSetting::updateOrCreate(['key' => self::KEY], ['value' => Crypt::encryptString(trim($apiKey))]);
        }
        $this->brand->flush();
        $this->brand->apply();
    }
}
