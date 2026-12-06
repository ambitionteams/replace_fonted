{{-- Plan cards for one pricing group, with billing-cycle toggle. Everything priced through PricingService. --}}
@props(['group', 'id' => 'plans', 'title' => null, 'intro' => null, 'specs' => true, 'surface' => 'bg-cloud'])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $plans = $pricing->plans($group);
    $cycles = $plans ? $pricing->cycles($plans[0]['slug']) : [];
    $cycle = $plans ? $pricing->defaultCycle($plans[0]['slug']) : null;
    $count = count($plans);
@endphp
@if ($plans)
<section id="{{ $id }}" {{ $attributes->class(['scroll-mt-20 py-20', $surface]) }} data-cycle-scope data-cycle="{{ $cycle }}">
    <div class="mx-auto max-w-7xl px-4">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <div>
                <h2 class="text-4xl font-bold">{{ $title ?? $pricing->group($group)['name'].' plans' }}</h2>
                @if ($intro)<p class="mt-3 max-w-2xl text-lg">{{ $intro }}</p>@endif
            </div>
            @if (count($cycles) > 1)
                <x-cycle-toggle :cycles="$cycles" :selected="$cycle" :name="$id.'-cycle'" :savings="$pricing->cycleSavings($group)" class="bg-paper" />
            @endif
        </div>
        <div @class(['mt-10 grid gap-6', 'lg:grid-cols-3' => $count === 3, 'md:grid-cols-2 xl:grid-cols-4' => $count >= 4, 'md:grid-cols-2' => $count < 3])>
            @foreach ($plans as $plan)
                <x-plan-card :plan="$plan" :cycle="$cycle" :specs="$specs" />
            @endforeach
        </div>
    </div>
</section>
@endif
