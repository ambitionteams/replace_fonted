@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $current = $pricing->currency();
@endphp
{{-- One option per active currency (INR, USD, EUR, ...). The symbol is dropped between sm and lg where the header is tight. --}}
<div {{ $attributes->class('segmented') }} role="radiogroup" aria-label="Currency">
    @foreach ($pricing->currencies() as $code => $c)
        <a href="{{ route('currency.switch', $code) }}"
           role="radio"
           aria-checked="{{ $code === $current ? 'true' : 'false' }}"
           aria-label="{{ $c['name'] }} ({{ $code }})"
           tabindex="{{ $code === $current ? '0' : '-1' }}"
           data-currency-option="{{ $code }}"
           title="Show prices in {{ $c['name'] }}">
            <span aria-hidden="true" class="sm:max-lg:hidden">{{ $c['symbol'] }}</span> {{ $code }}
        </a>
    @endforeach
</div>
