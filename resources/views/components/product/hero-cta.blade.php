{{-- "See plans" button + live "from" price for a group. --}}
@props(['group', 'target' => '#plans', 'label' => null])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $entry = $pricing->cheapestPlan($group);
    $unit = ($pricing->group($group)['per'] ?? 'month') === 'year' ? '/yr' : '/mo';
@endphp
<div {{ $attributes->class('mt-8 flex flex-wrap items-center gap-x-6 gap-y-3') }}>
    <a href="{{ $target }}" class="btn-primary">{{ $label ?? 'See plans' }}</a>
    @if ($entry)
        <p>From <x-price :plan="$entry" class="font-display text-2xl font-bold text-paper" />{{ $unit }} <x-tax-note class="text-sm" /></p>
    @endif
</div>
