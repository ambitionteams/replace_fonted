{{-- An amount in a fixed currency (invoices, services): 2 decimals, tabular. Never a hardcoded symbol. --}}
@props(['amount', 'currency', 'decimals' => 2])
<span {{ $attributes->class('price') }}>{{ app(\App\Services\Pricing\PricingService::class)->format((float) $amount, $currency, $decimals) }}</span>
