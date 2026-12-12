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

<x-product.plans group="workspace" title="Everything your team needs, in one plan" intro="Billed yearly per user. Our team sets up DNS and activation, and migrates your old email for free.">
    <x-slot:left>
        <ul class="grid gap-4" aria-label="Email, meetings and chat">
            @foreach (array_slice($copy['included'], 0, 4) as [$icon, $what, $note])
                <li class="tile feature-tile flex items-center gap-4 p-4">
                    <span class="tile-chip" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                    <span class="min-w-0"><span class="block font-semibold text-ink">{{ $what }}</span><span class="block text-sm leading-snug">{{ $note }}</span></span>
                </li>
            @endforeach
        </ul>
    </x-slot:left>
    <x-slot:right>
        <ul class="grid gap-4" aria-label="Files, devices and control">
            @foreach (array_slice($copy['included'], 4) as [$icon, $what, $note])
                <li class="tile feature-tile flex items-center gap-4 p-4 ">
                    <span class="tile-chip" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                    <span class="min-w-0"><span class="block font-semibold text-ink">{{ $what }}</span><span class="block text-sm leading-snug">{{ $note }}</span></span>
                </li>
            @endforeach
        </ul>
    </x-slot:right>
</x-product.plans>

<x-product.use-cases :items="$copy['use_cases']" :title="$copy['uses_title']" :intro="$copy['uses_intro']" surface="bg-paper" />

<x-product.steps :steps="$copy['steps']" :title="$copy['steps_title']" :intro="$copy['steps_intro']" surface="bg-cloud" />

<section class="bg-paper py-16 md:py-20" aria-labelledby="ws-compare-title">
    <div class="mx-auto max-w-4xl px-4">
        <x-section-heading id="ws-compare-title" :title="$copy['compare_title']" intro="Why businesses move from a free address to Google Workspace." align="center" />
        <div class="mt-10 overflow-x-auto rounded-2xl border border-line-sky bg-paper shadow-[var(--shadow-card)]">
            <table class="w-full min-w-[34rem] text-left text-sm">
                <thead class="bg-cloud text-ink">
                    <tr>
                        <th scope="col" class="px-5 py-4 font-semibold">Feature</th>
                        <th scope="col" class="px-5 py-4 font-semibold">Free Gmail</th>
                        <th scope="col" class="bg-cobalt-tint px-5 py-4 font-semibold text-cobalt"><span class="inline-flex items-center gap-2"><x-lucide name="mail-check" class="size-4" />Google Workspace</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($copy['compare'] as [$feature, $free, $ws])
                        <tr>
                            <th scope="row" class="px-5 py-3.5 font-medium text-ink">{{ $feature }}</th>
                            <td class="px-5 py-3.5">@if ($free === 'No')<span class="inline-flex items-center gap-1.5"><x-lucide name="x" class="size-4 text-danger" />No</span>@else{{ $free }}@endif</td>
                            <td class="bg-cobalt-tint/40 px-5 py-3.5 font-semibold text-ink">@if (str_starts_with($ws, 'Yes'))<span class="inline-flex items-center gap-1.5"><x-lucide name="check" class="size-4 text-emerald-strong" />{{ $ws }}</span>@else{{ $ws }}@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>

<section class="border-t border-line-sky bg-cloud py-16 md:py-20" aria-labelledby="own-email-title">
    <div class="mx-auto max-w-7xl px-4">
        <div class="tile tile-wash grid items-center gap-6 p-6 sm:p-8 md:grid-cols-[auto_1fr_auto]" style="--tile: var(--color-violet)">
            <span aria-hidden="true" class="absolute inset-x-0 top-0 h-1 bg-(--tile)"></span>
            <span class="tile-chip size-14 rounded-xl" aria-hidden="true"><x-lucide name="mail" class="size-7" /></span>
            <div>
                <h2 id="own-email-title" class="font-display text-2xl font-bold tracking-tight text-ink">Prefer our own business email?</h2>
                <p class="mt-1">{{ $pricing->group('email')['name'] }}: {{ config('ambition.products.email.menu') }}. A lower-cost choice when you only need email.</p>
            </div>
            <div class="flex flex-wrap items-center gap-4 md:justify-end">
                <p class="text-sm">From <x-price :plan="$pricing->cheapestPlan('email')" class="font-display text-2xl font-bold text-ink" />/mo</p>
                <x-ui.button :href="$pricing->groupUrl('email')" variant="outline" icon="arrow-right">See email plans</x-ui.button>
            </div>
        </div>
    </div>
</section>

<x-product.why-us set="email" surface="bg-paper" />

<x-product.cross-sell :items="['domains', 'email', 'shared']" />

<x-product.faq-section :items="$copy['faq']" title="Google Workspace questions" />

<x-cta-band copy="workspace" primary-href="#plans" :secondary-href="route('sales')" />
<x-product.schema group="workspace" :description="$copy['intro']" />
@endsection
