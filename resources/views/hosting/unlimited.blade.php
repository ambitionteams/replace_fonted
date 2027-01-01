@php
    $copy = config('ambition.products.unlimited');
    $pricing = app(\App\Services\Pricing\PricingService::class);
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <x-product.hero-cta group="unlimited" label="See unlimited plans" />
    <x-slot:aside>
        <div class="rounded-[calc(var(--radius-panel)+6px)] border border-line-sky bg-paper/60 p-2 shadow-[var(--shadow-mock)] backdrop-blur">
            <ul class="divide-y divide-line-sky rounded-[var(--radius-panel)] border border-line-sky bg-paper" aria-label="Included on every unlimited plan">
                @foreach ([
                    ['hard-drive', 'Unlimited SSD storage', 'From Grow upwards'],
                    ['activity', 'Unlimited bandwidth', 'On every plan'],
                    ['lock', 'Free SSL', 'HTTPS on every site'],
                    ['layout-dashboard', 'Control panel', 'Email, files, databases and installers'],
                    ['globe', 'Free .com domain', 'With Apex, paid yearly'],
                ] as [$icon, $what, $note])
                    <li class="flex items-center gap-3.5 px-5 py-4">
                        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-[18px]" /></span>
                        <span class="min-w-0"><span class="block font-semibold text-ink">{{ $what }}</span><span class="block text-sm">{{ $note }}</span></span>
                    </li>
                @endforeach
            </ul>
        </div>
    </x-slot:aside>
</x-page-hero>

<x-product.plans group="unlimited" title="Unlimited hosting plans" intro="The lowest-cost way to get a site online. Pay for 1, 3, 6 or 12 months; a free .com comes with yearly Apex." />

<x-product.compare group="unlimited" :rows="$copy['compare']" />

<x-product.ladder current="unlimited" title="Need more speed?" surface="bg-cloud" :items="[
    ['unlimited', 'You are here', 'Personal sites, blogs and first business websites.', 'infinity'],
    ['shared', 'NVMe and LiteSpeed', 'Faster storage, LiteSpeed and Imunify360 for business sites.', 'zap'],
    ['cloud', 'Busy stores and portals', '4 GB of memory for traffic spikes, and a free domain on yearly plans.', 'cloud'],
]" />

<x-product.why-us set="hosting" :stats="true" />

<x-product.use-cases :items="$copy['use_cases'] ?? []" />

<x-product.steps :steps="config('ambition.migration.steps')" :title="config('ambition.migration.title')" :intro="config('ambition.migration.intro')" />

<x-product.cross-sell :items="['domains', 'email', 'shared']" surface="bg-cloud" />

<x-product.faq-section :items="$copy['faq']" title="Unlimited hosting questions" surface="bg-paper" />

<x-cta-band copy="unlimited" primary-href="#plans" :secondary-href="route('sales')" />
<x-product.schema group="unlimited" :description="$copy['intro']" />
@endsection
