<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A coupon. Money fields (fixed value, min_subtotal) are in `currency`; a code with a currency only works on orders
 * billed in it. Evaluated by App\Services\Cart\Promotions, never trusted from the request.
 */
class PromoCode extends Model
{
    public const TYPES = ['percent' => 'Percent off', 'fixed' => 'Fixed amount off'];

    /** Who may use the code (null = everyone). no_active_service = win-back offer for clients with nothing active. */
    public const AUDIENCES = ['no_active_service' => 'Clients with no active service or domain (win-back)'];

    protected $fillable = [
        'code', 'description', 'type', 'value', 'currency', 'applies_to', 'min_subtotal',
        'max_uses', 'once_per_client', 'starts_at', 'expires_at', 'is_active', 'audience',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'float',
            'min_subtotal' => 'float',
            'applies_to' => 'array',
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'once_per_client' => 'boolean',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function setCodeAttribute(string $value): void
    {
        $this->attributes['code'] = self::normalise($value);
    }

    public static function normalise(string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', $code));
    }

    public static function findByCode(string $code): ?self
    {
        return static::where('code', self::normalise($code))->first();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** "20% off" / "₹500 off", for the cart and admin list. */
    public function label(): string
    {
        return $this->type === 'percent'
            ? rtrim(rtrim(number_format($this->value, 2), '0'), '.').'% off'
            : app(\App\Services\Pricing\PricingService::class)->format($this->value, $this->currency).' off';
    }
}
