{{-- Shows each currency's tax label (e.g. "+18% GST" for INR) only while that currency is active. --}}
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
@endphp
@foreach ($pricing->currencies() as $code => $c)
    @if ($c['tax_label'])
        <span {{ $attributes }} data-currency-show="{{ $code }}" @if ($code !== $pricing->currency()) hidden @endif>{{ $c['tax_label'] }}</span>
    @endif
@endforeach
