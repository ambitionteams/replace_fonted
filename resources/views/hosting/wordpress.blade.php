@php $copy = config('ambition.products.wordpress'); @endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <x-product.hero-cta group="wordpress" label="See WordPress plans" />
    <x-slot:aside>
        <figure class="mock" aria-label="Example: WordPress site health on {{ config('ambition.brand') }}">
            <div class="mock-bar">
                <p class="font-display font-semibold text-ink">mybrand.in <span class="font-sans text-sm font-normal text-ink-soft">WordPress Toolkit</span></p>
                <x-ui.badge variant="success" dot>Healthy</x-ui.badge>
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

<section class="overflow-x-clip bg-paper py-20 md:py-24" aria-labelledby="wp-pillars-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="wp-pillars-title" title="The four things that keep WordPress sites fast and safe, handled for you" />
        <div class="mt-12 grid gap-12 lg:grid-cols-[1fr_1.15fr] lg:items-start [&>*]:min-w-0">
            <ul class="grid gap-4">
                @foreach ($copy['pillars'] as $row)
                    @php [$title, $text] = $row; @endphp
                    <li class="flex gap-4 rounded-xl border border-line-sky bg-paper p-5 shadow-[var(--shadow-card)]">
                        <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt ring-1 ring-inset ring-cobalt/10" aria-hidden="true"><x-lucide :name="$row[2] ?? 'check'" class="size-5" /></span>
                        <div>
                            <h3 class="font-display text-lg font-semibold text-ink">{{ $title }}</h3>
                            <p class="mt-1 text-[0.9375rem] leading-relaxed">{{ $text }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
            <x-art.lscache-panel class="lg:sticky lg:top-24" />
        </div>
    </div>
</section>

<x-product.plans group="wordpress" title="Managed WordPress plans" intro="All plans include LiteSpeed Cache, staging, safe auto-updates, daily backups and malware cleanup." />

<x-product.compare group="wordpress" :rows="$copy['compare']" />

<x-product.architecture :layers="config('ambition.products.shared.architecture')" title="Same LiteSpeed NVMe stack, tuned for WordPress" intro="WordPress plans run on the same Indian infrastructure as our shared hosting, with object caching and WordPress-specific firewall rules on top." />

<x-product.steps :steps="$copy['steps']" :title="$copy['steps_title']" />

<x-product.why-us set="hosting" :stats="true" surface="bg-cloud" />

<x-product.use-cases :items="$copy['use_cases'] ?? []" surface="bg-paper" />

<x-product.cross-sell :items="['domains', 'email', 'cloud']" surface="bg-cloud" />

<x-product.faq-section :items="$copy['faq']" title="WordPress hosting questions" surface="bg-paper" />

<x-cta-band copy="wordpress" primary-href="#plans" :secondary-href="route('sales')" />
<x-product.schema group="wordpress" :description="$copy['intro']" />
@endsection
