{{-- Residential VPS (/residential-vps, owner 2027-01-01). Copy: config('ambition.products.residential'), prices: PricingService (group residential). --}}
@php
    $copy = config("ambition.products.residential");
@endphp
@extends("layouts.app", ["title" => $copy["seo_title"], "description" => $copy["seo_description"]])

@section("content")
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']" :badge="$copy['badge']" badge-icon="house-wifi">
    <x-product.hero-cta group="residential" label="See plans">
        <x-ui.button href="#systems" variant="outline" size="lg">See operating systems</x-ui.button>
    </x-product.hero-cta>
    <x-slot:aside><x-art.isp-route class="w-full" /></x-slot:aside>
</x-page-hero>

<x-product.use-cases :items="$copy['get']" :title="$copy['get_title']" surface="bg-paper" />

<x-product.plans group="residential" title="Residential VPS plans" :intro="$copy['plans_intro']" />

<x-product.team-order name="Residential VPS" />

<section id="systems" class="scroll-mt-20 bg-paper py-16 md:py-20" aria-labelledby="systems-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="systems-title" :title="$copy['os_title']" :intro="$copy['os_intro']" />
        <ul class="mt-10 grid grid-cols-2 gap-4 sm:grid-cols-4 lg:grid-cols-7">
            @foreach ($copy['os'] as [$name, $type])
                <li class="feature-tile tile tile-wash flex flex-col items-center px-3 py-5 text-center">
                    <span class="tile-chip" aria-hidden="true"><x-lucide :name="$type === 'Linux' ? 'terminal' : 'app-window'" class="size-5" /></span>
                    <span class="mt-3 font-display font-semibold text-ink">{{ $name }}</span>
                    <span class="text-sm">{{ $type }}</span>
                </li>
            @endforeach
        </ul>
    </div>
</section>

<x-product.steps :steps="$copy['steps']" :title="$copy['steps_title']" :intro="$copy['steps_intro']" surface="bg-cloud" />

<x-product.fits :fits="$copy['fits']" :limits="$copy['limits']" />

<x-product.use-cases :items="$copy['use_cases']" title="What people use it for" />

<x-product.cross-sell :items="['rdp', 'vps', 'agent']" title="Need something else?" intro="A ready Windows computer, a self-managed VPS, or a server for AI agents." />

<x-product.faq-section :items="$copy['faq']" title="Residential VPS questions" />

<x-cta-band copy="residential" primary-href="#plans" :secondary-href="route('sales')" />
<x-product.schema group="residential" :description="$copy['seo_description']" />
@endsection
