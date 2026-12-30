{{-- /mcp-server/{slug} (owner 2026-12-18): one step-by-step MCP guide per AI app. Copy: config('mcp_guides.guides'). --}}
@php
    $brand = config('ambition.brand');
    $connect = auth()->check() ? route('dashboard.mcp') : route('login');
    $others = array_diff_key($guides, [$slug => 1]);
@endphp
@extends('layouts.app', ['title' => $guide['seo_title'], 'description' => $guide['description'], 'keywords' => $guide['keywords']])

@push('schema')
    <script type="application/ld+json">{!! \App\Support\JsonLd::encode([
        '@type' => 'HowTo',
        'name' => $guide['title'],
        'description' => $guide['description'],
        'totalTime' => 'PT'.$guide['minutes'].'M',
        'tool' => [['@type' => 'HowToTool', 'name' => $guide['app']]],
        'step' => array_map(fn ($s, $i) => ['@type' => 'HowToStep', 'position' => $i + 1, 'name' => $s[0], 'text' => trim($s[1].(isset($s[2]) ? ' '.$s[2] : '')), 'url' => route('mcp.guide.'.$slug).'#step-'.($i + 1)], $guide['steps'], array_keys($guide['steps'])),
    ]) !!}</script>
    <script type="application/ld+json">{!! \App\Support\JsonLd::encode([
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => $brand, 'item' => route('home')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $brand.' MCP server', 'item' => route('mcp.page')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $guide['app'], 'item' => route('mcp.guide.'.$slug)],
        ],
    ]) !!}</script>
    @if ($guide['faq'])
        <script type="application/ld+json">{!! \App\Support\JsonLd::encode([
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn ($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $guide['faq']),
        ]) !!}</script>
    @endif
@endpush

@section('content')
<x-page-hero :title="$guide['title']" :intro="$guide['intro']" :badge="$guide['app'].' · '.$guide['minutes'].' min'" :badge-icon="$guide['icon']">
    <nav aria-label="Breadcrumb" class="mt-6 text-sm"><a href="{{ route('mcp.page') }}" class="font-semibold text-cobalt hover:underline">{{ $brand }} MCP server</a> <span aria-hidden="true">/</span> {{ $guide['app'] }}</nav>
</x-page-hero>

<div class="border-t border-line-sky bg-paper py-12">
    <div class="mx-auto grid max-w-7xl grid-cols-[minmax(0,1fr)] gap-10 px-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <article class="min-w-0 max-w-3xl">
            @if ($guide['needs'])
                <section aria-labelledby="h-needs" class="rounded-xl border border-line-sky bg-cloud p-5">
                    <h2 id="h-needs" class="font-display text-lg font-semibold text-ink">Before you start</h2>
                    <ul class="mt-3 grid gap-2" role="list">
                        @foreach ($guide['needs'] as $need)<li class="flex gap-2.5"><x-lucide name="circle-check" class="mt-1 size-4 shrink-0 text-emerald" />{{ $need }}</li>@endforeach
                    </ul>
                </section>
            @endif

            <h2 class="mt-10 font-display text-2xl font-semibold text-ink">{{ $guide['title'] }}: step by step</h2>
            <ol class="mt-6 grid grid-cols-[minmax(0,1fr)] gap-5" role="list">
                @foreach ($guide['steps'] as $i => $step)
                    <li id="step-{{ $i + 1 }}" class="flex scroll-mt-24 gap-4">
                        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-linear-to-br from-cobalt to-indigo font-display font-bold text-paper shadow-xs">{{ $i + 1 }}</span>
                        <div class="min-w-0 flex-1 pt-1">
                            <h3 class="font-display text-lg font-semibold text-ink">{{ $step[0] }}</h3>
                            <p class="mt-1 leading-relaxed">{{ $step[1] }}</p>
                            @isset($step[2])
                                @if (str_contains($step[2], "\n"))
                                    <pre class="mt-3 overflow-x-auto rounded-lg border border-line-sky bg-ice p-4 font-mono text-sm text-ink">{{ $step[2] }}</pre>
                                @else
                                    <div class="mt-3 rounded-lg border border-line-sky bg-ice px-3 py-2 text-sm"><x-copy :value="$step[2]" /></div>
                                @endif
                            @endisset
                        </div>
                    </li>
                @endforeach
            </ol>

            @if ($guide['after'])
                <h2 class="mt-10 font-display text-xl font-semibold text-ink">After connecting</h2>
                <ul class="mt-4 grid gap-2" role="list">
                    @foreach ($guide['after'] as $line)<li class="flex gap-2.5"><x-lucide name="arrow-right" class="mt-1 size-4 shrink-0 text-cobalt" />{{ $line }}</li>@endforeach
                </ul>
            @endif

            <x-ui.alert variant="warning" icon="ban" title="Never allowed for AI apps" class="mt-8">
                {{ implode(', ', array_keys(\App\Support\Mcp::NEVER)) }}. Use your client area or a support ticket for these.
            </x-ui.alert>
            @foreach ($guide['notes'] as $note)
                <x-ui.alert variant="info" icon="info" class="mt-3">{{ $note }}</x-ui.alert>
            @endforeach

            @if ($guide['faq'])
                <h2 class="mt-10 font-display text-xl font-semibold text-ink">Questions</h2>
                <div class="mt-4 grid gap-3">
                    @foreach ($guide['faq'] as [$q, $a])
                        <details class="group rounded-xl border border-line-sky bg-paper px-5 py-4 shadow-xs open:border-cobalt/40">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold text-ink">{{ $q }}<x-lucide name="chevron-down" class="size-5 shrink-0 text-cobalt transition-transform group-open:rotate-180" /></summary>
                            <p class="mt-3 leading-relaxed">{{ $a }}</p>
                        </details>
                    @endforeach
                </div>
            @endif

            <div class="mt-10 flex flex-wrap gap-3">
                <x-ui.button :href="$connect" variant="primary" icon="plug">Open AI assistants</x-ui.button>
                <x-ui.button :href="route('mcp.page')" variant="outline" icon="arrow-left">All about {{ $brand }} MCP</x-ui.button>
            </div>
        </article>

        <aside aria-label="Other guides" class="lg:sticky lg:top-24 h-fit">
            <div class="rounded-xl border border-line-sky bg-paper p-5 shadow-xs">
                <p class="font-display font-semibold text-ink">Other AI apps</p>
                <ul class="mt-3 grid gap-1" role="list">
                    @foreach ($others as $s => $g)
                        <li><a href="{{ route('mcp.guide.'.$s) }}" class="flex items-center gap-2.5 rounded-lg px-2 py-2 hover:bg-cloud hover:text-cobalt"><span class="grid size-8 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$g['icon']" class="size-4" /></span><span class="text-sm font-medium">{{ $g['app'] }}</span></a></li>
                    @endforeach
                </ul>
            </div>
            <div class="mt-4 rounded-xl border border-line-sky bg-cloud p-5 text-sm">
                <p class="font-semibold text-ink">Server address</p>
                <div class="mt-2 rounded-lg border border-line-sky bg-paper px-3 py-2"><x-copy :value="\App\Support\Mcp::endpoint()" /></div>
            </div>
        </aside>
    </div>
</div>
@endsection
