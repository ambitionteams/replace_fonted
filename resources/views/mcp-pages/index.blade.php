{{-- /mcp-server (owner 2026-12-18): the MCP landing page. Copy: config('mcp_guides.landing') via McpPageController. --}}
@php
    $brand = config('ambition.brand');
    $endpoint = \App\Support\Mcp::endpoint();
    $never = \App\Support\Mcp::NEVER;
    $connect = auth()->check() ? route('dashboard.mcp') : route('login');
@endphp
@extends('layouts.app', ['title' => $page['seo_title'], 'description' => $page['description'], 'keywords' => $page['keywords']])

@push('schema')
    <script type="application/ld+json">{!! \App\Support\JsonLd::encode([
        '@type' => 'FAQPage',
        'mainEntity' => array_map(fn ($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $page['faq']),
    ]) !!}</script>
    <script type="application/ld+json">{!! \App\Support\JsonLd::encode([
        '@type' => 'SoftwareApplication',
        'name' => $page['title'],
        'applicationCategory' => 'BusinessApplication',
        'operatingSystem' => 'Any (remote MCP server over HTTPS)',
        'description' => $page['description'],
        'url' => route('mcp.page'),
        'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'INR'],
        'publisher' => ['@type' => 'Organization', 'name' => $brand, 'url' => route('home')],
    ]) !!}</script>
@endpush

@section('content')
<x-page-hero :title="$page['title']" :intro="$page['intro']" badge="Works with ChatGPT, Claude, Cursor and VS Code" badge-icon="bot">
    <div class="mt-7 max-w-2xl rounded-xl border border-line-sky bg-paper/90 p-4 shadow-xs backdrop-blur">
        <p class="text-sm font-semibold text-ink">{{ $brand }} MCP server address</p>
        <div class="mt-2 rounded-lg border border-line-sky bg-ice px-3 py-2 text-[0.9375rem]"><x-copy :value="$endpoint" label="Copy address" /></div>
    </div>
    <div class="mt-6 flex flex-wrap gap-3">
        <x-ui.button :href="$connect" variant="primary" size="lg" icon="plug">Connect your AI app</x-ui.button>
        <x-ui.button href="#guides" variant="outline" size="lg" icon="book-open">Step-by-step guides</x-ui.button>
    </div>
    <x-slot:aside>
        <figure class="mock" aria-label="Example: a chat with an AI assistant connected to {{ $brand }}">
            <div class="mock-bar">
                <span class="flex items-center gap-2 text-sm font-semibold text-ink"><x-lucide name="message-circle" class="size-4 text-cobalt" />AI assistant</span>
                <x-ui.badge variant="muted">Example</x-ui.badge>
            </div>
            <div class="grid gap-3 p-5 text-sm">
                <p class="ml-auto max-w-[85%] rounded-2xl rounded-br-sm bg-cobalt px-4 py-2.5 text-paper">Which of my domains expire this year? Renew the .in one for 2 years.</p>
                <div class="max-w-[90%] rounded-2xl rounded-bl-sm border border-line-sky bg-cloud px-4 py-3 text-ink-strong">
                    <p class="flex items-center gap-1.5 text-xs font-semibold text-cobalt"><x-lucide name="plug" class="size-3.5" />Used {{ $brand }}: list_domains, renew_domain</p>
                    <p class="mt-2">Two domains expire this year: <span class="font-semibold text-ink">mybrand.in</span> (14 Mar) and <span class="font-semibold text-ink">mybrand.co</span> (2 Nov).</p>
                    <p class="mt-1.5">The renewal invoice for mybrand.in (2 years) is ready in your client area.</p>
                </div>
                <p class="flex items-center gap-2 text-xs"><span class="status-dot" aria-hidden="true"></span>Asked for your OK before making the invoice</p>
            </div>
        </figure>
    </x-slot:aside>
</x-page-hero>

{{-- What can you do --}}
<section class="bg-paper py-16 md:py-20" aria-labelledby="mcp-can">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="mcp-can" title="What can you do with {{ $brand }} MCP?" intro="Ask in your own words. The AI app picks the right tool and shows you the answer, or asks before it changes anything." />
        <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" role="list">
            @foreach ($page['can'] as [$icon, $title, $text])
                <li class="feature-tile tile tile-wash flex gap-4 p-5">
                    <span class="tile-chip"><x-lucide :name="$icon" class="size-5" /></span>
                    <span><span class="block font-display font-semibold text-ink">{{ $title }}</span><span class="mt-1 block text-sm leading-relaxed">{{ $text }}</span></span>
                </li>
            @endforeach
        </ul>

        <div class="mt-10 grid gap-6 lg:grid-cols-2">
            <div class="rounded-xl border border-line-sky bg-cloud p-6">
                <h3 class="flex items-center gap-2 font-display text-lg font-semibold text-ink"><x-lucide name="square-check" class="size-5 text-cobalt" />Only if you tick it when you connect</h3>
                <ul class="mt-4 grid gap-4" role="list">
                    @foreach ($page['optional'] as [$icon, $title, $text])
                        <li class="flex gap-3"><span class="grid size-9 shrink-0 place-items-center rounded-lg bg-paper text-cobalt shadow-xs"><x-lucide :name="$icon" class="size-[18px]" /></span><span><span class="block font-semibold text-ink">{{ $title }}</span><span class="text-sm">{{ $text }}</span></span></li>
                    @endforeach
                </ul>
            </div>
            <div class="rounded-xl border border-danger/20 bg-danger-tint p-6" id="never">
                <h3 class="flex items-center gap-2 font-display text-lg font-semibold text-ink"><x-lucide name="ban" class="size-5 text-danger" />Never allowed for AI apps</h3>
                <ul class="mt-4 grid gap-3" role="list">
                    @foreach ($never as $what => $why)
                        <li class="flex gap-3"><x-lucide name="circle-x" class="mt-0.5 size-5 shrink-0 text-danger" /><span><span class="font-semibold text-ink">{{ $what }}.</span> {{ $why }}</span></li>
                    @endforeach
                </ul>
                <p class="mt-4 text-sm">For these, use your client area or a support ticket.</p>
            </div>
        </div>
    </div>
</section>

{{-- How to connect --}}
<section class="border-y border-line-sky bg-cloud py-16 md:py-20" aria-labelledby="mcp-how">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="mcp-how" title="How to connect {{ $brand }} MCP" intro="Three steps in any app. Nothing to install and no coding." />
        <ol class="mt-10 grid gap-4 md:grid-cols-3" role="list">
            @foreach ([
                ['copy', 'Copy the server address', $endpoint],
                ['plug', 'Add it to your AI app', 'In ChatGPT, Claude, Claude Code, Cursor or VS Code, add a custom MCP server or connector with this address.'],
                ['log-in', 'Sign in and allow', 'Log in on the '.$brand.' page, tick the optional rights you want, and press Allow. Done.'],
            ] as [$icon, $title, $text])
                <li class="card flex gap-4 p-5">
                    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-cobalt-tint font-display font-bold text-cobalt">{{ $loop->iteration }}</span>
                    <span class="min-w-0"><span class="flex items-center gap-2 font-display font-semibold text-ink"><x-lucide :name="$icon" class="size-4 text-cobalt" />{{ $title }}</span><span class="mt-1 block break-words text-sm">{{ $text }}</span></span>
                </li>
            @endforeach
        </ol>

        <h3 id="guides" class="mt-14 scroll-mt-24 font-display text-xl font-semibold text-ink">Step-by-step guide for your app</h3>
        <ul class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" role="list">
            @foreach ($guides as $slug => $g)
                <li>
                    <a href="{{ route('mcp.guide.'.$slug) }}" class="tile group flex h-full flex-col p-5" style="--tile: var(--color-{{ $g['colour'] }})">
                        <span class="flex items-center gap-3"><span class="tile-chip"><x-lucide :name="$g['icon']" class="size-5" /></span><span class="font-display text-lg font-semibold text-ink group-hover:text-cobalt">{{ $g['app'] }}</span></span>
                        <span class="mt-3 block text-sm leading-relaxed">{{ $g['title'] }}</span>
                        <span class="mt-auto flex items-center gap-1 pt-4 text-sm font-semibold text-cobalt">Read the guide · {{ $g['minutes'] }} min<x-lucide name="arrow-right" class="size-4" /></span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</section>

{{-- Example prompts --}}
<section class="bg-paper py-16 md:py-20" aria-labelledby="mcp-prompts">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="mcp-prompts" title="Things you can ask" intro="Copy one into your AI app after connecting." />
        <ul class="mt-8 grid gap-3 md:grid-cols-2" role="list">
            @foreach ($page['prompts'] as $prompt)
                <li class="flex items-start gap-3 rounded-xl border border-line-sky bg-paper px-4 py-3 shadow-xs"><x-lucide name="message-square-text" class="mt-0.5 size-5 shrink-0 text-indigo" /><span class="text-ink-strong">"{{ $prompt }}"</span></li>
            @endforeach
        </ul>
    </div>
</section>

{{-- Security --}}
<section class="border-y border-line-sky bg-cloud py-16 md:py-20" aria-labelledby="mcp-security">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="mcp-security" title="You stay in control" intro="Built so an AI app can help with your account and nothing more." />
        <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" role="list">
            @foreach ($page['security'] as [$icon, $title, $text])
                <li class="card flex gap-4 p-5">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-emerald-tint text-emerald-strong"><x-lucide :name="$icon" class="size-5" /></span>
                    <span><span class="block font-display font-semibold text-ink">{{ $title }}</span><span class="mt-1 block text-sm leading-relaxed">{{ $text }}</span></span>
                </li>
            @endforeach
        </ul>
    </div>
</section>

{{-- FAQ --}}
<section class="bg-paper py-16 md:py-20" aria-labelledby="mcp-faq">
    <div class="mx-auto max-w-4xl px-4">
        <x-section-heading id="mcp-faq" title="{{ $brand }} MCP FAQs" align="center" />
        <div class="mt-10 grid gap-3">
            @foreach ($page['faq'] as [$q, $a])
                <details class="group rounded-xl border border-line-sky bg-paper px-5 py-4 shadow-xs open:border-cobalt/40" @if ($loop->first) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-display font-semibold text-ink">{{ $q }}<x-lucide name="chevron-down" class="size-5 shrink-0 text-cobalt transition-transform group-open:rotate-180" /></summary>
                    <p class="mt-3 leading-relaxed">{{ $a }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>

<section class="grad-move bg-linear-to-r from-cobalt to-indigo py-14 text-paper">
    <div class="mx-auto flex max-w-7xl flex-col items-start justify-between gap-6 px-4 md:flex-row md:items-center">
        <div>
            <h2 class="font-display text-3xl font-bold text-paper">Talk to your hosting account</h2>
            <p class="mt-2 max-w-2xl text-paper/90">Free for every {{ $brand }} client. Connect in two minutes and disconnect any time.</p>
        </div>
        <x-ui.button :href="$connect" variant="outline" size="lg" icon="plug" class="border-paper bg-paper text-cobalt hover:bg-cobalt-tint">Connect your AI app</x-ui.button>
    </div>
</section>
@endsection
