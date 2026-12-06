@props([
    'plan',                 // plan slug, e.g. "shared-business"
    'cycle' => null,        // billing cycle; null = plan default
    'field' => 'per_unit',  // per_unit | price | renewal | renewal_per_unit | list_per_unit | list
    'allCycles' => false,   // true inside a [data-cycle-scope]: follows the cycle toggle
])
@php
    /** @var \App\Services\Pricing\PricingService $pricing */
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $cycle ??= $pricing->defaultCycle($plan);
    if ($allCycles) {
        $amounts = [];
        foreach ($pricing->cycles($plan) as $c) {
            $amounts[$c] = $pricing->amounts($plan, $c, $field);
        }
    } else {
        $amounts = $pricing->amounts($plan, $cycle, $field);
    }
    $value = $pricing->quote($plan, $cycle)[$field] ?? null;
@endphp
<span {{ $attributes->class('price') }} data-amounts='@json($amounts)' @if ($allCycles) data-cycled @endif @if ($value === null) hidden @endif>{{ $pricing->format($value) }}</span>