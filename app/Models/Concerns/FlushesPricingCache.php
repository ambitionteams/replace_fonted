<?php

namespace App\Models\Concerns;

use App\Services\Pricing\PricingService;

/**
 * Any change to a pricing model invalidates the compiled catalogue,
 * so the Admin Pricing Manager's edits show on the site immediately.
 */
trait FlushesPricingCache
{
    protected static function bootFlushesPricingCache(): void
    {
        static::saved(fn () => PricingService::flush());
        static::deleted(fn () => PricingService::flush());
    }
}
