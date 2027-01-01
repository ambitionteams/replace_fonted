{{-- The free domain of a plan, on its card and in the cart: it comes with the 12 month period only (owner 2027-01-01), so the line
     follows the surrounding cycle toggle. Prints nothing for plans without one. --}}
@props(['plan', 'cycle'])
@php
    $ending = in_array('annually', app(\App\Services\Pricing\PricingService::class)->cycles($plan['slug']), true)
        ? app(\App\Services\Cart\FreeDomains::class)->ending($plan['slug'], 'annually') : null;
@endphp
@if ($ending)
    @php
        $texts = [];
        foreach (app(\App\Services\Pricing\PricingService::class)->cycles($plan['slug']) as $c) {
            $texts[$c] = $c === 'annually' ? "Free .{$ending} domain for the first year" : "Free .{$ending} domain only with the yearly plan";
        }
    @endphp
    <p {{ $attributes->class('flex items-start gap-2 text-sm font-semibold text-emerald-strong') }}><x-lucide name="gift" class="mt-0.5 size-4 shrink-0" /><span data-cycle-text='@json($texts)'>{{ $texts[$cycle] ?? $texts['annually'] }}</span></p>
@endif
