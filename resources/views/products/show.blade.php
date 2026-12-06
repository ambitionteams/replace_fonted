{{-- One template for every hosting product group. Plans: PricingService. Copy: config('ambition.products.{group}'). --}}
@extends('layouts.app', [
    'title' => $meta['name'].' in India',
    'description' => $copy['intro'] ?? null,
])

@php
    /** @var \App\Services\Pricing\PricingService $pricing */
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $cycles = $pricing->cycles($plans[0]['slug']);
    $cycle = $pricing->defaultCycle($plans[0]['slug']);
    $labels = config('ambition.spec_labels');
    $specKeys = array_keys($plans[0]['specs']);
    $entry = $pricing->cheapestPlan($group);
    $unit = ($meta['per'] ?? 'month') === 'year' ? '/yr' : '/mo';
@endphp

@section('content')
<x-page-hero :title="$copy['headline'] ?? $meta['name']" :intro="$copy['intro'] ?? null">
    <div class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-3">
        <a href="#plans" class="btn-primary">See {{ strtolower($meta['name']) }} plans</a>
        @if ($entry)
            <p>From <x-price :plan="$entry" class="font-display text-2xl font-bold text-paper" />{{ $unit }} <x-tax-note class="text-sm" /></p>
        @endif
    </div>
</x-page-hero>

<section id="plans" class="scroll-mt-20 bg-ice py-20" data-cycle-scope data-cycle="{{ $cycle }}">
    <div class="mx-auto max-w-7xl px-4">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <h2 class="text-4xl font-bold">{{ $meta['name'] }} plans</h2>
            @if (count($cycles) > 1)
                <x-cycle-toggle :cycles="$cycles" :selected="$cycle" class="bg-paper" />
            @endif
        </div>
        <div @class(['mt-10 grid gap-6', 'lg:grid-cols-3' => count($plans) === 3, 'md:grid-cols-2 xl:grid-cols-4' => count($plans) >= 4, 'md:grid-cols-2' => count($plans) < 3])>
            @foreach ($plans as $plan)
                <x-plan-card :plan="$plan" :cycle="$cycle" :specs="false" />
            @endforeach
        </div>
    </div>
</section>

@if ($specKeys)
<section class="mx-auto max-w-7xl px-4 py-20">
    <h2 class="text-3xl font-bold">Compare plans</h2>
    <div class="mt-8 overflow-x-auto rounded-[var(--radius-panel)] border border-line">
        <table class="w-full min-w-[640px] text-left">
            <thead class="bg-ice text-sm">
                <tr>
                    <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Feature</th>
                    @foreach ($plans as $plan)
                        <th scope="col" class="px-5 py-3 font-display text-base font-semibold text-ink">{{ $plan['name'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($specKeys as $key)
                    <tr>
                        <th scope="row" class="px-5 py-3.5 font-medium text-ink-soft">{{ $labels[$key] ?? ucfirst($key) }}</th>
                        @foreach ($plans as $plan)
                            <td class="px-5 py-3.5 font-semibold text-ink">{{ $plan['specs'][$key] ?? '' }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
@endif

@if (! empty($copy['included']))
<section class="border-y border-line bg-paper py-20">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 lg:grid-cols-[1fr_2fr]">
        <h2 class="text-3xl font-bold">Included with every plan</h2>
        <ul class="grid gap-x-10 gap-y-4 sm:grid-cols-2">
            @foreach ($copy['included'] as $item)
                <li class="flex gap-3 text-lg text-ink"><x-icon.check class="mt-1 size-5 shrink-0 text-emerald" />{{ $item }}</li>
            @endforeach
        </ul>
    </div>
</section>
@endif

@if (! empty($copy['faq']))
<section class="mx-auto max-w-3xl px-4 py-20">
    <h2 class="text-3xl font-bold">{{ $meta['name'] }} questions</h2>
    <x-faq :items="$copy['faq']" class="mt-8" />
</section>
@endif
@endsection
