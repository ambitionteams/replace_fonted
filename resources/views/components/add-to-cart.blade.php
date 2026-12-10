{{--
    "Buy" button: posts the plan choice to the internal cart (route cart.add). The price is never posted;
    the cart recalculates it from PricingService. variant: kit names (primary | outline | secondary | default)
    or the legacy class names (btn-primary | btn-outline | btn-soft). small = compact button (tables, cart add-ons).
--}}
@props([
    'plan',
    'cycle' => null,
    'variant' => 'primary',
    'small' => false,
])
@php
    $cycle ??= app(\App\Services\Pricing\PricingService::class)->defaultCycle($plan);
    $kit = ['btn-primary' => 'primary', 'btn-outline' => 'outline', 'btn-soft' => 'secondary'][$variant] ?? $variant;
@endphp
<form method="POST" action="{{ route('cart.add') }}" {{ $attributes->only('class') }}>
    @csrf
    <input type="hidden" name="type" value="plan">
    <input type="hidden" name="slug" value="{{ $plan }}">
    <input type="hidden" name="cycle" value="{{ $cycle }}">
    <x-ui.button :variant="$kit" :size="$small ? 'default' : 'lg'" class="w-full">{{ $slot->isEmpty() ? 'Add to cart' : $slot }}</x-ui.button>
</form>
