{{--
    Cloud Pro pricing card: spec-first. Key resources as chips at the top, the price in a tinted panel, features in
    two columns. Same props and data contracts as the default plan-card (PricingService, <x-price all-cycles>,
    data-cycle-text savings, <x-add-to-cart>), so every product page and the cycle toggle keep working.
--}}
@props([
    'plan',
    'cycle' => null,
    'specs' => true,
])
@php
    /** @var \App\Services\Pricing\PricingService $pricing */
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $slug = $plan['slug'];
    $cycle ??= $pricing->defaultCycle($slug);
    $perYear = ($pricing->group($plan['group'])['per'] ?? 'month') === 'year';
    $unit = $perYear ? '/yr' : '/mo';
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
    $chips = array_slice(array_intersect_key($resources, array_flip(['cpu', 'ram', 'storage', 'php_workers'])), 0, 3, true);
@endphp
<article data-theme="cloud-pro" {{ $attributes->class([
    'relative flex flex-col overflow-hidden rounded-[var(--radius-panel)] bg-paper',
    'border-2 border-emerald shadow-[var(--shadow-lift)]' => $plan['featured'],
    'border border-line-sky shadow-[var(--shadow-card)]' => ! $plan['featured'],
]) }}>
    <div class="p-6 pb-5">
        <div class="flex items-start justify-between gap-3">
            <h3 class="text-xl font-bold">{{ $plan['name'] }}</h3>
            @if ($plan['featured'])
                <span class="shrink-0 rounded-full bg-emerald-strong px-2.5 py-0.5 text-xs font-bold text-paper">Most popular</span>
            @endif
        </div>
        <p class="mt-1.5 min-h-12 text-[0.9375rem] text-ink-soft">{{ $plan['tagline'] }}</p>
        @if ($chips)
            <ul class="mt-4 flex min-h-[4.75rem] flex-wrap content-start gap-2" aria-label="Key resources">
                @foreach ($chips as $key => $value)
                    @php [$label, $icon] = $resourceLabels[$key] ?? [ucfirst($key), 'circle-dot']; @endphp
                    <li class="inline-flex items-center gap-1.5 rounded-full border border-line-sky bg-cloud px-2.5 py-1 text-sm text-ink">
                        <x-lucide :name="$icon" class="size-3.5 text-cobalt" /><span class="sr-only">{{ $label }}: </span>{{ $value }}
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <div class="border-y border-line-sky bg-cloud-deep px-6 py-5">
        <div class="flex min-h-6 items-center gap-3 text-sm">
            <x-price :plan="$slug" :cycle="$cycle" :field="$perYear ? 'list_per_unit' : 'list'" all-cycles class="text-ink-soft line-through decoration-1" />
            <span class="badge-save" data-cycle-text='@json($savings)' @if (! ($savings[$cycle] ?? '')) hidden @endif>{{ $savings[$cycle] ?? '' }}</span>
        </div>
        <p class="mt-1 flex items-baseline gap-1">
            <x-price :plan="$slug" :cycle="$cycle" :field="$perYear ? 'per_unit' : 'price'" all-cycles class="font-display text-4xl font-bold tracking-tight text-ink" />
            <span class="font-semibold text-ink-soft" data-cycle-text='@json($suffix)'>{{ $suffix[$cycle] ?? $unit }}</span>
        </p>
        <p class="mt-1 text-sm text-ink-soft">@unless ($perYear)<x-price :plan="$slug" :cycle="$cycle" all-cycles class="font-semibold text-ink" />/mo, <span data-cycle-text='@json($billed)'>{{ $billed[$cycle] ?? '' }}</span>. @endunless Renews at <x-price :plan="$slug" :cycle="$cycle" :field="$perYear ? 'renewal_per_unit' : 'renewal'" all-cycles class="font-semibold text-ink" /><span data-cycle-text='@json($suffix)'>{{ $suffix[$cycle] ?? $unit }}</span>. <x-tax-note /></p>
        <x-add-to-cart :plan="$slug" :cycle="$cycle" :variant="$plan['featured'] ? 'btn-primary' : 'btn-outline'" class="mt-4">
            Get {{ $plan['name'] }}
        </x-add-to-cart>
    </div>

    <div class="flex-1 p-6 pt-5">
        @if ($specs && $plan['specs'])
            <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                @foreach ($plan['specs'] as $key => $value)
                    <div class="min-w-0">
                        <dt class="text-ink-soft">{{ $labels[$key] ?? ucfirst($key) }}</dt>
                        <dd class="font-semibold text-ink">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
        <ul class="mt-5 grid grid-cols-1 gap-2 text-sm text-ink-soft sm:grid-cols-2">
            @foreach ($plan['features'] as $feature)
                <li class="flex gap-2"><x-icon.check class="mt-0.5 size-4 shrink-0 text-emerald" />{{ $feature }}</li>
            @endforeach
        </ul>
        @if ($resources)
            <details class="group/specs mt-5" data-specs-sync>
                <summary class="flex cursor-pointer list-none items-center gap-2 text-sm font-semibold text-cobalt hover:underline [&::-webkit-details-marker]:hidden">
                    <x-lucide name="server-cog" class="size-4" />All server specs
                    <x-lucide name="chevron-down" class="size-4 transition-transform group-open/specs:rotate-180" />
                </summary>
                <dl class="mt-3 divide-y divide-line rounded-[var(--radius-control)] border border-line text-sm">
                    @foreach ($resources as $key => $value)
                        @php [$label] = $resourceLabels[$key] ?? [ucfirst($key)]; @endphp
                        <div class="flex justify-between gap-3 px-3 py-2">
                            <dt class="text-ink-soft">{{ $label }}</dt>
                            <dd class="text-right font-semibold text-ink">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </details>
        @endif
    </div>
</article>
