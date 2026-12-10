{{-- Agency hosting (/hosting/agency): cPanel accounts for an agency's clients. Copy: config('ambition.products.agency'),
     plans and prices: PricingService (group "agency", edited in /admin/pricing). --}}
@php
    $copy = config('ambition.products.agency');
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <x-product.hero-cta group="agency" label="See agency plans" />
    <x-slot:aside>
        <div class="rounded-[calc(var(--radius-panel)+6px)] border border-line-sky bg-paper/60 p-2 shadow-[var(--shadow-mock)] backdrop-blur">
            <ul class="divide-y divide-line-sky rounded-[var(--radius-panel)] border border-line-sky bg-paper" aria-label="Agency hosting highlights">
                @foreach (array_slice($copy['features'], 0, 4) as [$icon, $what, $note])
                    <li class="flex items-center gap-3.5 px-5 py-4">
                        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-[18px]" /></span>
                        <span class="min-w-0"><span class="block font-semibold text-ink">{{ $what }}</span><span class="block text-sm">{{ $note }}</span></span>
                    </li>
                @endforeach
            </ul>
        </div>
    </x-slot:aside>
</x-page-hero>

<x-product.plans group="agency" title="Agency plans" :intro="$copy['plans_intro']" />

<section class="bg-paper py-20 md:py-24" aria-labelledby="agency-why-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="agency-why-title" title="Built for agencies and developers" intro="One plan for all your client sites, with resources that stay separate." />
        <ul class="mt-12 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($copy['features'] as [$icon, $what, $note])
                <x-feature-card :icon="$icon" :title="$what">{{ $note }}</x-feature-card>
            @endforeach
        </ul>
    </div>
</section>

<x-product.cross-sell :items="['cloud', 'vps-managed', 'vps', 'domains']" title="More ways to host your clients" surface="bg-cloud" />

<x-product.faq-section :items="$copy['faq']" title="Agency hosting questions" surface="bg-paper" />

<x-cta-band copy="agency" primary-href="#plans" :secondary-href="route('sales')" />
<x-product.schema group="agency" :description="$copy['intro']" />
@endsection
