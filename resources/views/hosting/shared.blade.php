@php
    $copy = config('ambition.products.shared');
    $pricing = app(\App\Services\Pricing\PricingService::class);
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <x-product.hero-cta group="shared" label="See shared plans" />
    <x-slot:aside>
        {{-- Signature visual: a request's journey, India-local, cached at the edge of LiteSpeed. --}}
        <figure class="rounded-[calc(var(--radius-panel)+6px)] border border-line-dark bg-navy/80 p-2 shadow-2xl shadow-black/50 backdrop-blur" aria-label="How a page request is served on shared hosting">
            <div class="rounded-[var(--radius-panel)] border border-line-dark bg-midnight p-6">
                <p class="text-sm">A visitor in Delhi opens <span class="font-semibold text-paper">mybrand.in</span></p>
                <ol class="mt-5 space-y-3 text-sm">
                    @foreach ([
                        ['Request reaches our Indian data center', 'no undersea cable round trip'],
                        ['Imunify360 checks the request', 'bad bots and exploits are blocked'],
                        ['LiteSpeed serves the cached page', 'PHP and the database are not touched'],
                        ['Page arrives', 'fast first byte'],
                    ] as $i => [$what, $why])
                        <li class="flex gap-3">
                            <span @class(['mt-1 size-2.5 shrink-0 rounded-full', 'bg-emerald-bright' => $i === 3, 'bg-cobalt-bright' => $i < 3]) aria-hidden="true"></span>
                            <span><span class="font-semibold text-paper">{{ $what }}</span><br>{{ $why }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>
        </figure>
    </x-slot:aside>
</x-page-hero>

<x-product.plans group="shared" title="Shared hosting plans" intro="Every plan includes free SSL, cPanel, LiteSpeed Cache, Imunify360 and free migration. Longer terms cost less per month." />

<x-product.architecture :layers="$copy['architecture']" title="Built on the stack serious hosts use" intro="Six layers, each chosen for speed or safety. Visitors only feel the top; you benefit from all of them." />

<x-product.compare group="shared" :rows="$copy['compare']" />

<section class="border-y border-line bg-paper py-20">
    <div class="mx-auto max-w-7xl px-4">
        <h2 class="text-3xl font-bold md:text-4xl">When to move beyond shared hosting</h2>
        <div class="mt-10 grid gap-6 md:grid-cols-3">
            @foreach ([
                ['shared', 'You are here', 'Blogs, portfolios and business sites with up to tens of thousands of visits a month.'],
                ['cloud', 'Busy stores and portals', 'Guaranteed CPU and memory for traffic spikes, still fully managed with cPanel.'],
                ['vps', 'Custom apps and full control', 'Root access for Node.js, Python, Docker, databases and bots.'],
            ] as [$group, $when, $why])
                <a href="{{ $group === 'shared' ? '#plans' : $pricing->groupUrl($group) }}" @class([
                    'card group block p-7 hover:border-cobalt',
                    'ring-2 ring-cobalt' => $group === 'shared',
                ])>
                    <p class="text-sm font-semibold text-cobalt">{{ $when }}</p>
                    <h3 class="mt-2 text-2xl font-bold group-hover:text-cobalt">{{ $pricing->group($group)['name'] }}</h3>
                    <p class="mt-2">{{ $why }}</p>
                    <p class="mt-4 text-sm">From <x-price :plan="$pricing->cheapestPlan($group)" class="font-bold text-ink" />/mo</p>
                </a>
            @endforeach
        </div>
    </div>
</section>

<x-product.steps :steps="$copy['steps']" :title="$copy['steps_title']" />

<x-product.faq-section :items="$copy['faq']" title="Shared hosting questions" />
<x-product.schema group="shared" :description="$copy['intro']" />
@endsection
