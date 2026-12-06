@props([
    'plan',
    'cycle' => null,
    'variant' => 'btn-primary',
    'small' => false,
])
@php
    $cycle ??= app(\App\Services\Pricing\PricingService::class)->defaultCycle($plan);
@endphp
<form method="POST" action="{{ route('cart.add') }}" {{ $attributes->only('class') }}>
    @csrf
    <input type="hidden" name="type" value="plan">
    <input type="hidden" name="slug" value="{{ $plan }}">
    <input type="hidden" name="cycle" value="{{ $cycle }}">
    <button type="submit" @class([$variant, 'w-full', 'px-3 py-2.5 text-sm' => $small])>{{ $slot->isEmpty() ? 'Add to cart' : $slot }}</button>
</form>
