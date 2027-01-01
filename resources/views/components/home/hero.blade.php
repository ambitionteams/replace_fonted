{{--
    Homepage hero (centred). A component so a theme can replace just the hero (resources/themes/{slug}/views/components/home/hero.blade.php)
    and keep the rest of the homepage. The domain search sits in the middle at full width, so its live results open
    straight down without moving anything beside them. Data: PricingService (cheapest plans, free-domain offer) and
    config('ambition.home') (headline, lead, shortcuts).
--}}
@php
    /** @var \App\Services\Pricing\PricingService $pricing */
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $home = config('ambition.home');
    $cheapest = $pricing->cheapestPlan('shared');
    $freeDomainPlan = $pricing->cheapestPlanWithFreeDomain('shared');
    [$headline, $highlight] = array_pad($home['headline'] ?? [], 2, '');
@endphp
<section class="hero-light relative overflow-hidden border-b border-line-sky">
    <div aria-hidden="true" class="aurora"><span></span><span></span><span></span><span></span></div>
    <div aria-hidden="true" class="hero-grid pointer-events-none absolute inset-0"></div>

    <div class="relative mx-auto max-w-5xl px-4 pb-14 pt-12 text-center md:pt-16">
        <div class="flex flex-wrap items-center justify-center gap-3">
            @if ($cheapest)
                <a href="#plans" class="group inline-flex max-w-full flex-wrap items-center justify-center gap-x-2 gap-y-1 rounded-full border border-line-sky bg-paper py-1 pl-1 pr-3.5 text-sm text-ink shadow-xs transition-colors hover:border-emerald/50">
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-strong px-2.5 py-0.5 text-xs font-bold text-paper"><x-lucide name="tag" class="size-3.5" />Offer</span>
                    <span>Starting at <x-price :plan="$cheapest" class="font-bold text-ink" />/mo</span>
                    @if ($freeDomainPlan)
                        <span class="text-emerald-strong">+ free {{ $pricing->plan($freeDomainPlan)['free_domain'] }} domain on yearly {{ $pricing->plan($freeDomainPlan)['name'] }}</span>
                    @endif
                    <x-lucide name="arrow-right" class="size-4 text-emerald transition-transform group-hover:translate-x-0.5" />
                </a>
            @endif
            <x-rating-badge />
        </div>

        <h1 class="mx-auto mt-7 max-w-4xl text-balance text-[2.5rem] font-bold leading-[1.05] tracking-[-0.035em] sm:text-6xl lg:text-[4.25rem]">
            {{ $headline }}@if ($highlight) <span class="text-shine">{{ $highlight }}</span>@endif
        </h1>
        <p class="mx-auto mt-6 max-w-2xl text-pretty text-lg leading-relaxed text-ink-soft">{{ $home['lead'] }}</p>

        <x-domain-search id="hero-domain" glow center class="mx-auto mt-9 max-w-3xl" />

        {{-- Shortcuts: one small coloured card per main product, priced live. --}}
        <ul class="mx-auto mt-10 grid max-w-4xl grid-cols-2 gap-3 text-left md:grid-cols-4" aria-label="Popular products">
            @foreach ($home['shortcuts'] ?? [] as [$group, $icon, $colour, $label])
                @php $url = $pricing->groupUrl($group); $slug = $pricing->cheapestPlan($group); $per = ($pricing->group($group)['per'] ?? 'month') === 'year' ? '/yr' : '/mo'; @endphp
                @if ($url)
                    <li>
                        <a href="{{ $url }}" class="tile group flex h-full items-center gap-2.5 bg-paper/90 p-3 backdrop-blur sm:gap-3" style="--tile: {{ $colour }}">
                            <span class="tile-chip size-9" aria-hidden="true"><x-lucide :name="$icon" class="size-4.5" /></span>
                            <span class="min-w-0 flex-1 leading-tight">
                                <span class="block text-sm font-semibold text-ink group-hover:text-cobalt">{{ $label }}</span>
                                @if ($slug)<span class="block text-xs text-ink-soft">from <x-price :plan="$slug" class="font-bold text-ink" />{{ $per }}</span>@endif
                            </span>
                            <x-lucide name="arrow-right" class="size-4 text-ink-soft transition-transform group-hover:translate-x-0.5 group-hover:text-cobalt max-sm:hidden" />
                        </a>
                    </li>
                @endif
            @endforeach
        </ul>

        <ul class="mt-8 flex flex-wrap items-center justify-center gap-x-7 gap-y-3 text-sm text-ink-soft">
            <li><a href="{{ route('status') }}" class="inline-flex items-center gap-2 hover:text-cobalt"><span class="status-dot" aria-hidden="true"></span><span><span class="font-semibold text-ink">{{ config('ambition.status.uptime_30d') }}</span> uptime</span></a></li>
            <li class="inline-flex items-center gap-2"><x-lucide name="lock" class="size-4 text-emerald-strong" />Free SSL</li>
            <li class="inline-flex items-center gap-2"><x-lucide name="truck" class="size-4 text-cobalt" />Free migration</li>
            <li class="inline-flex items-center gap-2"><x-lucide name="headset" class="size-4 text-violet" />24/7 support</li>
            <li class="inline-flex items-center gap-2"><x-lucide name="rotate-ccw" class="size-4 text-rose" />Refund policy on yearly hosting plans</li>
        </ul>
    </div>

    <x-tld-ticker for="hero-domain" class="relative" />
</section>
