@props([
    'plan',            // plan array from PricingService::plans()
    'cycle' => null,   // initial cycle (the surrounding [data-cycle-scope] drives changes)
    'specs' => true,
])
@php
    /** @var \App\Services\Pricing\PricingService $pricing */
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $slug = $plan['slug'];
    $cycle ??= $pricing->defaultCycle($slug);
    $perYear = ($pricing->group($plan['group'])['per'] ?? 'month') === 'year';
    $unit = $perYear ? '/yr' : '/mo';
    // Month-priced plans show the bill for the chosen period (₹708/yr), so switching 1 / 12 months visibly changes the card.
    ['suffix' => $suffix, 'billed' => $billed] = $pricing->cycleTexts($slug);
    if ($perYear) {
        $suffix = array_map(fn () => $unit, $suffix);
    }
    $savings = [];
    foreach ($pricing->cycles($slug) as $c) {
        $pct = $pricing->quote($slug, $c)['savings_percent'] ?? 0;
        $savings[$c] = $pct > 0 ? "Save {$pct}%" : '';
    }
    $labels = config('ambition.spec_labels');
    $resourceLabels = config('ambition.resource_labels');
    $resources = $plan['resources'] ?? [];
    $drawerId = 'specs-'.$slug.'-'.substr(md5(uniqid('', true)), 0, 6);
@endphp
<article {{ $attributes->class([
    'relative flex flex-col rounded-[var(--radius-panel)] bg-paper p-7',
    'border-2 border-emerald shadow-[var(--shadow-lift)]' => $plan['featured'],
    'border border-line shadow-[var(--shadow-card)]' => ! $plan['featured'],
]) }}>
    @if ($plan['featured'])
        <p class="absolute -top-3.5 left-7 rounded-full bg-emerald-strong px-3 py-1 text-sm font-bold text-paper">Most popular</p>
    @endif
    <h3 class="text-2xl font-bold">{{ $plan['name'] }}</h3>
    <p class="mt-2 min-h-12 text-ink-soft">{{ $plan['tagline'] }}</p>

    <div class="mt-6 flex min-h-7 items-center gap-3">
        <x-price :plan="$slug" :cycle="$cycle" :field="$perYear ? 'list_per_unit' : 'list'" all-cycles class="text-ink-soft line-through decoration-1" />
        <span class="badge-save" data-cycle-text='@json($savings)' @if (! ($savings[$cycle] ?? '')) hidden @endif>{{ $savings[$cycle] ?? '' }}</span>
    </div>
    <p class="mt-1 flex items-baseline gap-1">
        <x-price :plan="$slug" :cycle="$cycle" :field="$perYear ? 'per_unit' : 'price'" all-cycles class="font-display text-5xl font-bold tracking-tight text-ink" />
        <span class="text-lg font-semibold text-ink-soft" data-cycle-text='@json($suffix)'>{{ $suffix[$cycle] ?? $unit }}</span>
    </p>
    <p class="mt-2 text-sm text-ink-soft">
        @unless ($perYear)<x-price :plan="$slug" :cycle="$cycle" all-cycles class="font-semibold text-ink" />/mo, <span data-cycle-text='@json($billed)'>{{ $billed[$cycle] ?? '' }}</span>. @endunless
        Renews at <x-price :plan="$slug" :cycle="$cycle" :field="$perYear ? 'renewal_per_unit' : 'renewal'" all-cycles class="font-semibold text-ink" /><span data-cycle-text='@json($suffix)'>{{ $suffix[$cycle] ?? $unit }}</span>. <x-tax-note />
    </p>

    <x-add-to-cart :plan="$slug" :cycle="$cycle" :variant="$plan['featured'] ? 'btn-primary' : 'btn-outline'" class="mt-6">
        Get {{ $plan['name'] }}
    </x-add-to-cart>

    @if ($specs && $plan['specs'])
        <dl class="mt-7 divide-y divide-line border-y border-line text-[0.9375rem]">
            @foreach ($plan['specs'] as $key => $value)
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-ink-soft">{{ $labels[$key] ?? ucfirst($key) }}</dt>
                    <dd class="text-right font-semibold text-ink">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    <ul class="mt-6 space-y-2.5 text-[0.9375rem] text-ink-soft">
        @foreach ($plan['features'] as $feature)
            <li class="flex gap-2.5"><x-icon.check class="mt-0.5 size-5 shrink-0 text-emerald" />{{ $feature }}</li>
        @endforeach
    </ul>

    @if ($resources)
        {{-- Full server specs: native <details>, works without JS and with the keyboard. --}}
        <details class="group/specs mt-auto pt-6" data-specs-sync>
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 rounded-[var(--radius-control)] border border-line-sky bg-cloud px-4 py-3 text-[0.9375rem] font-semibold text-ink transition-colors hover:border-cobalt hover:text-cobalt [&::-webkit-details-marker]:hidden" aria-controls="{{ $drawerId }}">
                <span class="flex items-center gap-2.5"><x-lucide name="server-cog" class="size-[18px] text-cobalt" />See full server specs</span>
                <x-lucide name="chevron-down" class="size-[18px] transition-transform group-open/specs:rotate-180" />
            </summary>
            <dl id="{{ $drawerId }}" class="mt-3 divide-y divide-line rounded-[var(--radius-control)] border border-line text-sm">
                @foreach ($resources as $key => $value)
                    @php [$label, $icon, $hint] = $resourceLabels[$key] ?? [ucfirst($key), 'circle-dot', null]; @endphp
                    <div class="flex items-start gap-3 px-4 py-3">
                        <span class="mt-0.5 grid size-7 shrink-0 place-items-center rounded-md bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-4" /></span>
                        <dt class="min-w-0 flex-1 text-ink-soft">
                            <span class="block font-medium text-ink">{{ $label }}</span>
                            @if ($hint)<span class="block text-xs leading-snug">{{ $hint }}</span>@endif
                        </dt>
                        <dd class="max-w-[48%] text-right font-semibold text-ink">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </details>
    @endif
</article>
