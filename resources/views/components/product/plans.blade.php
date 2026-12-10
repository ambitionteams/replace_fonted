{{-- Plan cards for one pricing group, with billing-cycle toggle. Everything priced through PricingService. --}}
@props(['group', 'id' => 'plans', 'title' => null, 'intro' => null, 'specs' => true, 'surface' => 'bg-cloud'])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $plans = $pricing->plans($group);
    $cycles = $plans ? $pricing->cycles($plans[0]['slug']) : [];
    $cycle = $plans ? $pricing->defaultCycle($plans[0]['slug']) : null;
    $count = count($plans);
    // Trust strip under the cards (copy: ambition.cart_trust). The money-back line covers hosting only.
    $trust = array_values(array_filter(config("ambition.cart_trust", []), fn ($t, $i) => $i > 0 || ! in_array($group, ["email", "workspace"], true), ARRAY_FILTER_USE_BOTH));
@endphp
@if ($plans)
<section id="{{ $id }}" {{ $attributes->class(['scroll-mt-20 py-20 md:py-24', $surface, 'border-y border-line-sky' => $surface === 'bg-cloud']) }} data-cycle-scope data-cycle="{{ $cycle }}" aria-labelledby="{{ $id }}-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading :id="$id.'-title'" :title="$title ?? $pricing->group($group)['name'].' plans'" :intro="$intro">
            @if (count($cycles) > 1)
                <x-slot:actions>
                    <x-cycle-toggle :cycles="$cycles" :selected="$cycle" :name="$id.'-cycle'" :savings="$pricing->cycleSavings($group)" class="bg-paper" />
                </x-slot:actions>
            @endif
        </x-section-heading>
        <div @class(['mt-12 grid gap-6 [&>*]:min-w-0', 'lg:grid-cols-3' => $count === 3, 'md:grid-cols-2 xl:grid-cols-4' => $count >= 4, 'md:grid-cols-2' => $count < 3, 'mx-auto max-w-md' => $count === 1])>
            @foreach ($plans as $plan)
                <x-plan-card :plan="$plan" :cycle="$cycle" :specs="$specs" />
            @endforeach
        </div>
        @if ($trust)
            <ul class="mt-8 flex flex-wrap items-center justify-center gap-x-7 gap-y-2 text-sm text-ink-soft" aria-label="Included with every order">
                @foreach ($trust as [$tIcon, $tTitle])
                    <li class="inline-flex items-center gap-2"><x-lucide :name="$tIcon" class="size-4 text-emerald-strong" />{{ $tTitle }}</li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
@endif
