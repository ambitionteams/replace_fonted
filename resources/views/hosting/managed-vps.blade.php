@php
    $copy = config('ambition.products.vps-managed');
    $pricing = app(\App\Services\Pricing\PricingService::class);
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['seo_description'] ?? $copy['intro']])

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

<section class="bg-paper py-20 md:py-24" aria-labelledby="steps-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="steps-title" title="Pick a server for your management plan" />
        <ul class="mt-12 grid gap-5 md:grid-cols-2 lg:grid-cols-4">
            @foreach (config('ambition.products.vps.series') as $key => $sec)
                <x-feature-card :icon="$sec['icon']" :title="$sec['title']" :href="route('hosting.vps').'#'.$key">{{ $sec['intro'] }}</x-feature-card>
            @endforeach
        </ul>
    </div>
</section>

<section class="border-y border-line-sky bg-cloud py-20 md:py-24" aria-labelledby="includes-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="includes-title" title="Your server, looked after" />
        <ul class="mt-12 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($copy['includes'] as [$icon, $what, $note])
                <x-feature-card :icon="$icon" :title="$what">{{ $note }}</x-feature-card>
            @endforeach
        </ul>
    </div>
</section>

<section class="bg-paper py-20 md:py-24" aria-labelledby="addons-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="addons-title" title="Optional add-ons" intro="Ask our sales team to add these to your managed VPS." />
        <ul class="mt-12 grid gap-5 md:grid-cols-3">
            @foreach (config('ambition_pricing.managed_addons') as [$name, $note, $from])
                <x-feature-card icon="puzzle" :title="$name">
                    {{ $note }}
                    <x-slot:footer>
                        <p class="border-t border-line-sky pt-4 text-sm">Starting at <x-converted-price :amount="$from" class="font-display text-xl font-bold text-ink" />/mo <x-tax-note /></p>
                        <x-ui.button :href="route('sales')" variant="outline" class="mt-4 w-full">Contact sales</x-ui.button>
                    </x-slot:footer>
                </x-feature-card>
            @endforeach
        </ul>
    </div>
</section>

<x-product.why-us set="managed" surface="bg-cloud" />

<x-product.use-cases :items="$copy['use_cases'] ?? []" title="Who a managed VPS is for" surface="bg-paper" />

<x-product.steps :steps="config('ambition.migration.steps')" :title="config('ambition.migration.title')" :intro="config('ambition.migration.intro')" surface="bg-cloud" />

<x-product.faq-section :items="$copy['faq']" title="Managed VPS questions" surface="bg-paper" />

<x-cta-band copy="vps-managed" primary-href="#plans" :secondary-href="route('sales')" />
<x-product.schema group="vps-managed" :description="$copy['intro']" />
@endsection
