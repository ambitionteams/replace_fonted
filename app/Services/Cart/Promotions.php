<?php

namespace App\Services\Cart;

use App\Models\Order;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\Pricing\PricingService;

/**
 * Works out what a promo code takes off a set of priced cart lines. The cart, checkout and BillingService all call
 * evaluate() on lines priced by PricingService, so a posted amount is never used. A discount applies to the first
 * invoice only; renewals bill at the normal rate.
 */
class Promotions
{
    public const DOMAINS = 'domains';

    public function __construct(private readonly PricingService $pricing) {}

    /**
     * @return array{discount: float, eligible: float, error: ?string}
     */
    public function evaluate(PromoCode $promo, array $lines, string $currency, ?User $user = null): array
    {
        $fail = fn (string $error) => ['discount' => 0.0, 'eligible' => 0.0, 'error' => $error];

        if (! $promo->is_active) {
            return $fail('This code is no longer active.');
        }
        if ($promo->starts_at && $promo->starts_at->isFuture()) {
            return $fail('This code is not active yet.');
        }
        if ($promo->expires_at && $promo->expires_at->isPast()) {
            return $fail('This code has expired.');
        }
        if ($promo->max_uses !== null && $promo->used_count >= $promo->max_uses) {
            return $fail('This code has been fully redeemed.');
        }
        if ($promo->currency && $promo->currency !== $currency) {
            return $fail("This code works on orders billed in {$promo->currency}.");
        }
        if ($promo->audience === 'no_active_service') {
            if (! $user) {
                return $fail('Log in to use this offer.');
            }
            if ($user->services()->where('status', 'active')->exists() || $user->domains()->where('status', 'active')->exists()) {
                return $fail('This welcome-back offer is for returning clients.');
            }
        }
        if ($user && $promo->once_per_client && Order::where('user_id', $user->id)->where('promo_code_id', $promo->id)
            // Cancelled before it was paid = never used; a paid order used it, whatever happened later.
            ->where(fn ($q) => $q->whereNotIn('status', ['cancelled', 'fraud'])
                ->orWhereHas('invoices', fn ($i) => $i->billable()->whereIn('status', ['paid', 'partially_refunded', 'refunded'])))->exists()) {
            return $fail('You have already used this code.');
        }

        $subtotal = round(array_sum(array_column($lines, 'amount')), 2);
        if ($promo->min_subtotal !== null && $subtotal < $promo->min_subtotal) {
            return $fail('Spend at least '.$this->pricing->format($promo->min_subtotal, $currency, 2).' to use this code.');
        }

        $groups = $promo->applies_to ?: null;
        $eligible = round(array_sum(array_map(
            fn ($line) => $groups === null || in_array($line['type'] === 'plan' ? $line['group'] : self::DOMAINS, $groups, true) ? $line['amount'] : 0,
            $lines,
        )), 2);
        if ($eligible <= 0) {
            return $fail('This code does not apply to anything in your cart.');
        }

        $discount = $promo->type === 'percent'
            ? round($eligible * min(100, $promo->value) / 100, 2)
            : round(min($promo->value, $eligible), 2);

        return ['discount' => $discount, 'eligible' => $eligible, 'error' => null];
    }
}
