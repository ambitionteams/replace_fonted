@extends('layouts.app', [
    'title' => 'Fast Web, Cloud & VPS Hosting in India',
    'description' => 'LiteSpeed NVMe Gen4 hosting from an Indian data center with Imunify360 security, free SSL, free migration, UPI payments and simple invoices.',
])

@php
    /** @var \App\Services\Pricing\PricingService $pricing */
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $trust = config('ambition.trust');
    $cheapest = $pricing->cheapestPlan('shared');
    // Product tiles: [group, Lucide icon, tile colour]. Each tile carries its own colour (CSS .tile --tile).
    $products = [
        ['unlimited', 'infinity', 'var(--color-cobalt)'], ['wordpress', 'layout-template', 'var(--color-indigo)'],
        ['cloud', 'cloud', 'var(--color-cyan)'], ['agency', 'briefcase', 'var(--color-violet)'],
        ['email', 'mail', 'var(--color-cobalt-hover)'], ['vps', 'server', 'var(--color-emerald-strong)'],
        ['vps-managed', 'server-cog', 'var(--color-amber-strong)'], ['rdp', 'monitor', 'var(--color-cobalt)'],
        ['residential', 'house-wifi', 'var(--color-cyan)'], ['agent', 'bot', 'var(--color-rose)'],
    ];
    $tldColours = ['var(--color-cobalt)', 'var(--color-violet)', 'var(--color-emerald-strong)', 'var(--color-rose)', 'var(--color-cyan)', 'var(--color-amber-strong)'];
    $tlds = array_slice($pricing->tlds(featuredOnly: true), 0, 6);
@endphp

@section('content')

{{-- ============================== HERO (themes may override components/home/hero) ============================== --}}
<x-home.hero />

{{-- ============================== STATS: one slim row of coloured figures ============================== --}}
<section aria-label="{{ config('ambition.brand') }} in numbers" class="relative bg-paper">
    <div class="mx-auto max-w-7xl px-4">
        <div class="mt-8 grid grid-cols-2 overflow-hidden rounded-2xl border border-line-sky bg-paper shadow-[var(--shadow-card)] md:grid-cols-4 [&>*]:min-w-0">
            @foreach ([
                [$trust['clients'], 'Websites hosted with us', 'globe', 'var(--color-cobalt)'],
                [config('ambition.status.uptime_30d'), 'Uptime in the last 30 days', 'activity', 'var(--color-emerald-strong)'],
                ['24/7', 'Support in Hindi and English', 'headset', 'var(--color-violet)'],
                ['30 days', 'Refund for new customers', 'rotate-ccw', 'var(--color-rose)'],
            ] as $i => [$figure, $label, $icon, $colour])
                <div @class(['flex items-center gap-3.5 px-5 py-5', 'border-l border-line-sky' => $i % 2 === 1, 'md:border-l' => $i > 0, 'max-md:border-t' => $i > 1]) style="--tile: {{ $colour }}">
                    <span class="tile-chip" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                    <span class="min-w-0">
                        <span class="block font-display text-2xl font-bold leading-tight text-ink">{{ $figure }}</span>
                        <span class="block text-sm leading-snug text-ink-soft">{{ $label }}</span>
                    </span>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ============================== PRODUCTS: small coloured tiles ============================== --}}
<section class="bg-paper pb-16 pt-16 md:pb-20" aria-labelledby="products-title">
    <div class="mx-auto max-w-7xl px-4">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="max-w-2xl">
                <h2 id="products-title" class="text-balance text-3xl font-bold tracking-tight text-ink md:text-4xl">Everything your business needs online</h2>
                <p class="mt-2 text-lg text-ink-soft">Hosting, servers, domains and email, on one account and one invoice.</p>
            </div>
            <x-payment-badges class="md:justify-end" />
        </div>
        <ul class="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
            @foreach ($products as [$group, $icon, $colour])
                @php $slug = $pricing->cheapestPlan($group); $url = $pricing->groupUrl($group); $per = ($pricing->group($group)['per'] ?? 'month') === 'year' ? '/yr' : '/mo'; @endphp
                @if ($url)
                    <li>
                        <a href="{{ $url }}" class="tile tile-wash group flex h-full flex-col p-4" style="--tile: {{ $colour }}">
                            <span class="flex items-start justify-between gap-3">
                                <span class="tile-chip" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                                @if ($slug)
                                    <span class="text-right text-xs text-ink-soft">from <x-price :plan="$slug" class="block font-display text-base font-bold text-ink" />{{ $per }}</span>
                                @endif
                            </span>
                            <span class="mt-3 font-display font-semibold text-ink">{{ $pricing->group($group)['name'] }}</span>
                            <span class="mt-0.5 line-clamp-2 text-sm leading-snug text-ink-soft">{{ config("ambition.products.{$group}.menu") }}</span>
                            <span class="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-cobalt">View plans<x-lucide name="arrow-right" class="size-4 transition-transform group-hover:translate-x-1" /></span>
                        </a>
                    </li>
                @endif
            @endforeach
        </ul>
    </div>
</section>

{{-- ============================== PLANS (compact cards, coloured top strips) ============================== --}}
<x-product.plans group="shared" title="Choose your hosting plan" compact
    intro="Every hosting plan includes free SSL and free migration, and new customers get a 30-day refund policy on yearly shared and cloud plans if we cannot resolve an issue within 72 hours." />

{{-- ============================== DOMAINS: coloured TLD cards on a soft violet wash ============================== --}}
<section class="relative overflow-hidden border-b border-line-sky bg-linear-to-br from-indigo-tint via-paper to-cyan-tint py-16 md:py-20" aria-labelledby="tld-title">
    <div class="relative mx-auto grid max-w-7xl gap-10 px-4 lg:grid-cols-[1fr_1.5fr] lg:items-center [&>*]:min-w-0">
        <div>
            <span class="inline-flex items-center gap-2 rounded-full bg-paper px-3 py-1 text-sm font-semibold text-violet shadow-xs ring-1 ring-violet/15"><x-lucide name="sparkles" class="size-4" />Domains</span>
            <h2 id="tld-title" class="mt-4 text-balance text-3xl font-bold tracking-tight text-ink md:text-4xl">Your name on the internet, at a fair price</h2>
            <p class="mt-3 text-lg text-ink-soft">Register a new domain or move the one you have. Free DNS management and the lock on, from day one.</p>
            <div class="mt-6 flex flex-wrap gap-3">
                <x-ui.button variant="primary" :href="route('domains.index')" icon="search">Search domains</x-ui.button>
                <x-ui.button variant="outline" :href="route('domains.transfer')" icon="arrow-right-left">Transfer a domain</x-ui.button>
            </div>
        </div>
        <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            @foreach ($tlds as $i => $tld)
                <li>
                    <a href="{{ route('domains.pricing') }}" class="tile group block p-4" style="--tile: {{ $tldColours[$i % count($tldColours)] }}">
                        <span aria-hidden="true" class="absolute inset-x-0 top-0 h-1 bg-(--tile)"></span>
                        <span class="block font-display text-2xl font-bold text-(--tile)">.{{ $tld['tld'] }}</span>
                        <span class="mt-2 block text-sm text-ink-soft"><x-tld-price :tld="$tld['tld']" class="font-display text-lg font-bold text-ink" />/yr</span>
                        <span class="mt-1 block text-xs text-ink-soft">Renews at <x-tld-price :tld="$tld['tld']" action="renew" class="font-semibold text-ink-strong" /></span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</section>

{{-- ============================== PERFORMANCE: interactive speed model + checklist ============================== --}}
<section class="bg-paper py-16 md:py-20" aria-labelledby="perf-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="perf-title" title="Built for speed, not just a low price" intro="Most budget hosts save money on the parts you can't see. These are the parts we spend on." />
        <div class="mt-10 grid gap-8 lg:grid-cols-[1fr_1.1fr] lg:items-start [&>*]:min-w-0">
            <x-art.speed-visualizer class="w-full" />
            <ul class="grid gap-3 sm:grid-cols-2">
                @foreach ([
                    ['Web server', 'zap', 'LiteSpeed Enterprise with LSCache', ['Also', 'Apache'], 'var(--color-amber-strong)'],
                    ['Storage', 'hard-drive', 'NVMe Gen4 SSD in RAID-10', ['Others', 'SATA SSD'], 'var(--color-cobalt)'],
                    ['Server location', 'map-pin', 'India', ['Also', 'USA, Canada, Europe and Singapore'], 'var(--color-rose)'],
                    ['Account isolation', 'boxes', 'CloudLinux limits per account', ['Others', 'One busy site slows all'], 'var(--color-violet)'],
                    ['Malware protection', 'shield-check', 'Imunify360, real-time scanning', ['Others', 'Paid add-on'], 'var(--color-emerald-strong)'],
                    ['Backups', 'archive-restore', 'JetBackup, self-service restore', ['Also', 'Daily, kept for 7 days'], 'var(--color-cyan)'],
                    ['Payments', 'badge-indian-rupee', 'UPI, RuPay, net banking', ['Also', 'International cards'], 'var(--color-indigo)'],
                    ['Support', 'headset', 'Engineers in India, Hindi and English', ['Others', 'Outsourced chat'], 'var(--color-cobalt-hover)'],
                ] as [$row, $icon, $us, [$label, $them], $colour])
                    <li class="tile flex gap-3 p-4" style="--tile: {{ $colour }}">
                        <span class="tile-chip size-9" aria-hidden="true"><x-lucide :name="$icon" class="size-4.5" /></span>
                        <span class="min-w-0">
                            <span class="block text-xs font-medium text-ink-soft">{{ $row }}</span>
                            <span class="mt-0.5 block text-sm font-semibold leading-snug text-ink">{{ $us }}</span>
                            <span class="mt-1 block text-xs text-ink-soft">@if ($label === 'Others')<span class="sr-only">Typical budget host: </span><span aria-hidden="true">Others: </span>@else Also: @endif{{ $them }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>

{{-- ============================== CONTROL PANEL & MIGRATION (tabs) ============================== --}}
<section class="border-y border-line-sky bg-cloud py-16 md:py-20" aria-labelledby="showcase-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="showcase-title" align="center" title="Launch in minutes. Move for free." intro="The tools you already know, a free move from your current host, and engineers on call when you need them." />
        <x-art.panel-showcase class="mt-10" />
        <p class="mt-8 text-center text-sm text-ink-soft">
            Want every limit side by side? <a href="{{ route('hosting.shared') }}#compare" class="font-semibold text-cobalt hover:underline">Compare all premium plans</a>
        </p>
    </div>
</section>

<x-reviews :title="'Businesses across India run on '.config('ambition.brand')" />

{{-- ============================== FAQ ============================== --}}
<section class="bg-paper py-16 md:py-20" aria-labelledby="home-faq-title">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 lg:grid-cols-[1fr_1.6fr] lg:gap-14 [&>*]:min-w-0">
        <div class="lg:sticky lg:top-28 lg:self-start">
            <x-section-heading id="home-faq-title" title="Questions before you switch?" intro="Can't find your answer here? Our team replies within 30 minutes during business hours." />
            <div class="mt-6 flex flex-wrap gap-3">
                <x-ui.button :href="route('contact')" variant="outline" icon="message-circle">Contact us</x-ui.button>
                <x-ui.button :href="route('sales')" variant="secondary" icon="phone">Talk to sales</x-ui.button>
            </div>
        </div>
        <x-faq :items="config('ambition.home_faq')" />
    </div>
</section>

{{-- ============================== CTA (moving gradient) ============================== --}}
<x-cta-band copy="home" animated primary-href="#plans" :secondary-href="route('sales')">
    Shared hosting from <x-price :plan="$cheapest" />/mo, with free migration from your current host.
</x-cta-band>
@endsection
