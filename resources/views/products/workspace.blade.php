@php
    $copy = config('ambition.products.workspace');
    $pricing = app(\App\Services\Pricing\PricingService::class);
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <x-product.hero-cta group="workspace" label="See the plan" />
    <x-slot:aside>
        <div class="rounded-[calc(var(--radius-panel)+6px)] border border-line-sky bg-paper/60 p-2 shadow-[var(--shadow-mock)] backdrop-blur">
            <ul class="divide-y divide-line-sky rounded-[var(--radius-panel)] border border-line-sky bg-paper" aria-label="Google Workspace apps">
                @foreach ([
                    ['mail', 'Gmail on your domain', 'support@yourcompany.com'],
                    ['video', 'Google Meet', 'HD meetings and screen sharing'],
                    ['hard-drive', 'Google Drive', '30 GB of cloud storage per user'],
                    ['file-text', 'Docs, Sheets and Slides', 'Edit together in real time'],
                ] as [$icon, $what, $note])
                    <li class="flex items-center gap-3.5 px-5 py-4">
                        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-[18px]" /></span>
                        <span class="min-w-0"><span class="block font-semibold text-ink">{{ $what }}</span><span class="block text-sm">{{ $note }}</span></span>
                    </li>
                @endforeach
            </ul>
        </div>
    </x-slot:aside>
</x-page-hero>

<x-product.plans group="workspace" title="Google Workspace business email" intro="Billed yearly per user. Our team sets up DNS and activation, and migrates your old email for free." />

<section class="bg-paper py-20">
    <div class="mx-auto max-w-7xl px-4">
        <h2 class="text-3xl font-bold md:text-4xl">Prefer our own business email?</h2>
        <a href="{{ $pricing->groupUrl('email') }}" class="card group mt-8 block max-w-xl p-7 hover:border-cobalt">
            <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="mail" /></span>
            <h3 class="mt-5 text-2xl font-bold group-hover:text-cobalt">{{ $pricing->group('email')['name'] }}</h3>
            <p class="mt-2">{{ config('ambition.products.email.menu') }}</p>
            <p class="mt-4 text-sm">From <x-price :plan="$pricing->cheapestPlan('email')" class="font-bold text-ink" />/mo</p>
        </a>
    </div>
</section>

<x-product.why-us set="email" class="border-t border-line-sky" />

<x-product.cross-sell :items="['domains', 'email', 'shared']" class="border-t border-line-sky" />

<x-product.faq-section :items="$copy['faq']" title="Google Workspace questions" />
<x-product.schema group="workspace" :description="$copy['intro']" />
@endsection
