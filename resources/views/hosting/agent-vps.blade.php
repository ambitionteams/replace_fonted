{{-- AI Agent VPS (/agent-hosting): self-managed VPS plans for AI agent and workflow tools. Copy: config('ambition.products.agent'),
     prices: PricingService (group "agent"). The tools are independent open-source projects, linked to their own docs. --}}
@php
    $copy = config('ambition.products.agent');
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $bundle = $copy['bundle'] ?? null;
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <x-product.hero-cta group="agent" label="See agent VPS plans" />
    <x-slot:aside>
        <figure class="mock" aria-label="Example: an agent workflow running on your own VPS">
            <div class="mock-bar flex items-center justify-between gap-3 border-b border-line-sky bg-cloud px-4 py-3">
                <span class="flex items-center gap-2 text-sm font-semibold text-ink"><x-lucide name="server" class="size-4 text-cobalt" />{{ $copy['eyebrow'] }}</span>
                <span class="pill-muted">Example</span>
            </div>
            <ol class="space-y-3 p-5" role="list">
                @foreach ([
                    ['webhook', 'New message arrives', 'Trigger'],
                    ['bot', 'Agent reads and plans a reply', 'Your agent'],
                    ['key-round', 'Calls your chosen model API', 'Your API key'],
                    ['send', 'Reply drafted and sent', 'Your apps'],
                ] as [$icon, $label, $meta])
                    <li class="mock-tile flex items-center gap-3 rounded-[var(--radius-control)] border border-line-sky bg-paper px-4 py-3">
                        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-indigo-tint text-indigo"><x-lucide :name="$icon" class="size-[18px]" /></span>
                        <span class="min-w-0 flex-1 font-medium text-ink">{{ $label }}</span>
                        <span class="text-xs text-ink-soft">{{ $meta }}</span>
                    </li>
                @endforeach
            </ol>
            <figcaption class="flex items-center gap-2 border-t border-line-sky px-5 py-3 text-sm"><span class="status-dot" aria-hidden="true"></span>Self-managed Linux VPS, full root access</figcaption>
        </figure>
    </x-slot:aside>
</x-page-hero>

{{-- Bring the tools you love --}}
<section class="bg-paper py-20" aria-labelledby="agent-tools-title">
    <div class="mx-auto max-w-7xl px-4">
        <h2 id="agent-tools-title" class="text-3xl font-bold md:text-4xl">{{ $copy['tools_title'] }}</h2>
        <p class="mt-3 max-w-2xl text-lg">{{ $copy['tools_intro'] }}</p>
        <ul class="mt-10 grid gap-5 md:grid-cols-3">
            @foreach ($copy['tools'] as [$icon, $name, $text, $docs])
                <li class="card flex flex-col p-6">
                    <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt" aria-hidden="true"><x-lucide :name="$icon" /></span>
                    <h3 class="mt-4 text-lg font-bold">{{ $name }}</h3>
                    <p class="mt-1.5 flex-1">{{ $text }}</p>
                    <a href="{{ $docs }}" target="_blank" rel="noopener" class="mt-4 inline-flex items-center gap-1.5 font-semibold text-cobalt hover:underline">{{ $name }} documentation<x-lucide name="external-link" class="size-4" /><span class="sr-only"> (opens in a new tab)</span></a>
                </li>
            @endforeach
        </ul>
        @if ($bundle && $pricing->plan($bundle['from']))
            <div class="mt-8 flex flex-col items-start justify-between gap-5 rounded-[var(--radius-panel)] border border-line-sky bg-cloud px-7 py-6 md:flex-row md:items-center">
                <div class="max-w-2xl">
                    <h3 class="flex items-center gap-2.5 text-xl font-bold"><x-lucide name="boxes" class="size-6 text-cobalt" />{{ $bundle['title'] }}</h3>
                    <p class="mt-1.5">{{ $bundle['text'] }}</p>
                </div>
                <p class="shrink-0">{{ $pricing->plan($bundle['from'])['name'] }} from <x-price :plan="$bundle['from']" class="font-display text-xl font-bold text-ink" />/mo <a href="#plans" class="ml-2 font-semibold text-cobalt hover:underline">See plans</a></p>
            </div>
        @endif
    </div>
</section>

<x-product.plans group="agent" title="AI Agent VPS plans" :intro="$copy['plans_intro']" class="border-y border-line-sky" />

{{-- Built around your choices --}}
<section class="bg-paper py-20" aria-labelledby="agent-choices-title">
    <div class="mx-auto max-w-7xl px-4">
        <h2 id="agent-choices-title" class="text-3xl font-bold md:text-4xl">{{ $copy['choices_title'] }}</h2>
        <ul class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($copy['choices'] as [$icon, $name, $text])
                <li class="card p-6">
                    <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt" aria-hidden="true"><x-lucide :name="$icon" /></span>
                    <h3 class="mt-4 text-lg font-bold">{{ $name }}</h3>
                    <p class="mt-1.5">{{ $text }}</p>
                </li>
            @endforeach
        </ul>
    </div>
</section>

<x-product.use-cases :items="$copy['use_cases']" :title="$copy['use_cases_title']" />

<x-product.steps :steps="$copy['steps']" :title="$copy['steps_title']" :intro="$copy['steps_intro']" />

<x-product.why-us set="vps" class="border-t border-line-sky" />

<x-product.cross-sell :items="['vps', 'vps-managed', 'ai', 'domains']" title="More ways to run your stack" class="border-t border-line-sky" />

<x-product.faq-section :items="$copy['faq']" title="AI Agent VPS questions" />
<x-product.schema group="agent" :description="$copy['intro']" />
@endsection
