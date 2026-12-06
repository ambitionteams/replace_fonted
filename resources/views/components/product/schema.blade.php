{{-- Schema.org Product + AggregateOffer for a pricing group, priced from PricingService in the default currency. --}}
@props(['group', 'description' => null])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $currency = $pricing->defaultCurrency();
    $range = $pricing->priceRange($group, $currency);
    $plans = $pricing->plans($group);
@endphp
@if ($range)
@push('schema')
<script type="application/ld+json">{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'Product',
    'name' => $pricing->group($group)['name'],
    'description' => $description,
    'brand' => ['@type' => 'Brand', 'name' => config('ambition.brand')],
    'url' => $pricing->groupUrl($group),
    'offers' => [
        '@type' => 'AggregateOffer',
        'priceCurrency' => $currency,
        'lowPrice' => $range['low'],
        'highPrice' => $range['high'],
        'offerCount' => count($plans),
        'availability' => 'https://schema.org/InStock',
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush
@endif
