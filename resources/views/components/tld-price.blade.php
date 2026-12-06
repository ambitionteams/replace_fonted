@props([
    'tld',                  // "com", "co.in"
    'action' => 'register', // register | renew | transfer | restore
])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
@endphp
<span {{ $attributes->class('price') }} data-amounts='@json($pricing->tldAmounts($tld, $action))'>{{ $pricing->format($pricing->tldPrice($tld, $action)) }}</span>