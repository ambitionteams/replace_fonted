@php $copy = config('ambition.products.wordpress'); @endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <x-product.hero-cta group="wordpress" label="See WordPress plans" />
    <x-slot:aside>
        <figure class="mock" aria-label="Example: WordPress site health on {{ config('ambition.brand') }}">
            <div class="flex items-center justify-between border-b border-line bg-ice px-5 py-3">
                <p class="font-display font-semibold text-ink">mybrand.in <span class="font-sans text-sm font-normal text-ink-soft">WordPress Toolkit</span></p>
                <span class="inline-flex items-center gap-2 rounded-full bg-emerald-tint px-2.5 py-1 text-xs font-bold text-emerald-strong"><span class="size-2 rounded-full bg-emerald" aria-hidden="true"></span>Healthy</span>
            </div>
            <dl class="divide-y divide-line">
                @foreach ($copy['dashboard'] as $row)
                    @php [$k, $v] = $row; @endphp
                    <div class="flex items-center justify-between gap-4 px-5 py-3.5 text-sm">
                        <dt class="flex items-center gap-2.5 font-semibold text-ink"><span class="grid size-7 place-items-center rounded-md bg-cobalt-tint text-cobalt"><x-lucide :name="$row[2] ?? 'check'" class="size-4" /></span>{{ $k }}</dt>
                        <dd class="flex items-center gap-2 text-right text-ink-soft"><x-icon.check class="size-4 shrink-0 text-emerald" />{{ $v }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="border-t border-line px-5 py-3 text-xs text-ink-soft">Example dashboard. Your figures depend on your site.</p>
        </figure>
    </x-slot:aside>
</x-page-hero>

<section class="mx-auto max-w-7xl px-4 py-24">
    <h2 class="max-w-3xl text-3xl font-bold md:text-4xl">The four things that keep WordPress sites fast and safe, handled for you</h2>
    <div class="mt-12 grid gap-12 lg:grid-cols-[1fr_1.15fr] lg:items-start">
        <ul class="space-y-8">
            @foreach ($copy['pillars'] as $row)
                @php [$title, $text] = $row; @endphp
                <li class="flex gap-5">
                    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$row[2] ?? 'check'" class="size-6" /></span>
                    <div>
                        <h3 class="text-xl font-bold">{{ $title }}</h3>
                        <p class="mt-2 text-[1.0625rem]">{{ $text }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
        <x-art.lscache-panel class="lg:sticky lg:top-24" />
    </div>
</section>

<x-product.plans group="wordpress" title="Managed WordPress plans" intro="All plans include LiteSpeed Cache, staging, safe auto-updates, daily backups and malware cleanup." />

<x-product.compare group="wordpress" :rows="$copy['compare']" />

<x-product.architecture :layers="config('ambition.products.shared.architecture')" title="Same LiteSpeed NVMe stack, tuned for WordPress" intro="WordPress plans run on the same Indian infrastructure as our shared hosting, with object caching and WordPress-specific firewall rules on top." />

<x-product.steps :steps="$copy['steps']" :title="$copy['steps_title']" />

<x-product.why-us set="hosting" :stats="true" />

<x-product.use-cases :items="$copy['use_cases'] ?? []" />

<x-product.cross-sell :items="['domains', 'email', 'cloud']" class="border-t border-line-sky" />

<x-product.faq-section :items="$copy['faq']" title="WordPress hosting questions" />
<x-product.schema group="wordpress" :description="$copy['intro']" />
@endsection
