{{-- Plan cards for one pricing group, with billing-cycle toggle. Everything priced through PricingService.
     carousel: one swipeable row with previous / next arrows and a plan counter (ui.js initCarousels), like the live
     ambitionhost.in/agent-hosting page; note: short text in the counter pill.
     A group with one plan centres the card; with `left` / `right` slots it becomes a centred spotlight (slot, card, slot;
     on small screens the card comes first). --}}
@props(['group', 'id' => 'plans', 'title' => null, 'intro' => null, 'specs' => true, 'surface' => 'bg-cloud', 'carousel' => false, 'note' => null, 'compact' => true])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $plans = $pricing->plans($group);
    $cycles = $plans ? $pricing->cycles($plans[0]['slug']) : [];
    $cycle = $plans ? $pricing->defaultCycle($plans[0]['slug']) : null;
    $count = count($plans);
    // Trust strip under the cards (copy: ambition.cart_trust). The refund line covers Shared and Cloud hosting only.
    $trust = array_values(array_filter(config("ambition.cart_trust", []), fn ($t, $i) => ($i > 0 && ! in_array($group, \App\Models\Service::HAND_BUILT_GROUPS, true)) || // built by hand, paid on WhatsApp: no "Instant setup", no gateways
        in_array($group, ["shared", "unlimited", "cloud"], true), ARRAY_FILTER_USE_BOTH));
@endphp
@if ($plans)
<section id="{{ $id }}" {{ $attributes->class(['scroll-mt-20 py-16 md:py-20', $surface, 'border-y border-line-sky' => $surface === 'bg-cloud']) }} data-cycle-scope data-cycle="{{ $cycle }}" aria-labelledby="{{ $id }}-title">
    <div class="mx-auto max-w-7xl px-4">
        @php $spotlight = $count === 1 && (isset($left) || isset($right)); @endphp
        <x-section-heading :id="$id.'-title'" :title="$title ?? $pricing->group($group)['name'].' plans'" :intro="$intro" :align="$spotlight ? 'center' : 'left'">
            @if (count($cycles) > 1)
                <x-slot:actions>
                    <x-cycle-toggle :cycles="$cycles" :selected="$cycle" :name="$id.'-cycle'" :savings="$pricing->cycleSavings($group)" class="bg-paper" />
                </x-slot:actions>
            @endif
        </x-section-heading>
        @if ($carousel)
            <div data-carousel class="mt-10">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <p class="inline-flex items-center gap-2 rounded-full border border-line-sky bg-paper px-4 py-2 text-sm shadow-xs">
                        <span class="font-semibold text-ink">{{ $count }} plans</span>@if ($note)<span aria-hidden="true">·</span><span>{{ $note }}</span>@endif
                        <span aria-hidden="true">·</span><span class="tabular-nums" data-carousel-pos aria-live="polite"></span>
                    </p>
                    <div class="flex gap-2.5">
                        <button type="button" data-carousel-prev class="grid size-12 place-items-center rounded-full border border-line-strong bg-paper text-ink shadow-xs transition-colors hover:border-cobalt hover:text-cobalt disabled:pointer-events-none disabled:opacity-40" aria-label="Previous plans" aria-controls="{{ $id }}-track"><x-lucide name="arrow-left" class="size-5" /></button>
                        <button type="button" data-carousel-next class="grid size-12 place-items-center rounded-full border border-line-strong bg-paper text-ink shadow-xs transition-colors hover:border-cobalt hover:text-cobalt disabled:pointer-events-none disabled:opacity-40" aria-label="Next plans" aria-controls="{{ $id }}-track"><x-lucide name="arrow-right" class="size-5" /></button>
                    </div>
                </div>
                <div id="{{ $id }}-track" data-carousel-track tabindex="0" aria-label="{{ $title ?? $pricing->group($group)['name'].' plans' }}, scroll sideways"
                     class="relative -mx-4 mt-6 flex snap-x snap-mandatory scroll-px-4 gap-6 overflow-x-auto px-4 pb-6 pt-4 [scrollbar-width:thin] focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30 [&>*]:w-[85%] [&>*]:shrink-0 [&>*]:snap-start sm:[&>*]:w-[calc(50%-0.75rem)] lg:[&>*]:w-[calc(33.333%-1rem)] xl:[&>*]:w-[calc(25%-1.125rem)]">
                    @foreach ($plans as $plan)
                        <x-plan-card :plan="$plan" :cycle="$cycle" :specs="$specs" :compact="$compact" :accent="['cobalt', 'violet', 'emerald', 'rose', 'amber', 'cyan'][$loop->index % 6]" />
                    @endforeach
                </div>
            </div>
        @else
        <div @class(['mt-12 grid [&>*]:min-w-0', 'gap-6' => ! $compact && ! $spotlight, 'gap-5' => $compact && ! $spotlight, 'lg:grid-cols-3' => $count === 3, 'md:grid-cols-2 xl:grid-cols-4' => $count >= 4, 'md:grid-cols-2' => $count === 2, 'mx-auto max-w-md' => $count === 1 && ! $spotlight, 'items-center gap-8 lg:grid-cols-[1fr_minmax(0,24rem)_1fr] lg:gap-10' => $spotlight])>
            @foreach ($plans as $plan)
                @if ($spotlight)
                    <div class="mx-auto w-full max-w-md lg:order-2"><x-plan-card :plan="$plan" :cycle="$cycle" :specs="$specs" :accent="'emerald'" /></div>
                @else
                    <x-plan-card :plan="$plan" :cycle="$cycle" :specs="$specs" :compact="$compact" :accent="['cobalt', 'violet', 'emerald', 'rose', 'amber', 'cyan'][$loop->index % 6]" />
                @endif
            @endforeach
            @if ($spotlight)
                <div class="lg:order-1">{{ $left ?? '' }}</div>
                <div class="lg:order-3">{{ $right ?? '' }}</div>
            @endif
        </div>
        @endif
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
