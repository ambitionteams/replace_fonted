@extends('layouts.app', [
    'title' => 'Fast Web, Cloud & AI Hosting in India',
    'description' => 'LiteSpeed NVMe hosting from an Indian data center with Imunify360 security, free SSL, UPI payments and GST invoices. Trusted by 5,000+ websites.',
])

@php
    /** @var \App\Services\Pricing\PricingService $pricing */
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $trust = config('ambition.trust');
    $featured = $pricing->plans('shared');
    $featuredCycles = $featured ? $pricing->cycles($featured[0]['slug']) : [];
    $featuredCycle = $featured ? $pricing->defaultCycle($featured[0]['slug']) : null;
    $more = [
        ['wordpress', route('products.wordpress')],
        ['cloud', route('products.cloud')],
        ['vps', route('products.vps')],
        ['ai', route('hosting.ai')],
        ['reseller', route('products.reseller')],
        ['email', route('products.email')],
    ];
@endphp

@section('content')

{{-- ============================== HERO ============================== --}}
<section class="on-dark relative overflow-hidden bg-midnight">
    <div aria-hidden="true" class="pointer-events-none absolute inset-0 [background-image:linear-gradient(to_right,#1e293b_1px,transparent_1px),linear-gradient(to_bottom,#1e293b_1px,transparent_1px)] [background-size:56px_56px] [mask-image:radial-gradient(ellipse_at_30%_0%,black_25%,transparent_70%)] opacity-60"></div>
    <div aria-hidden="true" class="pointer-events-none absolute -right-40 -top-40 size-[36rem] rounded-full bg-cobalt/20 blur-[120px]"></div>

    <div class="relative mx-auto grid max-w-7xl gap-14 px-4 pb-20 pt-14 md:pt-20 lg:grid-cols-[1.15fr_1fr] lg:items-center">
        <div>
            <a href="{{ route('status') }}" class="inline-flex items-center gap-2.5 rounded-full border border-line-dark bg-paper/5 px-3.5 py-1.5 text-sm font-medium text-paper hover:border-mute">
                <span class="status-dot" aria-hidden="true"></span>
                <span>{{ config('ambition.status.uptime_30d') }} uptime</span>
                <span class="text-mute">in the last 30 days</span>
            </a>
            <h1 class="mt-7 text-[2.6rem] font-bold leading-[1.02] sm:text-6xl lg:text-[4.4rem]">Hosting built for speed in India.</h1>
            <p class="mt-6 max-w-xl text-lg leading-relaxed">
                LiteSpeed web servers on NVMe storage, in an {{ $trust['datacenter'] }}. Free SSL, Imunify360 security and free migration on every plan. Pay by UPI and get a GST invoice.
            </p>

            <x-domain-search id="hero-domain" on-dark class="mt-9 max-w-xl" />
        </div>

        {{-- Example site dashboard: what a customer sees after launch. --}}
        <figure class="relative mx-auto w-full max-w-md lg:mx-0 lg:justify-self-end" aria-label="Example: a website's live performance on AmbitionHost">
            <div class="rounded-[calc(var(--radius-panel)+6px)] border border-line-dark bg-navy/80 p-2 shadow-2xl shadow-black/50 backdrop-blur">
                <div class="rounded-[var(--radius-panel)] border border-line-dark bg-midnight p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm">Example site</p>
                            <p class="font-display text-xl font-semibold text-paper">mybrand.in</p>
                        </div>
                        <span class="inline-flex items-center gap-2 rounded-full bg-emerald-bright/10 px-3 py-1 text-sm font-semibold text-emerald-bright"><span class="status-dot" aria-hidden="true"></span>Live</span>
                    </div>

                    <p class="mt-7 text-sm">Time to first byte, visitors in India</p>
                    <div class="mt-3 space-y-3 text-sm">
                        @foreach ([['AmbitionHost, India', 18, 'text-paper', 'bg-cobalt'], ['Host in Singapore', 52, 'text-mute', 'bg-line-dark'], ['Host in the US', 100, 'text-mute', 'bg-line-dark']] as $i => [$label, $width, $text, $bar])
                            <div>
                                <div class="flex justify-between"><span class="{{ $text }}">{{ $label }}</span></div>
                                <div class="mt-1.5 h-2 rounded-full bg-paper/5"><div class="hero-bar h-2 rounded-full {{ $bar }}" style="--w: {{ $width }}%; animation-delay: {{ 300 + $i * 180 }}ms"></div></div>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-2 text-xs text-mute">Illustrative. Shorter bar is faster: distance adds latency to every request.</p>

                    <dl class="mt-7 grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-line-dark bg-line-dark text-sm">
                        @foreach (['Web server' => 'LiteSpeed', 'Storage' => 'NVMe SSD', 'SSL' => 'Active', 'Security' => 'Imunify360'] as $k => $v)
                            <div class="bg-midnight p-3.5">
                                <dt>{{ $k }}</dt>
                                <dd class="mt-0.5 font-semibold text-paper">{{ $v }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </div>
        </figure>
    </div>
</section>

{{-- ============================== TRUST BAR ============================== --}}
<section aria-label="Why customers trust us" class="border-b border-line bg-paper">
    <div class="mx-auto flex max-w-7xl flex-col gap-8 px-4 py-9 lg:flex-row lg:items-center lg:justify-between">
        <ul class="grid grid-cols-2 gap-x-10 gap-y-5 md:grid-cols-4">
            @foreach ([
                [$trust['websites'], 'Hosted with us', 'M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18M12 3a9 9 0 1 1 0 18 9 9 0 0 1 0-18Z'],
                [$trust['datacenter'], 'Low latency, data stays in India', 'M4 6h16v5H4zM4 13h16v5H4zM8 8.5h.01M8 15.5h.01'],
                [$trust['stack'], 'Faster than Apache on SATA', 'M13 2 4 14h7l-1 8 9-12h-7l1-8Z'],
                [$trust['security'], 'Malware blocked before it lands', 'M12 3 5 6v6c0 4.5 3 7.5 7 9 4-1.5 7-4.5 7-9V6l-7-3Z'],
            ] as [$title, $sub, $icon])
                <li class="flex items-start gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                    </span>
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

{{-- ============================== FEATURED PLANS ============================== --}}
<section id="plans" class="scroll-mt-20 bg-ice py-24" data-cycle-scope data-cycle="{{ $featuredCycle }}">
    <div class="mx-auto max-w-7xl px-4">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <div>
                <h2 class="text-4xl font-bold md:text-5xl">Choose your hosting plan</h2>
                <p class="mt-3 max-w-xl text-lg">Every plan includes free SSL, free migration and a 30-day money-back guarantee. Longer terms cost less per month.</p>
            </div>
            @if (count($featuredCycles) > 1)
                <x-cycle-toggle :cycles="$featuredCycles" :selected="$featuredCycle" name="home-cycle" class="bg-paper" />
            @endif
        </div>

        <div class="mt-12 grid gap-6 lg:grid-cols-3">
            @foreach ($featured as $plan)
                <x-plan-card :plan="$plan" :cycle="$featuredCycle" />
            @endforeach
        </div>

        <div class="mt-14">
            <h3 class="text-xl font-bold">Need something else?</h3>
            <ul class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($more as [$group, $url])
                    @php $slug = $pricing->cheapestPlan($group); $per = ($pricing->group($group)['per'] ?? 'month') === 'year' ? '/yr' : '/mo'; @endphp
                    <li>
                        <a href="{{ $url }}" class="group flex items-center justify-between gap-4 rounded-[var(--radius-control)] border border-line bg-paper px-5 py-4 shadow-[var(--shadow-card)] hover:border-cobalt">
                            <span>
                                <span class="block font-display font-semibold text-ink group-hover:text-cobalt">{{ $pricing->group($group)['name'] }}</span>
                                <span class="block text-sm text-ink-soft">{{ $group === 'ai' ? 'Private LLMs and AI agents' : config("ambition.products.{$group}.menu") }}</span>
                            </span>
                            @if ($slug)
                                <span class="shrink-0 text-right text-sm text-ink-soft">from<br><x-price :plan="$slug" class="font-bold text-ink" />{{ $per }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>

{{-- ============================== INFRASTRUCTURE ============================== --}}
<section class="on-dark bg-midnight py-24">
    <div class="mx-auto max-w-7xl px-4">
        <div class="max-w-2xl">
            <h2 class="text-4xl font-bold md:text-5xl">What's under every plan</h2>
            <p class="mt-4 text-lg">Most budget hosts save money on the parts you can't see. These are the parts we spend on.</p>
        </div>

        <div class="mt-12 overflow-x-auto rounded-[var(--radius-panel)] border border-line-dark">
            <table class="w-full min-w-[640px] text-left">
                <caption class="sr-only">AmbitionHost infrastructure compared with a typical budget shared host</caption>
                <thead class="bg-navy text-sm">
                    <tr>
                        <th scope="col" class="px-6 py-4 font-semibold text-mute">Component</th>
                        <th scope="col" class="px-6 py-4 font-semibold text-paper">AmbitionHost</th>
                        <th scope="col" class="px-6 py-4 font-semibold text-mute">Typical budget host</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line-dark">
                    @foreach ([
                        ['Web server', 'LiteSpeed Enterprise with LSCache', 'Apache'],
                        ['Storage', 'NVMe SSD', 'SATA SSD or spinning disks'],
                        ['Server location', 'India', 'Often the US or Europe'],
                        ['Malware protection', 'Imunify360 with real-time scanning', 'Basic scanner, or a paid add-on'],
                        ['Backups', 'Daily on Business and above', 'Weekly, or a paid add-on'],
                        ['Payments & invoices', 'UPI, RuPay, net banking, GST invoice', 'International cards only'],
                        ['Support', 'Engineers in India, 24/7 tickets', 'Outsourced first-line chat'],
                    ] as [$row, $us, $them])
                        <tr>
                            <th scope="row" class="px-6 py-4 font-medium text-mute">{{ $row }}</th>
                            <td class="px-6 py-4 font-semibold text-paper"><span class="flex items-center gap-2.5"><x-icon.check class="size-5 shrink-0 text-emerald-bright" />{{ $us }}</span></td>
                            <td class="px-6 py-4 text-mute">{{ $them }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>

{{-- ============================== TESTIMONIALS ============================== --}}
@if ($testimonials = config('ambition.testimonials'))
    <section class="bg-paper py-24">
        <div class="mx-auto max-w-7xl px-4">
            <h2 class="max-w-2xl text-4xl font-bold md:text-5xl">Businesses across India run on AmbitionHost</h2>
            <div class="mt-12 grid gap-6 md:grid-cols-3">
                @foreach ($testimonials as $t)
                    <figure class="card flex flex-col p-7">
                        <svg class="size-8 text-cobalt" viewBox="0 0 32 32" fill="currentColor" aria-hidden="true"><path d="M13 8H7a3 3 0 0 0-3 3v6a3 3 0 0 0 3 3h3v1a3 3 0 0 1-3 3v3a6 6 0 0 0 6-6V8Zm15 0h-6a3 3 0 0 0-3 3v6a3 3 0 0 0 3 3h3v1a3 3 0 0 1-3 3v3a6 6 0 0 0 6-6V8Z"/></svg>
                        <blockquote class="mt-5 flex-1 text-lg leading-relaxed text-ink">{{ $t['quote'] }}</blockquote>
                        <figcaption class="mt-6 flex items-center justify-between gap-3 border-t border-line pt-5">
                            <span>
                                <span class="block font-semibold text-ink">{{ $t['name'] }}</span>
                                <span class="block text-sm text-ink-soft">{{ $t['role'] }}</span>
                            </span>
                            @if ($t['sample'] ?? false)
                                <span class="rounded-md border border-line px-2 py-0.5 text-xs font-semibold text-ink-soft" title="Placeholder: replace with a real customer review">Sample review</span>
                            @endif
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>
@endif

{{-- ============================== FAQ ============================== --}}
<section class="border-t border-line bg-ice py-24">
    <div class="mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1fr_1.6fr]">
        <div>
            <h2 class="text-4xl font-bold">Questions before you switch?</h2>
            <p class="mt-4 text-lg">Can't find your answer here? Our team replies within a few hours.</p>
            <a href="{{ route('contact') }}" class="btn-outline mt-6">Contact us</a>
        </div>
        <x-faq :items="config('ambition.home_faq')" />
    </div>
</section>

{{-- ============================== CTA ============================== --}}
<section class="bg-cobalt">
    <div class="mx-auto flex max-w-7xl flex-col items-start justify-between gap-8 px-4 py-16 md:flex-row md:items-center">
        <div>
            <h2 class="text-3xl font-bold text-paper md:text-4xl">Launch your website today.</h2>
            <p class="mt-2 text-lg text-paper/90">Shared hosting from <x-price :plan="$pricing->cheapestPlan('shared')" class="font-bold text-paper" />/mo, with free migration from your current host.</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <a href="#plans" class="btn bg-paper text-cobalt hover:bg-cobalt-tint">See hosting plans</a>
            <a href="{{ route('contact') }}" class="btn border border-paper/50 text-paper hover:bg-paper/10">Talk to sales</a>
        </div>
    </div>
</section>

@push('head')
<style>
    .hero-bar { width: var(--w); animation: hero-bar-grow 900ms cubic-bezier(.2,.8,.2,1) both; transform-origin: left; }
    @keyframes hero-bar-grow { from { transform: scaleX(0); } to { transform: scaleX(1); } }
</style>
@endpush
@endsection
