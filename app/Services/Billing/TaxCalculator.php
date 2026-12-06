<?php

namespace App\Services\Billing;

use App\Models\User;
use App\Services\Pricing\PricingService;

/**
 * GST engine. Place of supply is the customer's billing address (B2C and B2B online services):
 *
 *   India, same state as our GSTIN  -> intra:  CGST 9% + SGST 9%
 *   India, another state            -> inter:  IGST 18%
 *   Outside India                   -> export: zero-rated (IGST 0%), billed in USD
 *
 * Money is rounded to 2 decimals per tax head, like a GST return. If our own state is not configured
 * (AMBITION_GSTIN / AMBITION_GST_STATE), Indian sales are treated as inter-state (IGST).
 */
class TaxCalculator
{
    public function __construct(private readonly PricingService $pricing) {}

    /** Billing currency for a country: INR in India, USD elsewhere (zero-rating needs foreign-currency payment). */
    public function currencyFor(?string $country): string
    {
        $map = config('billing.currency_by_country');
        $code = $map[strtoupper((string) $country ?: 'IN')] ?? $map['*'];

        return $this->pricing->isCurrency($code) ? $code : $this->pricing->defaultCurrency();
    }

    /** @return array{type: 'intra'|'inter'|'export', rate: float, place_of_supply: string} */
    public function regime(?string $country, ?string $state): array
    {
        $country = strtoupper((string) $country ?: 'IN');
        $rate = (float) config('billing.gst_rate');

        if ($country !== 'IN') {
            return ['type' => 'export', 'rate' => 0.0, 'place_of_supply' => '96 - Other Country ('.(config('countries')[$country] ?? $country).')'];
        }

        $states = config('billing.states');
        $seller = config('billing.seller_state');
        $pos = isset($states[$state]) ? "{$state} - {$states[$state]}" : 'India';

        return [
            'type' => $seller !== null && (string) $seller === (string) $state ? 'intra' : 'inter',
            'rate' => $rate,
            'place_of_supply' => $pos,
        ];
    }

    public function regimeFor(User $user): array
    {
        return $this->regime($user->country, $user->state);
    }

    /**
     * @return array{type: string, rate: float, place_of_supply: string, subtotal: float, cgst: float, sgst: float, igst: float, tax: float, total: float}
     */
    public function compute(float $subtotal, array $regime): array
    {
        $subtotal = round($subtotal, 2);
        $cgst = $sgst = $igst = 0.0;

        if ($regime['type'] === 'intra') {
            $cgst = $sgst = round($subtotal * $regime['rate'] / 200, 2);
        } elseif ($regime['type'] === 'inter') {
            $igst = round($subtotal * $regime['rate'] / 100, 2);
        }
        $tax = round($cgst + $sgst + $igst, 2);

        return $regime + compact('subtotal', 'cgst', 'sgst', 'igst', 'tax') + ['total' => round($subtotal + $tax, 2)];
    }

    /** Printable tax lines for a computed breakdown (checkout summary). */
    public static function lines(array $t): array
    {
        $half = rtrim(rtrim(number_format($t['rate'] / 2, 2), '0'), '.');
        $full = rtrim(rtrim(number_format($t['rate'], 2), '0'), '.');

        return match ($t['type']) {
            'intra' => [["CGST {$half}%", $t['cgst']], ["SGST {$half}%", $t['sgst']]],
            'inter' => [["IGST {$full}%", $t['igst']]],
            'export' => [['IGST 0% (export of services)', 0.0]],
            default => [],
        };
    }
}
