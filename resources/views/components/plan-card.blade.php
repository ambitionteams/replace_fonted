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
    $unit = ($pricing->group($plan['group'])['per'] ?? 'month') === 'year' ? '/yr' : '/mo';
    $savings = [];
    foreach ($pricing->cycles($slug) as $c) {
        $pct = $pricing->quote($slug, $c)['savings_percent'] ?? 0;
        $savings[$c] = $pct > 0 ? "Save {$pct}%" : '';
    }
    $labels = config('ambition.spec_labels');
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
        <x-price :plan="$slug" :cycle="$cycle" field="list_per_unit" all-cycles class="text-ink-soft line-through decoration-1" />
        <span class="badge-save" data-cycle-text='@json($savings)' @if (! ($savings[$cycle] ?? '')) hidden @endif>{{ $savings[$cycle] ?? '' }}</span>
    </div>
    <p class="mt-1 flex items-baseline gap-1">
        <x-price :plan="$slug" :cycle="$cycle" all-cycles class="font-display text-5xl font-bold tracking-tight text-ink" />
        <span class="text-lg font-semibold text-ink-soft">{{ $unit }}</span>
    </p>
    <p class="mt-2 text-sm text-ink-soft">Renews at <x-price :plan="$slug" :cycle="$cycle" field="renewal_per_unit" all-cycles class="font-semibold text-ink" />{{ $unit }}. <x-tax-note /></p>

    <x-add-to-cart :plan="$slug" :cycle="$cycle" :variant="$plan['featured'] ? 'btn-primary' : 'btn-outline'" class="mt-6">
        Get {{ $plan['name'] }}
    </x-add-to-cart>

    @if ($specs && $plan['specs'])
        <dl class="mt-7 divide-y divide-line border-y border-line text-[15px]">
            @foreach ($plan['specs'] as $key => $value)
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-ink-soft">{{ $labels[$key] ?? ucfirst($key) }}</dt>
                    <dd class="text-right font-semibold text-ink">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    <ul class="mt-6 space-y-2.5 text-[15px] text-ink-soft">
        @foreach ($plan['features'] as $feature)
            <li class="flex gap-2.5"><x-icon.check class="mt-0.5 size-5 shrink-0 text-emerald" />{{ $feature }}</li>
        @endforeach
    </ul>
</article>
