{{--
    "Buy" button: posts the plan choice to the internal cart (route cart.add). The price is never posted;
    the cart recalculates it from PricingService. variant: kit names (primary | outline | secondary | default)
    or the legacy class names (btn-primary | btn-outline | btn-soft). small = compact button (tables, cart add-ons).
    Windows RDP and Residential VPS (Service::HAND_BUILT_GROUPS) are ordered from the sales team on WhatsApp, never in the cart
    (owner 2027-01-01): the same button opens WhatsApp with the plan and the chosen period already written.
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
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $sold = $pricing->plan($plan);
    $team = in_array($sold['group'] ?? null, \App\Models\Service::HAND_BUILT_GROUPS, true);
@endphp
@if ($team)
    @php
        $product = $pricing->group($sold['group'])['name'].' '.$sold['name'];
        $links = collect($pricing->cycles($plan))->mapWithKeys(function ($c) use ($product) {
            $months = \App\Enums\BillingCycle::from($c)->months();

            return [$c => \App\Support\Phone::whatsapp(config('ambition.contact.sales_whatsapp'), "Hello Sales Team, I want to order {$product} for {$months} ".str('month')->plural($months).'. Please tell me how to pay.') ?? route('sales')];
        });
    @endphp
    <div {{ $attributes->only('class') }}>
        <x-ui.button :href="$links[$cycle] ?? $links->first()" :data-cycle-href="$links->toJson()" :variant="$kit" :size="$small ? 'default' : 'lg'" icon="message-circle" target="_blank" rel="noopener" class="w-full">Order on WhatsApp<span class="sr-only">: {{ $product }} (opens in a new tab)</span></x-ui.button>
    </div>
@else
<form method="POST" action="{{ route('cart.add') }}" {{ $attributes->only('class') }}>
    @csrf
    <input type="hidden" name="type" value="plan">
    <input type="hidden" name="slug" value="{{ $plan }}">
    <input type="hidden" name="cycle" value="{{ $cycle }}">
    <x-ui.button :variant="$kit" :size="$small ? 'default' : 'lg'" class="w-full">{{ $slot->isEmpty() ? 'Add to cart' : $slot }}</x-ui.button>
</form>
@endif
