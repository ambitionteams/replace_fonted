@php
    $copy = config('ambition.products.shared');
    $pricing = app(\App\Services\Pricing\PricingService::class);
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <x-product.hero-cta group="shared" label="See premium plans" />
    <x-slot:aside>
        {{-- Signature visual: a request's journey, India-local, cached at the edge of LiteSpeed. --}}
        <figure class="rounded-[calc(var(--radius-panel)+6px)] border border-line-sky bg-paper/60 p-2 shadow-[var(--shadow-mock)] backdrop-blur" aria-label="How a page request is served on shared hosting">
            <div class="rounded-[var(--radius-panel)] border border-line-sky bg-paper p-6">
                <p class="text-sm">A visitor in Delhi opens <span class="font-semibold text-ink">mybrand.in</span></p>
                <ol class="mt-5 text-sm">
                    @foreach ([
                        ['building-2', 'Request reaches our Indian data center', 'No undersea cable round trip', '~8 ms'],
                        ['shield-check', 'Imunify360 checks the request', 'Bad bots and exploits are blocked', '<1 ms'],
                        ['zap', 'LiteSpeed serves the cached page', 'PHP and the database are not touched', '~3 ms'],
                        ['circle-check', 'Page arrives in the browser', 'Fast first byte, even on mobile data', 'Done'],
                    ] as $i => [$icon, $what, $why, $time])
                        <li class="relative flex gap-3.5 pb-5 last:pb-0">
                            @unless ($loop->last)<span class="absolute left-[17px] top-9 h-[calc(100%-2.25rem)] w-px bg-gradient-to-b from-cobalt/50 to-line-sky" aria-hidden="true"></span>@endunless
                            <span @class(['grid size-9 shrink-0 place-items-center rounded-lg', 'bg-emerald-tint text-emerald-strong' => $loop->last, 'bg-cobalt-tint text-cobalt' => ! $loop->last])><x-lucide :name="$icon" class="size-[18px]" /></span>
                            <span class="min-w-0 flex-1 pt-0.5"><span class="block font-semibold text-ink">{{ $what }}</span>{{ $why }}</span>
                            <span @class(['price mt-1 h-fit shrink-0 rounded-md px-2 py-0.5 text-xs font-semibold', 'bg-emerald-tint text-emerald-strong' => $loop->last, 'bg-cloud text-ink' => ! $loop->last])>{{ $time }}</span>
                        </li>
                    @endforeach
                </ol>
                <p class="mt-5 border-t border-line-sky pt-3 text-xs">Illustrative timings for a cached page served inside India.</p>
            </div>
        </figure>
    </x-slot:aside>
</x-page-hero>

<x-product.plans group="shared" title="Premium hosting plans" intro="LiteSpeed, NVMe, CloudLinux, Imunify360 and free SSL on every plan. Pay monthly or yearly. Free domain on yearly Plus and Pro." />

<section class="bg-paper py-24" aria-labelledby="panel-title">
    <div class="mx-auto max-w-7xl px-4">
        <div class="max-w-2xl">
            <h2 id="panel-title" class="text-4xl font-bold">cPanel, WordPress and a free move, included</h2>
            <p class="mt-4 text-lg">Run everything from the cPanel you know, install WordPress in a click, and let our engineers move your existing site.</p>
        </div>
        <x-art.panel-showcase class="mt-12" selected="cpanel" id="shared-showcase" />
    </div>
</section>

<x-product.architecture :layers="$copy['architecture']" title="Built on the stack serious hosts use" intro="Six layers, each chosen for speed or safety. Visitors only feel the top; you benefit from all of them." />

<x-product.compare group="shared" :rows="$copy['compare']" />

<section class="border-y border-line bg-paper py-20">
    <div class="mx-auto max-w-7xl px-4">
        <h2 class="text-3xl font-bold md:text-4xl">When to move beyond shared hosting</h2>
        <div class="mt-10 grid gap-6 md:grid-cols-3">
            @foreach ([
                ['shared', 'You are here', 'Blogs, portfolios and business sites with up to tens of thousands of visits a month.', 'globe'],
                ['cloud', 'Busy stores and portals', 'Guaranteed CPU and memory for traffic spikes, still fully managed with cPanel.', 'cloud'],
                ['vps', 'Custom apps and full control', 'Root access for Node.js, Python, Docker, databases and bots.', 'server'],
            ] as [$group, $when, $why, $icon])
                <a href="{{ $group === 'shared' ? '#plans' : $pricing->groupUrl($group) }}" @class([
                    'card group block p-7 hover:border-cobalt',
                    'ring-2 ring-cobalt' => $group === 'shared',
                ])>
                    <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>
                    <p class="mt-5 text-sm font-semibold text-cobalt">{{ $when }}</p>
                    <h3 class="mt-2 text-2xl font-bold group-hover:text-cobalt">{{ $pricing->group($group)['name'] }}</h3>
                    <p class="mt-2">{{ $why }}</p>
                    <p class="mt-4 text-sm">From <x-price :plan="$pricing->cheapestPlan($group)" class="font-bold text-ink" />/mo</p>
                </a>
            @endforeach
        </div>
    </div>
</section>

<x-product.steps :steps="$copy['steps']" :title="$copy['steps_title']" />

<x-product.why-us set="hosting" :stats="true" />

<x-product.use-cases :items="$copy['use_cases'] ?? []" />

<x-product.cross-sell :items="['domains', 'email', 'wordpress', 'cloud']" class="border-t border-line-sky" />

<x-product.faq-section :items="$copy['faq']" title="Premium hosting questions" />
<x-product.schema group="shared" :description="$copy['intro']" />
@endsection
