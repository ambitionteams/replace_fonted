{{--
    A fixed amount in the default currency (offer prices in config `ambition_pricing.domain_offers`), shown in the
    visitor's currency and switched live by the currency switcher (converted with currencies.exchange_rate).
    quantity multiplies the converted price, so "per domain × quantity" always matches the total in every currency.
    <x-converted-price :amount="299" class="font-semibold" />   <x-converted-price :amount="641" :quantity="5" />
--}}
@props(['amount', 'quantity' => 1])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $amounts = array_map(fn ($v) => round($v * $quantity, 2), $pricing->convertedAmounts((float) $amount));
@endphp
<span {{ $attributes->class('price') }} data-amounts='@json($amounts)'>{{ $pricing->format($amounts[$pricing->currency()] ?? null) }}</span>
