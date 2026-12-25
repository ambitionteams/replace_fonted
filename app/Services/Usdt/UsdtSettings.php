<?php

namespace App\Services\Usdt;

use App\Services\Brand\BrandService;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/** USDT settings from the admin (Payment gateways > USDT), kept in site_settings. Off until an admin switches it on. */
class UsdtSettings
{
    public function __construct(private readonly BrandService $brand, private readonly PricingService $pricing) {}

    public function enabled(): bool
    {
        return $this->saved('enabled') === '1' && $this->addresses() !== [] && $this->pricing->isCurrency('USD');
    }

    /** @return array<string, string> network => our address, only the ones filled in */
    public function addresses(): array
    {
        $out = [];
        foreach (array_keys(config('usdt.networks')) as $network) {
            if (UsdtAddress::valid($network, $address = $this->saved($network))) {
                $out[$network] = $address;
            }
        }

        return $out;
    }

    public function minimum(): float
    {
        return max(1.0, (float) ($this->saved('min') ?: config('usdt.min_amount')));
    }

    public function tronKey(): ?string
    {
        $saved = $this->saved('trongrid_key');
        try {
            return $saved === '' ? null : Crypt::decryptString($saved);
        } catch (Throwable) {
            return null; // APP_KEY changed: enter the key again
        }
    }

    public function form(): array
    {
        return [
            'enabled' => $this->saved('enabled') === '1', 'configured' => $this->addresses() !== [], 'min' => $this->minimum(),
            'bep20' => $this->saved('bep20'), 'trc20' => $this->saved('trc20'), 'key_saved' => $this->saved('trongrid_key') !== '',
        ];
    }

    private function saved(string $key): string
    {
        return trim((string) ($this->brand->saved()["pg_usdt_{$key}"] ?? ''));
    }
}
