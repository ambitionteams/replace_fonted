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

<x-product.plans group="cloud" title="Cloud hosting plans" intro="Every plan has 4 GB of memory and NVMe storage. Pay for 1, 3, 6 or 12 months; each renews at the same price." />

<x-product.compare group="cloud" :rows="$copy['compare']" />

<x-product.ladder current="cloud" title="Cloud hosting or a VPS?" surface="bg-cloud" :items="[
    ['cloud', 'You are here', 'Websites and stores with a control panel. No server to look after.', 'cloud'],
    ['vps-managed', 'Your own server, run by us', 'Dedicated vCPU and memory, with our server team managing it.', 'server-cog'],
    ['vps', 'Full root access', 'A clean KVM server for custom apps, Docker, databases and bots.', 'terminal'],
]" />

<x-product.why-us set="hosting" :stats="true" />

<x-product.use-cases :items="$copy['use_cases'] ?? []" />

<x-product.steps :steps="config('ambition.migration.steps')" :title="config('ambition.migration.title')" :intro="config('ambition.migration.intro')" />

<x-product.cross-sell :items="['domains', 'email', 'vps', 'vps-managed']" surface="bg-cloud" />

<x-product.faq-section :items="$copy['faq']" title="Cloud hosting questions" surface="bg-paper" />

<x-cta-band copy="cloud" primary-href="#plans" :secondary-href="route('sales')" />
<x-product.schema group="cloud" :description="$copy['intro']" />
@endsection
