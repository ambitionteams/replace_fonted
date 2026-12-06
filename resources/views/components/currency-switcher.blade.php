@props(['onDark' => false])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $current = $pricing->currency();
@endphp
<div {{ $attributes->class(['segmented', 'segmented-on-dark' => $onDark]) }} role="radiogroup" aria-label="Currency">
    @foreach ($pricing->currencies() as $code => $c)
        <a href="{{ route('currency.switch', $code) }}"
           role="radio"
           aria-checked="{{ $code === $current ? 'true' : 'false' }}"
           tabindex="{{ $code === $current ? '0' : '-1' }}"
           data-currency-option="{{ $code }}"
           title="Show prices in {{ $c['name'] }}">
            <span aria-hidden="true">{{ $c['symbol'] }}</span> {{ $code }}
        </a>
    @endforeach
</div>
