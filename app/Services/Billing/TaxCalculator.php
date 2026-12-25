<?php

namespace App\Services\Billing;

use App\Models\User;
use App\Services\Pricing\PricingService;

/**
 * GST engine. Place of supply is the customer's billing address (B2C and B2B online services):
 *
 *   India, same state as our GSTIN  -> intra:  CGST 9% + SGST 9%
 *   India, another state            -> inter:  IGST 18%
 *   Outside India                   -> export: zero-rated (IGST 0%), billed in USD (or EUR when chosen)
 *
 * Money is rounded to 2 decimals per tax head, like a GST return. If our own state is not configured
 * (AMBITION_GSTIN / AMBITION_GST_STATE), Indian sales are treated as inter-state (IGST).
 */
class TaxCalculator
{
    public function __construct(private readonly PricingService $pricing) {}

    /**
     * Billing currency for a country.
     *   India                -> INR, always (GST invoice), whatever the switcher shows.
     *   Outside India        -> the visitor's chosen currency ($preferred, e.g. EUR from the switcher) when it is an
     *                           active foreign currency, else billing.currency_by_country['*'] (USD).
     * A foreign currency keeps the sale a zero-rated export (it needs payment in convertible foreign exchange).
     */
    public function currencyFor(?string $country, ?string $preferred = null): string
    {
        $map = config('billing.currency_by_country');
        $country = strtoupper((string) $country ?: 'IN');
        $code = $map[$country] ?? $map['*'];

        if (! isset($map[$country]) && $preferred !== null && in_array(strtoupper($preferred), $this->foreignCurrencies(), true)) {
            $code = strtoupper($preferred);
        }

        return $this->pricing->isCurrency($code) ? $code : $this->pricing->defaultCurrency();
    }

    /** The currency Indian customers are billed in (INR): the only one that carries GST. */
    public function domesticCurrency(): string
    {
        return (string) (config('billing.currency_by_country')['IN'] ?? $this->pricing->defaultCurrency());
    }

    /** Active currencies a customer outside India may be billed in (USD, EUR, ...). */
    public function foreignCurrencies(): array
    {
        $domestic = array_values(array_diff(config('billing.currency_by_country'), [config('billing.currency_by_country')['*'] ?? null]));

        return array_values(array_diff(array_keys($this->pricing->currencies()), $domestic, [$this->domesticCurrency()]));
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

    /**
     * The breakdown of a price that already contains the tax (wallet payments, owner 2026-12-25): $total is exactly what
     * the client pays, and the taxable value + tax inside it add up to it.
     *
     * @return array{type: string, rate: float, place_of_supply: string, subtotal: float, cgst: float, sgst: float, igst: float, tax: float, total: float}
     */
    public function inclusive(float $total, array $regime): array
    {
        $total = round($total, 2);
        $t = $this->compute($regime['type'] === 'export' ? $total : $total / (1 + $regime['rate'] / 100), $regime);

        return array_merge($t, ['subtotal' => round($total - $t['tax'], 2), 'total' => $total]);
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
