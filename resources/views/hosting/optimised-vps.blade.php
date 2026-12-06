@php
    $copy = config('ambition.products.vps-optimised');
    $pricing = app(\App\Services\Pricing\PricingService::class);
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <x-product.hero-cta group="vps-optimised" label="See optimised plans" />
    <x-slot:aside>
        <x-art.server-rack class="mx-auto w-64" />
    </x-slot:aside>
</x-page-hero>

<x-product.plans group="vps-optimised" title="Optimised VPS plans" intro="Self-managed servers with full root access and NVMe storage. Pay monthly or yearly." />

<section class="border-y border-line bg-paper py-20">
    <div class="mx-auto max-w-7xl px-4">
        <h2 class="text-3xl font-bold md:text-4xl">Want us to run it for you?</h2>
        <div class="mt-10 grid gap-6 md:grid-cols-2">
            @foreach ([['vps-managed', 'server-cog'], ['vps', 'terminal']] as [$group, $icon])
                <a href="{{ $pricing->groupUrl($group) }}" class="card group block p-7 hover:border-cobalt">
                    <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>
                    <h3 class="mt-5 text-2xl font-bold group-hover:text-cobalt">{{ $pricing->group($group)['name'] }}</h3>
                    <p class="mt-2">{{ config("ambition.products.{$group}.menu") }}</p>
                    <p class="mt-4 text-sm">From <x-price :plan="$pricing->cheapestPlan($group)" class="font-bold text-ink" />/mo</p>
                </a>
            @endforeach
        </div>
    </div>
</section>

<x-product.faq-section :items="$copy['faq']" title="Optimised VPS questions" />
<x-product.schema group="vps-optimised" :description="$copy['intro']" />
@endsection
