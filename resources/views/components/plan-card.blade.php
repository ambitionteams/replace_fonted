{{--
    Pricing card (kit card look). Price hierarchy: list price + savings badge, big price for the period, per-month line,
    renewal line, then the add-to-cart button. Every amount is an <x-price all-cycles> that follows the surrounding
    [data-cycle-scope] cycle toggle; the savings badge and suffixes switch through data-cycle-text (resources/js/currency.js).
--}}
@props([
    'plan',            // plan array from PricingService::plans()
    'cycle' => null,   // initial cycle (the surrounding [data-cycle-scope] drives changes)
    'specs' => true,
    'compact' => false, // smaller card (homepage): tighter padding, smaller price, first 5 features
    'accent' => null,   // compact only: colour of the top strip (cobalt | violet | emerald | rose | amber | cyan)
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
    $featured = (bool) $plan['featured'];
    $accents = ['cobalt' => 'from-cobalt to-indigo', 'violet' => 'from-indigo to-violet', 'emerald' => 'from-emerald-bright to-cyan', 'rose' => 'from-violet to-rose', 'amber' => 'from-amber to-rose', 'cyan' => 'from-cyan to-cobalt'];
    $pad = $compact ? 'p-5' : 'p-6 sm:p-7';
    $features = $compact ? array_slice($plan['features'] ?? [], 0, 5) : ($plan['features'] ?? []);
@endphp
<article {{ $attributes->class([
    'relative flex flex-col rounded-xl bg-paper',
    'plan-compact overflow-visible transition-[transform,box-shadow] duration-200 hover:-translate-y-1 hover:shadow-[var(--shadow-lift)]' => $compact,
    'border border-emerald shadow-[var(--shadow-lift)] ring-1 ring-emerald' => $featured,
    'border border-line-sky shadow-[var(--shadow-card)]' => ! $featured,
]) }}>
    @if ($compact)
        <span aria-hidden="true" class="absolute inset-x-0 top-0 h-1.5 rounded-t-xl bg-linear-to-r {{ $accents[$accent] ?? $accents['cobalt'] }}"></span>
    @endif
    @if ($featured)
        <x-ui.badge variant="popular" icon="star" class="absolute -top-3 left-6 px-3 py-1 text-[0.8125rem] shadow-sm">Most popular</x-ui.badge>
    @endif

    <div @class([$pad, 'pb-0 sm:pb-0', 'pt-6' => $compact])>
        <h3 @class(['font-display font-semibold text-ink', 'text-xl' => ! $compact, 'text-lg' => $compact])>{{ $plan['name'] }}</h3>
        <p @class(['mt-1.5 leading-snug text-ink-soft', 'min-h-12 text-[0.9375rem]' => ! $compact, 'min-h-10 text-sm' => $compact])>{{ $plan['tagline'] }}</p>

        <div @class(['flex min-h-6 flex-wrap items-center gap-2.5', 'mt-6' => ! $compact, 'mt-4' => $compact])>
            <x-price :plan="$slug" :cycle="$cycle" :field="$perYear ? 'list_per_unit' : 'list'" all-cycles class="text-[0.9375rem] text-ink-soft line-through decoration-1" />
            <x-ui.badge variant="success" :data-cycle-text="json_encode($savings)" :hidden="! ($savings[$cycle] ?? '')">{{ $savings[$cycle] ?? '' }}</x-ui.badge>
        </div>
        <p class="mt-1 flex flex-wrap items-baseline gap-x-1">
            <x-price :plan="$slug" :cycle="$cycle" :field="$perYear ? 'per_unit' : 'price'" all-cycles @class(['font-display font-bold leading-none tracking-tight text-ink', 'text-[2.75rem]' => ! $compact, 'text-[2.125rem]' => $compact]) />
            <span class="text-base font-semibold text-ink-soft" data-cycle-text='@json($suffix)'>{{ $suffix[$cycle] ?? $unit }}</span>
        </p>
        <p @class(['mt-3 leading-relaxed text-ink-soft', 'text-sm' => ! $compact, 'text-[0.8125rem]' => $compact])>
            @unless ($perYear)<x-price :plan="$slug" :cycle="$cycle" all-cycles class="font-semibold text-ink" />/mo, <span data-cycle-text='@json($billed)'>{{ $billed[$cycle] ?? '' }}</span>. @endunless
            Renews at <x-price :plan="$slug" :cycle="$cycle" :field="$perYear ? 'renewal_per_unit' : 'renewal'" all-cycles class="font-semibold text-ink" /><span data-cycle-text='@json($suffix)'>{{ $suffix[$cycle] ?? $unit }}</span>. <x-tax-note />
        </p>

        @if ($partnerUrl = \App\Support\SetupLinks::getUrl($plan))
            {{-- AI Agent VPS: bought on DeveloperJet, same plan size (owner, 2026-12-18) --}}
            <x-ui.button :href="$partnerUrl" :variant="$featured ? 'primary' : 'outline'" size="lg" icon-right="arrow-up-right" target="_blank" rel="noopener" data-partner-get
                :class="'w-full '.($compact ? 'mt-4' : 'mt-6')">Get {{ $plan['name'] }}<span class="sr-only"> on {{ config('ambition.setup_links.'.$plan['group'].'.partner') }} (opens in a new tab)</span></x-ui.button>
        @else
            <x-add-to-cart :plan="$slug" :cycle="$cycle" :variant="$featured ? 'primary' : 'outline'" :class="$compact ? 'mt-4' : 'mt-6'">
                Get {{ $plan['name'] }}
            </x-add-to-cart>
        @endif
        <x-product.setup-links :plan="$plan" />
    </div>

    <div @class(['flex flex-1 flex-col pt-0 sm:pt-0', $pad])>
        @if ($specs && $plan['specs'])
            <dl @class(['divide-y divide-line border-y border-line', 'mt-6 text-[0.9375rem]' => ! $compact, 'mt-4 text-sm' => $compact])>
                @foreach ($plan['specs'] as $key => $value)
                    <div @class(['flex justify-between gap-4', 'py-2.5' => ! $compact, 'py-2' => $compact])>
                        <dt class="text-ink-soft">{{ $labels[$key] ?? ucfirst($key) }}</dt>
                        <dd class="text-right font-semibold text-ink">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif

        @if ($features)
            <ul @class(['text-ink-soft', 'mt-6 space-y-2.5 text-[0.9375rem]' => ! $compact, 'mt-4 space-y-2 text-sm' => $compact])>
                @foreach ($features as $feature)
                    <li class="flex gap-2.5"><span class="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full bg-emerald-tint text-emerald-strong" aria-hidden="true"><x-lucide name="check" class="size-3.5" /></span>{{ $feature }}</li>
                @endforeach
            </ul>
        @endif

        @if ($resources)
            {{-- Full server specs: native <details>, works without JS and with the keyboard. --}}
            <details @class(['group/specs mt-auto', 'pt-6' => ! $compact, 'pt-4' => $compact]) data-specs-sync>
                <summary class="flex h-11 cursor-pointer list-none items-center justify-between gap-3 rounded-lg border border-line-sky bg-cloud px-4 text-[0.9375rem] font-semibold text-ink transition-colors hover:border-cobalt/60 hover:text-cobalt group-open/specs:border-cobalt/40 group-open/specs:bg-cobalt-tint/60 [&::-webkit-details-marker]:hidden" aria-controls="{{ $drawerId }}">
                    <span class="flex items-center gap-2.5"><x-lucide name="server-cog" class="size-4.5 text-cobalt" />See full server specs</span>
                    <x-lucide name="chevron-down" class="size-4.5 transition-transform group-open/specs:rotate-180" />
                </summary>
                <dl id="{{ $drawerId }}" class="mt-3 divide-y divide-line overflow-hidden rounded-lg border border-line-sky text-sm">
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
    </div>
</article>
