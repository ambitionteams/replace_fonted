{{-- AI Agent VPS (/ai-vps; the live URL /agent-hosting 301s here): self-managed VPS plans for AI agent and workflow tools. Copy: config('ambition.products.agent'),
     prices: PricingService (group "agent"). The tools are independent open-source projects, linked to their own docs. --}}
@php
    $copy = config('ambition.products.agent');
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $bundle = $copy['bundle'] ?? null;
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['seo_description'] ?? $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <x-product.hero-cta group="agent" label="See agent VPS plans" />
    <x-slot:aside>
        <figure class="mock" aria-label="Example: an agent workflow running on your own VPS">
            <div class="mock-bar">
                <span class="flex items-center gap-2 text-sm font-semibold text-ink"><x-lucide name="server" class="size-4 text-cobalt" />{{ $copy['eyebrow'] }}</span>
                <x-ui.badge variant="muted">Example</x-ui.badge>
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
<section class="bg-paper py-20 md:py-24" aria-labelledby="agent-tools-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="agent-tools-title" :title="$copy['tools_title']" :intro="$copy['tools_intro']" />
        <ul class="mt-12 grid gap-5 md:grid-cols-3">
            @foreach ($copy['tools'] as [$icon, $name, $text, $docs])
                <x-feature-card :icon="$icon" :title="$name">
                    {{ $text }}
                    <x-slot:footer>
                        <x-ui.button :href="$docs" variant="link" icon-right="external-link" class="[&_svg]:size-4" target="_blank" rel="noopener">{{ $name }} documentation<span class="sr-only"> (opens in a new tab)</span></x-ui.button>
                    </x-slot:footer>
                </x-feature-card>
            @endforeach
        </ul>
        @if ($bundle && $pricing->plan($bundle['from']))
            <div class="mt-8 flex flex-col items-start justify-between gap-5 rounded-xl border border-cobalt/25 bg-cobalt-tint/60 px-6 py-6 sm:px-7 md:flex-row md:items-center">
                <div class="flex max-w-2xl gap-4">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-paper text-cobalt shadow-xs" aria-hidden="true"><x-lucide name="boxes" class="size-5" /></span>
                    <div>
                        <h3 class="font-display text-lg font-semibold text-ink">{{ $bundle['title'] }}</h3>
                        <p class="mt-1 text-ink-strong">{{ $bundle['text'] }}</p>
                    </div>
                </div>
                <div class="flex shrink-0 flex-wrap items-center gap-4">
                    <p>{{ $pricing->plan($bundle['from'])['name'] }} from <x-price :plan="$bundle['from']" class="font-display text-xl font-bold text-ink" />/mo</p>
                    <x-ui.button href="#plans" variant="outline" size="sm">See plans</x-ui.button>
                </div>
            </div>
        @endif
    </div>
</section>

<x-product.plans group="agent" title="AI Agent VPS plans" :intro="$copy['plans_intro']" carousel :note="$copy['plans_note'] ?? null" />

{{-- Built around your choices --}}
<section class="bg-paper py-20 md:py-24" aria-labelledby="agent-choices-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="agent-choices-title" :title="$copy['choices_title']" />
        <ul class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($copy['choices'] as [$icon, $name, $text])
                <x-feature-card :icon="$icon" :title="$name">{{ $text }}</x-feature-card>
            @endforeach
        </ul>
    </div>
</section>

<x-product.use-cases :items="$copy['use_cases']" :title="$copy['use_cases_title']" />

<x-product.steps :steps="$copy['steps']" :title="$copy['steps_title']" :intro="$copy['steps_intro']" />

<x-product.why-us set="vps" surface="bg-cloud" />

<x-product.cross-sell :items="['vps', 'vps-managed', 'domains']" title="More ways to run your stack" />

<x-product.faq-section :items="$copy['faq']" title="AI Agent VPS questions" />

<x-cta-band copy="agent" primary-href="#plans" :secondary-href="route('sales')" />
<x-product.schema group="agent" :description="$copy['intro']" />
@endsection
