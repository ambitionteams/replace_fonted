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

<section class="bg-paper py-20 md:py-24" aria-labelledby="own-email-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="own-email-title" title="Prefer our own business email?" />
        <ul class="mt-10 grid max-w-xl">
            <x-feature-card icon="mail" :title="$pricing->group('email')['name']" :href="$pricing->groupUrl('email')">
                {{ config('ambition.products.email.menu') }}
                <x-slot:footer>
                    <p class="flex items-end justify-between gap-3 border-t border-line-sky pt-4 text-sm">
                        <span>From <x-price :plan="$pricing->cheapestPlan('email')" class="font-display text-xl font-bold text-ink" />/mo</span>
                        <span class="grid size-8 place-items-center rounded-full border border-line-sky text-cobalt transition-colors group-hover:border-cobalt group-hover:bg-cobalt-tint" aria-hidden="true"><x-lucide name="arrow-right" class="size-4" /></span>
                    </p>
                </x-slot:footer>
            </x-feature-card>
        </ul>
    </div>
</section>

<x-product.why-us set="email" surface="bg-cloud" />

<x-product.cross-sell :items="['domains', 'email', 'shared']" />

<x-product.faq-section :items="$copy['faq']" title="Google Workspace questions" />

<x-cta-band copy="workspace" primary-href="#plans" :secondary-href="route('sales')" />
<x-product.schema group="workspace" :description="$copy['intro']" />
@endsection
