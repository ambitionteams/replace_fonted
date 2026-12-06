@extends('layouts.app', [
    'title' => 'Fast Web, Cloud & AI Hosting in India',
    'description' => 'LiteSpeed NVMe Gen4 hosting from an Indian data center with Imunify360 security, free SSL, free migration, UPI payments and GST invoices.',
])

@php
    /** @var \App\Services\Pricing\PricingService $pricing */
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $trust = config('ambition.trust');
    $cheapest = $pricing->cheapestPlan('shared');
    $freeDomainPlan = $pricing->cheapestPlanWithFreeDomain('shared');
    $more = [
        ['wordpress', 'layout-template'], ['cloud', 'cloud'], ['vps', 'server'],
        ['ai', 'brain'], ['reseller', 'store'], ['email', 'mail'],
    ];
@endphp

@section('content')

{{-- ============================== HERO ============================== --}}
<section class="on-dark relative overflow-hidden bg-midnight">
    <div aria-hidden="true" class="pointer-events-none absolute inset-0 [background-image:linear-gradient(to_right,#1e293b_1px,transparent_1px),linear-gradient(to_bottom,#1e293b_1px,transparent_1px)] [background-size:56px_56px] [mask-image:radial-gradient(ellipse_at_30%_0%,black_25%,transparent_70%)] opacity-60"></div>
    <div aria-hidden="true" class="pointer-events-none absolute -right-40 -top-40 size-[40rem] rounded-full bg-cobalt/25 blur-[130px]"></div>
    <div aria-hidden="true" class="pointer-events-none absolute -bottom-48 left-1/4 size-[28rem] rounded-full bg-emerald/10 blur-[120px]"></div>

    <div class="relative mx-auto grid max-w-7xl gap-14 px-4 pb-16 pt-12 md:pt-16 lg:grid-cols-[1.1fr_1fr] lg:items-center [&>*]:min-w-0">
        <div>
            <div class="flex flex-wrap items-center gap-3">
                @if ($cheapest)
                    <a href="#plans" class="group inline-flex max-w-full flex-wrap items-center gap-x-2 gap-y-1 rounded-full border border-emerald-bright/30 bg-emerald-bright/10 py-1.5 pl-1.5 pr-4 text-sm text-paper hover:border-emerald-bright/60">
                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-strong px-2.5 py-0.5 text-xs font-bold text-paper"><x-lucide name="tag" class="size-3.5" />Offer</span>
                        <span>Starting at <x-price :plan="$cheapest" class="font-bold text-paper" />/mo</span>
                        @if ($freeDomainPlan)
                            <span class="text-mute">+ free {{ $pricing->plan($freeDomainPlan)['free_domain'] }} domain on {{ $pricing->plan($freeDomainPlan)['name'] }}</span>
                        @endif
                        <x-lucide name="arrow-right" class="size-4 text-emerald-bright transition-transform group-hover:translate-x-0.5" />
                    </a>
                @endif
                <x-rating-badge />
            </div>

            <h1 class="mt-7 text-[2.6rem] font-bold leading-[1.02] sm:text-6xl lg:text-[4.2rem]">Hosting built for speed in India.</h1>
            <p class="mt-6 max-w-xl text-lg leading-relaxed">
                LiteSpeed Enterprise on NVMe Gen4 storage, in an {{ $trust['datacenter'] }}. Free SSL, Imunify360 security and free migration on every plan. Pay by UPI and get a GST invoice.
            </p>

            <x-domain-search id="hero-domain" on-dark class="mt-9 max-w-xl" />

            <ul class="mt-8 flex flex-wrap gap-x-6 gap-y-3 text-sm">
                <li><a href="{{ route('status') }}" class="inline-flex items-center gap-2 hover:text-paper"><span class="status-dot" aria-hidden="true"></span><span class="font-semibold text-paper">{{ config('ambition.status.uptime_30d') }}</span> uptime, last 30 days</a></li>
                <li class="inline-flex items-center gap-2"><x-lucide name="truck" class="size-4 text-cobalt-bright" />Free migration</li>
                <li class="inline-flex items-center gap-2"><x-lucide name="badge-indian-rupee" class="size-4 text-cobalt-bright" />UPI & GST invoices</li>
                <li class="inline-flex items-center gap-2"><x-lucide name="rotate-ccw" class="size-4 text-cobalt-bright" />30-day money-back</li>
            </ul>
        </div>

        <x-art.speed-visualizer class="mx-auto w-full max-w-lg lg:mx-0 lg:justify-self-end" />
    </div>

    <x-tld-ticker for="hero-domain" class="relative" />
</section>

{{-- ============================== TRUST BAR ============================== --}}
<section aria-label="Why customers trust us" class="border-b border-line bg-paper">
    <div class="mx-auto flex max-w-7xl flex-col gap-8 px-4 py-9 lg:flex-row lg:items-center lg:justify-between">
        <ul class="grid grid-cols-2 gap-x-10 gap-y-5 md:grid-cols-4">
            @foreach ([
                [$trust['websites'], 'Hosted with us', 'globe'],
                [$trust['datacenter'], 'Low latency, data stays in India', 'building-2'],
                [$trust['stack'], 'Faster than Apache on SATA', 'zap'],
                [$trust['security'], 'Malware blocked before it lands', 'shield-check'],
            ] as [$title, $sub, $icon])
                <li class="flex items-start gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>
                    <span>
                        <span class="block font-display font-semibold text-ink">{{ $title }}</span>
                        <span class="block text-sm text-ink-soft">{{ $sub }}</span>
                    </span>
                </li>
            @endforeach
        </ul>
        <x-payment-badges class="lg:max-w-[15rem] lg:justify-end" />
    </div>
</section>

{{-- ============================== PLANS ============================== --}}
<x-product.plans group="shared" title="Choose your hosting plan"
    intro="Every plan includes free SSL, free migration and a 30-day money-back guarantee. Longer terms cost less per month. Open any plan's full server specs to compare CPU, RAM, I/O and backups." />

<section class="-mt-8 bg-ice pb-20" aria-labelledby="more-title">
    <div class="mx-auto max-w-7xl px-4">
        <h2 id="more-title" class="text-xl font-bold">Need something else?</h2>
        <ul class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($more as [$group, $icon])
                @php $slug = $pricing->cheapestPlan($group); $url = $pricing->groupUrl($group); $per = ($pricing->group($group)['per'] ?? 'month') === 'year' ? '/yr' : '/mo'; @endphp
                @if ($url)
                    <li>
                        <a href="{{ $url }}" class="group flex items-center gap-4 rounded-[var(--radius-control)] border border-line bg-paper px-4 py-4 shadow-[var(--shadow-card)] transition-colors hover:border-cobalt">
                            <span class="grid size-11 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt transition-colors group-hover:bg-cobalt group-hover:text-paper"><x-lucide :name="$icon" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-display font-semibold text-ink group-hover:text-cobalt">{{ $pricing->group($group)['name'] }}</span>
                                <span class="block truncate text-sm text-ink-soft">{{ $group === 'ai' ? 'Private LLMs and AI agents' : config("ambition.products.{$group}.menu") }}</span>
                            </span>
                            @if ($slug)
                                <span class="shrink-0 text-right text-sm text-ink-soft">from<br><x-price :plan="$slug" class="font-bold text-ink" />{{ $per }}</span>
                            @endif
                        </a>
                    </li>
                @endif
            @endforeach
        </ul>
    </div>
</section>

{{-- ============================== CONTROL PANEL & MIGRATION ============================== --}}
<section class="bg-paper py-24" aria-labelledby="showcase-title">
    <div class="mx-auto max-w-7xl px-4">
        <div class="max-w-2xl">
            <h2 id="showcase-title" class="text-4xl font-bold md:text-5xl">Launch in minutes. Move for free.</h2>
            <p class="mt-4 text-lg">The tools you already know, a free move from your current host, and engineers on call when you need them.</p>
        </div>
        <x-art.panel-showcase class="mt-12" />
    </div>
</section>

{{-- ============================== DATA CENTER ============================== --}}
<x-art.datacenter />

{{-- ============================== PERFORMANCE ============================== --}}
<section class="bg-paper py-24" aria-labelledby="perf-title">
    <div class="mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1fr_1.1fr] lg:items-start">
        <div>
            <h2 id="perf-title" class="text-4xl font-bold md:text-5xl">What's under every plan</h2>
            <p class="mt-4 text-lg">Most budget hosts save money on the parts you can't see. These are the parts we spend on.</p>
            <x-art.iops-chart class="mt-10" />
        </div>
        <ul class="divide-y divide-line rounded-[var(--radius-panel)] border border-line bg-paper shadow-[var(--shadow-card)]">
            @foreach ([
                ['Web server', 'zap', 'LiteSpeed Enterprise with LSCache', 'Apache'],
                ['Storage', 'hard-drive', 'NVMe Gen4 SSD in RAID-10', 'SATA SSD or spinning disks'],
                ['Server location', 'map-pin', 'India', 'Often the US or Europe'],
                ['Account isolation', 'boxes', 'CloudLinux LVE limits per account', 'Shared pool: one busy site slows all'],
                ['Malware protection', 'shield-check', 'Imunify360 with real-time scanning', 'Basic scanner, or a paid add-on'],
                ['Backups', 'archive-restore', 'JetBackup, self-service restore', 'Weekly, or a paid add-on'],
                ['Payments & invoices', 'badge-indian-rupee', 'UPI, RuPay, net banking, GST invoice', 'International cards only'],
                ['Support', 'headset', 'Engineers in India, Hindi and English', 'Outsourced first-line chat'],
            ] as [$row, $icon, $us, $them])
                <li class="flex gap-4 p-5">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>
                    <div class="grid flex-1 gap-1 sm:grid-cols-2 sm:gap-4">
                        <p><span class="block text-sm text-ink-soft">{{ $row }}</span><span class="flex items-start gap-2 font-semibold text-ink"><x-lucide name="circle-check" class="mt-0.5 size-[18px] text-emerald" />{{ $us }}</span></p>
                        <p class="text-sm text-ink-soft sm:pt-5"><span class="sr-only">Typical budget host: </span><span class="inline-flex items-start gap-2"><x-lucide name="circle-minus" class="mt-0.5 size-4 text-ink-soft/60" />{{ $them }}</span></p>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</section>

{{-- ============================== COMPARISON MATRIX ============================== --}}
<div class="border-y border-line bg-ice">
    <x-product.compare group="shared" :rows="config('ambition.products.shared.compare')" title="Compare shared hosting plans"
        intro="Every limit, row by row. The header stays in view as you scroll." />
</div>

<x-reviews title="Businesses across India run on AmbitionHost" />

{{-- ============================== FAQ ============================== --}}
<section class="bg-paper py-24">
    <div class="mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1fr_1.6fr]">
        <div>
            <h2 class="text-4xl font-bold">Questions before you switch?</h2>
            <p class="mt-4 text-lg">Can't find your answer here? Our team replies within a few hours.</p>
            <a href="{{ route('contact') }}" class="btn-outline mt-6"><x-lucide name="message-circle" class="size-4" />Contact us</a>
        </div>
        <x-faq :items="config('ambition.home_faq')" />
    </div>
</section>

{{-- ============================== CTA ============================== --}}
<section class="relative overflow-hidden bg-cobalt">
    <div aria-hidden="true" class="pointer-events-none absolute -right-20 -top-24 size-80 rounded-full bg-paper/10 blur-3xl"></div>
    <div class="relative mx-auto flex max-w-7xl flex-col items-start justify-between gap-8 px-4 py-16 md:flex-row md:items-center">
        <div>
            <h2 class="text-3xl font-bold text-paper md:text-4xl">Launch your website today.</h2>
            <p class="mt-2 text-lg text-paper/90">Shared hosting from <x-price :plan="$cheapest" class="font-bold text-paper" />/mo, with free migration from your current host.</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <a href="#plans" class="btn bg-paper text-cobalt hover:bg-cobalt-tint">See hosting plans</a>
            <a href="{{ route('contact') }}" class="btn border border-paper/50 text-paper hover:bg-paper/10">Talk to sales</a>
        </div>
    </div>
</section>
@endsection
