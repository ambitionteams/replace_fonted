{{-- "Where this product fits": three product groups side by side, the current one marked "You are here".
     items: [[group, when, why, lucide icon], ...]; current = this page's group (links to #plans). Prices from PricingService. --}}
@props(['items', 'current', 'title', 'intro' => null, 'surface' => 'bg-paper'])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $ladderId = 'fit-'.substr(md5($title), 0, 6);
@endphp
<section {{ $attributes->class(['py-20 md:py-24', $surface, 'border-y border-line-sky' => $surface === 'bg-cloud']) }} aria-labelledby="{{ $ladderId }}">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading :id="$ladderId" :title="$title" :intro="$intro" />
        <ul class="mt-12 grid gap-5 md:grid-cols-3">
            @foreach ($items as [$group, $when, $why, $icon])
                @php $here = $group === $current; $entry = $pricing->cheapestPlan($group); $unit = ($pricing->group($group)['per'] ?? 'month') === 'year' ? '/yr' : '/mo'; @endphp
                @if ($here || $pricing->groupUrl($group))
                    <li @class([
                        'group relative flex flex-col rounded-xl border bg-paper p-6 shadow-[var(--shadow-card)] transition-[border-color,box-shadow] sm:p-7',
                        'border-cobalt ring-1 ring-cobalt' => $here,
                        'border-line-sky hover:border-cobalt/50 hover:shadow-[var(--shadow-lift)]' => ! $here,
                    ])>
                        <div class="flex items-center justify-between gap-3">
                            <span class="grid size-10 place-items-center rounded-lg bg-cobalt-tint text-cobalt ring-1 ring-inset ring-cobalt/10" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                            <x-ui.badge :variant="$here ? 'solid' : 'outline'">{{ $when }}</x-ui.badge>
                        </div>
                        <h3 class="mt-5 font-display text-xl font-semibold text-ink">
                            <a href="{{ $here ? '#plans' : $pricing->groupUrl($group) }}" class="after:absolute after:inset-0 after:rounded-xl group-hover:text-cobalt">{{ $pricing->group($group)['name'] }}</a>
                        </h3>
                        <p class="mt-1.5 flex-1 text-[0.9375rem] leading-relaxed">{{ $why }}</p>
                        @if ($entry)
                            <p class="mt-5 flex items-center justify-between gap-3 border-t border-line-sky pt-4 text-sm">
                                <span>From <x-price :plan="$entry" class="font-display text-xl font-bold text-ink" />{{ $unit }}</span>
                                <span class="grid size-8 place-items-center rounded-full border border-line-sky text-cobalt transition-colors group-hover:border-cobalt group-hover:bg-cobalt-tint" aria-hidden="true"><x-lucide :name="$here ? 'arrow-up' : 'arrow-right'" class="size-4" /></span>
                            </p>
                        @endif
                    </li>
                @endif
            @endforeach
        </ul>
    </div>
</section>
