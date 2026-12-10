{{--
    Homepage hero. A component so a theme can replace just the hero (resources/themes/{slug}/views/components/home/hero.blade.php)
    and keep the rest of the homepage. Data: PricingService (cheapest plan, free-domain offer) and config('ambition.trust').
--}}
@php
    /** @var \App\Services\Pricing\PricingService $pricing */
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $trust = config('ambition.trust');
    $cheapest = $pricing->cheapestPlan('shared');
    $freeDomainPlan = $pricing->cheapestPlanWithFreeDomain('shared');
@endphp
<section class="hero-light relative overflow-hidden">
    <div aria-hidden="true" class="hero-grid pointer-events-none absolute inset-0"></div>
    <div aria-hidden="true" class="pointer-events-none absolute -right-40 -top-40 size-[40rem] rounded-full bg-cobalt/10 blur-[130px]"></div>
    <div aria-hidden="true" class="pointer-events-none absolute -bottom-48 left-1/4 size-[28rem] rounded-full bg-violet/[.07] blur-[120px]"></div>

    <div class="relative mx-auto grid max-w-7xl gap-14 px-4 pb-16 pt-12 md:pt-16 lg:grid-cols-[1.1fr_1fr] lg:items-center [&>*]:min-w-0">
        <div>
            <div class="flex flex-wrap items-center gap-3">
                @if ($cheapest)
                    <a href="#plans" class="group inline-flex max-w-full flex-wrap items-center gap-x-2 gap-y-1 rounded-full border border-emerald/25 bg-paper/80 py-1.5 pl-1.5 pr-4 text-sm text-ink shadow-[var(--shadow-card)] backdrop-blur hover:border-emerald/60">
                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-strong px-2.5 py-0.5 text-xs font-bold text-paper"><x-lucide name="tag" class="size-3.5" />Offer</span>
                        <span>Starting at <x-price :plan="$cheapest" class="font-bold text-ink" />/mo</span>
                        @if ($freeDomainPlan)
                            <span class="text-emerald-strong">+ free {{ $pricing->plan($freeDomainPlan)['free_domain'] }} domain on {{ $pricing->plan($freeDomainPlan)['name'] }}</span>
                        @endif
                        <x-lucide name="arrow-right" class="size-4 text-emerald transition-transform group-hover:translate-x-0.5" />
                    </a>
                @endif
                <x-rating-badge />
            </div>

            <h1 class="mt-7 text-balance text-[2.6rem] font-bold leading-[1.02] tracking-tight sm:text-6xl lg:text-[4.2rem]">Hosting built for speed in India.</h1>
            <p class="mt-6 max-w-xl text-lg leading-relaxed text-ink-soft">
                LiteSpeed Enterprise on NVMe Gen4 storage, in an {{ $trust['datacenter'] }}. Free SSL, Imunify360 security and free migration on every plan. Pay by UPI and get a GST invoice.
            </p>

            <x-domain-search id="hero-domain" class="mt-9 max-w-xl" />

            <div class="mt-6 flex flex-wrap items-center gap-3">
                <x-ui.button variant="primary" href="#plans" icon="rocket">View hosting plans</x-ui.button>
                <x-ui.button variant="outline" :href="$pricing->groupUrl('vps')" icon="cpu">Explore KVM VPS</x-ui.button>
            </div>

            <ul class="mt-8 flex flex-wrap gap-x-6 gap-y-3 text-sm text-ink-soft">
                <li><a href="{{ route('status') }}" class="inline-flex items-center gap-2 hover:text-cobalt"><span class="status-dot" aria-hidden="true"></span><span class="font-semibold text-ink">{{ config('ambition.status.uptime_30d') }}</span> uptime, last 30 days</a></li>
                <li class="inline-flex items-center gap-2"><x-lucide name="truck" class="size-4 text-cobalt" />Free migration</li>
                <li class="inline-flex items-center gap-2"><x-lucide name="badge-indian-rupee" class="size-4 text-cobalt" />UPI & GST invoices</li>
                <li class="inline-flex items-center gap-2"><x-lucide name="rotate-ccw" class="size-4 text-cobalt" />30-day money-back</li>
            </ul>
        </div>

        <x-art.speed-visualizer class="mx-auto w-full max-w-lg lg:mx-0 lg:justify-self-end" />
    </div>

    <x-tld-ticker for="hero-domain" class="relative" />
</section>
