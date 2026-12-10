{{-- Hero actions: "See plans" button + live "from" price for a group (PricingService). Slot = extra buttons. --}}
@props(['group', 'target' => '#plans', 'label' => null])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $entry = $pricing->cheapestPlan($group);
    $unit = ($pricing->group($group)['per'] ?? 'month') === 'year' ? '/yr' : '/mo';
@endphp
<div {{ $attributes->class('mt-8 flex flex-wrap items-center gap-x-6 gap-y-4') }}>
    <div class="flex flex-wrap gap-3">
        <x-ui.button :href="$target" variant="primary" size="lg" icon-right="arrow-down">{{ $label ?? 'See plans' }}</x-ui.button>
        {{ $slot }}
    </div>
    @if ($entry)
        <p class="text-ink-soft">From <x-price :plan="$entry" class="font-display text-2xl font-bold text-ink" />{{ $unit }} <x-tax-note class="text-sm" /></p>
    @endif
</div>
