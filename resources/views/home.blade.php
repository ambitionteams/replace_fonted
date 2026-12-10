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
        ['unlimited', 'infinity'], ['wordpress', 'layout-template'], ['cloud', 'cloud'], ['vps', 'server'],
        ['vps-managed', 'server-cog'], ['ai', 'brain'], ['workspace', 'mail-check'], ['email', 'mail'],
    ];
@endphp

@section('content')

{{-- ============================== HERO (themes may override components/home/hero) ============================== --}}
<x-home.hero />

{{-- ============================== TRUST BAR ============================== --}}
<section aria-label="Why customers trust us" class="border-b border-line-sky bg-paper">
    <div class="mx-auto flex max-w-7xl flex-col gap-8 px-4 py-10 lg:flex-row lg:items-center lg:justify-between">
        <ul class="grid grid-cols-1 gap-x-10 gap-y-6 min-[420px]:grid-cols-2 md:grid-cols-4">
            @foreach ([
                [$trust['websites'], 'Hosted with us', 'globe'],
                [$trust['datacenter'], 'Low latency, data stays in India', 'building-2'],
                [$trust['stack'], 'Faster than Apache on SATA', 'zap'],
                [$trust['security'], 'Malware blocked before it lands', 'shield-check'],
            ] as [$title, $sub, $icon])
                <li class="flex items-start gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt ring-1 ring-inset ring-cobalt/10" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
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

<section class="border-b border-line-sky bg-cloud pb-20 md:pb-24" aria-labelledby="more-title">
    <div class="mx-auto max-w-7xl px-4">
        <div class="flex flex-wrap items-end justify-between gap-3 border-t border-line-sky pt-12">
            <h2 id="more-title" class="text-2xl font-bold tracking-tight">Need something else?</h2>
            <p class="text-sm text-ink-soft">Every product, one account and one GST invoice.</p>
        </div>
        <ul class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($more as [$group, $icon])
                @php $slug = $pricing->cheapestPlan($group); $url = $pricing->groupUrl($group); $per = ($pricing->group($group)['per'] ?? 'month') === 'year' ? '/yr' : '/mo'; @endphp
                @if ($url)
                    <li>
                        <a href="{{ $url }}" class="group flex h-full items-center gap-4 rounded-xl border border-line-sky bg-paper px-4 py-4 shadow-[var(--shadow-card)] transition-[border-color,box-shadow] hover:border-cobalt/50 hover:shadow-[var(--shadow-lift)]">
                            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt ring-1 ring-inset ring-cobalt/10 transition-colors group-hover:bg-cobalt group-hover:text-paper" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-display font-semibold text-ink group-hover:text-cobalt">{{ $pricing->group($group)['name'] }}</span>
                                <span class="block truncate text-sm text-ink-soft">{{ $group === 'ai' ? 'Private LLMs and AI agents' : config("ambition.products.{$group}.menu") }}</span>
                            </span>
                            @if ($slug)
                                <span class="shrink-0 text-right text-xs text-ink-soft">from<br><x-price :plan="$slug" class="text-sm font-bold text-ink" />{{ $per }}</span>
                            @endif
                        </a>
                    </li>
                @endif
            @endforeach
        </ul>
    </div>
</section>

{{-- ============================== CONTROL PANEL & MIGRATION ============================== --}}
<section class="bg-paper py-20 md:py-24" aria-labelledby="showcase-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="showcase-title" size="lg" title="Launch in minutes. Move for free." intro="The tools you already know, a free move from your current host, and engineers on call when you need them." />
        <x-art.panel-showcase class="mt-12" />
    </div>
</section>

{{-- ============================== DATA CENTER ============================== --}}
<x-art.datacenter />

{{-- ============================== PERFORMANCE ============================== --}}
<section class="bg-paper py-20 md:py-24" aria-labelledby="perf-title">
    <div class="mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1fr_1.1fr] lg:items-start [&>*]:min-w-0">
        <div>
            <x-section-heading id="perf-title" size="lg" title="What's under every plan" intro="Most budget hosts save money on the parts you can't see. These are the parts we spend on." />
            <x-art.iops-chart class="mt-10" />
        </div>
        <div class="overflow-hidden rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-card)]">
            <div class="hidden grid-cols-[2.5rem_1fr_1fr] gap-4 border-b border-line bg-ice/80 px-5 py-3 text-xs font-semibold text-ink-soft sm:grid" aria-hidden="true">
                <span></span><span>{{ config('ambition.brand') }}</span><span>Typical budget host</span>
            </div>
            <ul class="divide-y divide-line">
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
                    <li class="flex gap-4 px-5 py-4 transition-colors hover:bg-ice/50">
                        <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                        <div class="grid flex-1 gap-1 sm:grid-cols-2 sm:gap-4">
                            <p><span class="block text-sm text-ink-soft">{{ $row }}</span><span class="flex items-start gap-2 font-semibold text-ink"><x-lucide name="circle-check" class="mt-0.5 size-4.5 text-emerald-strong" />{{ $us }}</span></p>
                            <p class="text-sm text-ink-soft sm:pt-5"><span class="sr-only">Typical budget host: </span><span class="inline-flex items-start gap-2"><x-lucide name="circle-minus" class="mt-0.5 size-4 text-ink-soft/60" />{{ $them }}</span></p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>

{{-- ============================== COMPARISON MATRIX ============================== --}}
<x-product.compare group="shared" :rows="config('ambition.products.shared.compare')" title="Compare premium hosting plans" surface="bg-cloud" class="border-y border-line-sky"
    intro="Every limit, row by row. The header stays in view as you scroll." />

<x-reviews :title="'Businesses across India run on '.config('ambition.brand')" />

{{-- ============================== FAQ ============================== --}}
<section class="bg-paper py-20 md:py-24" aria-labelledby="home-faq-title">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 lg:grid-cols-[1fr_1.6fr] lg:gap-14 [&>*]:min-w-0">
        <div class="lg:sticky lg:top-28 lg:self-start">
            <x-section-heading id="home-faq-title" title="Questions before you switch?" intro="Can't find your answer here? Our team replies within a few hours." />
            <x-ui.button :href="route('contact')" variant="outline" icon="message-circle" class="mt-6">Contact us</x-ui.button>
        </div>
        <x-faq :items="config('ambition.home_faq')" />
    </div>
</section>

{{-- ============================== CTA ============================== --}}
<x-cta-band copy="home" primary-href="#plans" :secondary-href="route('sales')">
    Shared hosting from <x-price :plan="$cheapest" />/mo, with free migration from your current host.
</x-cta-band>
@endsection
