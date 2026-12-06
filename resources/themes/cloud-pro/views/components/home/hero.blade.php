{{--
    Cloud Pro homepage hero: a centred search console with product tiles underneath.
    Same data contracts as the default hero: PricingService for every price, config('ambition.*') for brand copy.
--}}
@php
    /** @var \App\Services\Pricing\PricingService $pricing */
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $trust = config('ambition.trust');
    $cheapest = $pricing->cheapestPlan('shared');
    $freeDomainPlan = $pricing->cheapestPlanWithFreeDomain('shared');
    $tiles = [['shared', 'server'], ['wordpress', 'layout-template'], ['vps', 'cpu'], ['email', 'mail']];
@endphp
<section class="hero-light relative overflow-hidden" data-theme="cloud-pro">
    <div aria-hidden="true" class="hero-grid pointer-events-none absolute inset-0"></div>
    <div class="relative mx-auto max-w-5xl px-4 pb-14 pt-14 text-center md:pt-20">
        <h1 class="mx-auto max-w-3xl text-[2.5rem] font-bold leading-[1.05] sm:text-6xl">Your website, on fast Indian cloud servers.</h1>
        <p class="mx-auto mt-5 max-w-2xl text-lg leading-relaxed text-ink-soft">
            NVMe storage in an {{ $trust['datacenter'] }}, free SSL and free migration.
            @if ($cheapest)
                Plans from <x-price :plan="$cheapest" class="font-bold text-ink" />/mo <x-tax-note />
            @endif
        </p>

        <div class="mx-auto mt-9 max-w-3xl rounded-[var(--radius-panel)] border border-line-sky bg-paper/80 p-4 text-left shadow-[var(--shadow-mock)] backdrop-blur sm:p-6">
            <p class="flex items-center gap-2 font-semibold text-ink"><x-lucide name="globe" class="size-5 text-cobalt" />Find your domain</p>
            <x-domain-search id="hero-domain" class="mt-3" />
            @if ($freeDomainPlan)
                <p class="mt-3 text-sm text-emerald-strong">Free {{ $pricing->plan($freeDomainPlan)['free_domain'] }} domain with {{ $pricing->plan($freeDomainPlan)['name'] }}.</p>
            @endif
        </div>

        <ul class="mx-auto mt-8 grid max-w-4xl grid-cols-2 gap-3 text-left md:grid-cols-4">
            @foreach ($tiles as [$group, $icon])
                @php $plan = $pricing->cheapestPlan($group); $url = $pricing->groupUrl($group); @endphp
                @if ($plan && $url)
                    <li>
                        <a href="{{ $url }}" class="group flex h-full flex-col rounded-[var(--radius-control)] border border-line-sky bg-paper p-4 transition-colors hover:border-cobalt">
                            <span class="grid size-9 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-5" /></span>
                            <span class="mt-3 font-semibold text-ink group-hover:text-cobalt">{{ $pricing->group($group)['name'] }}</span>
                            <span class="mt-1 text-sm text-ink-soft">From <x-price :plan="$plan" class="font-semibold text-ink" />/mo</span>
                        </a>
                    </li>
                @endif
            @endforeach
        </ul>
    </div>

    <x-tld-ticker for="hero-domain" class="relative" />
</section>
