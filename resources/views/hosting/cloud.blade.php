@php
    $copy = config('ambition.products.cloud');
    $pricing = app(\App\Services\Pricing\PricingService::class);
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <x-product.hero-cta group="cloud" label="See cloud plans" />
    <x-slot:aside>
        <x-art.network-topology class="w-full" />
    </x-slot:aside>
</x-page-hero>

<x-product.plans group="cloud" title="Cloud hosting plans" intro="Every plan has 4 GB of memory and NVMe storage. Pay monthly or yearly; each renews at the same price." />

<x-product.compare group="cloud" :rows="$copy['compare']" />

<section class="border-y border-line bg-paper py-20">
    <div class="mx-auto max-w-7xl px-4">
        <h2 class="text-3xl font-bold md:text-4xl">Cloud hosting or a VPS?</h2>
        <div class="mt-10 grid gap-6 md:grid-cols-3">
            @foreach ([
                ['cloud', 'You are here', 'Websites and stores with a control panel. No server to look after.', 'cloud'],
                ['vps-managed', 'Your own server, run by us', 'Dedicated vCPU and memory, with our server team managing it.', 'server-cog'],
                ['vps', 'Full root access', 'A clean KVM server for custom apps, Docker, databases and bots.', 'terminal'],
            ] as [$group, $when, $why, $icon])
                <a href="{{ $group === 'cloud' ? '#plans' : $pricing->groupUrl($group) }}" @class(['card group block p-7 hover:border-cobalt', 'ring-2 ring-cobalt' => $group === 'cloud'])>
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

<x-product.why-us set="hosting" :stats="true" />

<x-product.use-cases :items="$copy['use_cases'] ?? []" />

<x-product.steps :steps="config('ambition.migration.steps')" :title="config('ambition.migration.title')" :intro="config('ambition.migration.intro')" />

<x-product.cross-sell :items="['domains', 'email', 'vps', 'vps-managed']" class="border-t border-line-sky" />

<x-product.faq-section :items="$copy['faq']" title="Cloud hosting questions" />
<x-product.schema group="cloud" :description="$copy['intro']" />
@endsection
