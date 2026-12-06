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

<x-product.plans group="agency" title="Agency hosting plans" intro="Guaranteed CPU, DDR5 memory and NVMe storage, with cPanel users for your clients. Billed monthly." />

<section class="bg-paper py-20" aria-labelledby="why-title">
    <div class="mx-auto max-w-7xl px-4">
        <h2 id="why-title" class="text-3xl font-bold md:text-4xl">Built for agencies and developers</h2>
        <ul class="mt-10 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($copy['features'] as [$icon, $what, $note])
                <li class="card p-6">
                    <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>
                    <h3 class="mt-4 text-xl font-bold">{{ $what }}</h3>
                    <p class="mt-2">{{ $note }}</p>
                </li>
            @endforeach
        </ul>
    </div>
</section>

<x-product.faq-section :items="$copy['faq']" title="Agency hosting questions" />
<x-product.schema group="agency" :description="$copy['intro']" />
@endsection
