@php
    $copy = config('ambition.products.vps-managed');
    $pricing = app(\App\Services\Pricing\PricingService::class);
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <x-product.hero-cta group="vps-managed" label="See management plans" />
    <x-slot:aside>
        <div class="rounded-[calc(var(--radius-panel)+6px)] border border-line-sky bg-paper/60 p-2 shadow-[var(--shadow-mock)] backdrop-blur">
            <ul class="divide-y divide-line-sky rounded-[var(--radius-panel)] border border-line-sky bg-paper" aria-label="Included with managed VPS">
                @foreach (array_slice($copy['includes'], 0, 5) as [$icon, $what, $note])
                    <li class="flex items-center gap-3.5 px-5 py-4">
                        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-[18px]" /></span>
                        <span class="min-w-0"><span class="block font-semibold text-ink">{{ $what }}</span><span class="block text-sm">{{ $note }}</span></span>
                    </li>
                @endforeach
            </ul>
        </div>
    </x-slot:aside>
</x-page-hero>

<x-product.plans group="vps-managed" title="VPS management plans" intro="Choose the level of care, then pick any VPS to run it on. Every management plan is valid on all our VPS servers." />

<section class="bg-paper py-20" aria-labelledby="steps-title">
    <div class="mx-auto max-w-7xl px-4">
        <h2 id="steps-title" class="text-3xl font-bold md:text-4xl">Pick a server for your management plan</h2>
        <div class="mt-10 grid gap-6 md:grid-cols-2 lg:grid-cols-4">
            @foreach (config('ambition.products.vps.series') as $key => $sec)
                <a href="{{ route('hosting.vps') }}#{{ $key }}" class="card group block p-7 hover:border-cobalt">
                    <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$sec['icon']" /></span>
                    <h3 class="mt-5 text-xl font-bold group-hover:text-cobalt">{{ $sec['title'] }}</h3>
                    <p class="mt-2 text-sm">{{ $sec['intro'] }}</p>
                </a>
            @endforeach
        </div>
    </div>
</section>

<section class="border-y border-line-sky bg-cloud py-20" aria-labelledby="includes-title">
    <div class="mx-auto max-w-7xl px-4">
        <h2 id="includes-title" class="text-3xl font-bold md:text-4xl">Your server, looked after</h2>
        <ul class="mt-10 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($copy['includes'] as [$icon, $what, $note])
                <li class="card p-6">
                    <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>
                    <h3 class="mt-4 text-xl font-bold">{{ $what }}</h3>
                    <p class="mt-2">{{ $note }}</p>
                </li>
            @endforeach
        </ul>
    </div>
</section>

<section class="bg-paper py-20" aria-labelledby="addons-title">
    <div class="mx-auto max-w-7xl px-4">
        <h2 id="addons-title" class="text-3xl font-bold md:text-4xl">Optional add-ons</h2>
        <p class="mt-3 max-w-2xl text-lg">Ask our sales team to add these to your managed VPS.</p>
        <ul class="mt-10 grid gap-6 md:grid-cols-3">
            @foreach (config('ambition_pricing.managed_addons') as [$name, $note, $from])
                <li class="card flex flex-col p-6">
                    <h3 class="text-xl font-bold">{{ $name }}</h3>
                    <p class="mt-2 flex-1">{{ $note }}</p>
                    <p class="mt-4 text-sm">Starting at <span class="price font-bold text-ink">{{ $pricing->format($from, 'INR') }}</span>/mo <x-tax-note /></p>
                    <a href="{{ route('sales') }}" class="btn-outline mt-5">Contact sales</a>
                </li>
            @endforeach
        </ul>
    </div>
</section>

<x-product.why-us set="managed" />

<x-product.use-cases :items="$copy['use_cases'] ?? []" title="Who a managed VPS is for" />

<x-product.steps :steps="config('ambition.migration.steps')" :title="config('ambition.migration.title')" :intro="config('ambition.migration.intro')" />

<x-product.faq-section :items="$copy['faq']" title="Managed VPS questions" />
<x-product.schema group="vps-managed" :description="$copy['intro']" />
@endsection
