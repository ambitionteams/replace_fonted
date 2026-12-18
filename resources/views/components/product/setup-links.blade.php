{{--
    One-click app setup links for a plan card (config ambition.setup_links.{group}, built by App\Support\SetupLinks);
    renders nothing for other groups. AI Agent VPS: "Setup n8n / Hermes / OpenClaw / AI Bundle" open the same plan size
    on DeveloperJet (new tab, UTM tagged), like the live ambitionhost.in/agent-hosting page. With `get_on_partner` the
    card's "Get {plan}" button opens DeveloperJet too (owner, 2026-12-18).
    <x-product.setup-links :plan="$plan" />
--}}
@props(['plan'])
@php
    $set = \App\Support\SetupLinks::for($plan);
    $cfg = $set['config'] ?? null;
    $links = $set['links'] ?? [];
@endphp
@if ($links)
    <div {{ $attributes->class('mt-4 rounded-lg border border-line-sky bg-cloud/70 p-3') }} data-setup-links>
        <p class="flex items-center gap-1.5 text-xs font-semibold text-ink-strong"><x-lucide name="rocket" class="size-3.5 text-cobalt" />One-click setup on {{ $cfg['partner'] }}</p>
        <div class="mt-2 flex flex-wrap gap-1.5">
            @foreach ($links as $link)
                <a href="{{ $link[1] }}" target="_blank" rel="noopener" class="inline-flex h-8 items-center gap-1 rounded-md border border-line-strong bg-paper px-2.5 text-[0.8125rem] font-semibold text-ink transition-colors hover:border-cobalt/60 hover:bg-cobalt-tint/50 hover:text-cobalt"
                   aria-label="{{ $link[2] ? $link[0] : 'Setup '.$link[0].' on the '.$plan['name'].' plan at '.$cfg['partner'] }} (opens in a new tab)">{{ $link[2] ? $link[0] : 'Setup '.$link[0] }}<x-lucide name="arrow-up-right" class="size-3.5" /></a>
            @endforeach
        </div>
        <p class="mt-2 text-xs leading-snug text-ink-soft">{{ $cfg['note'] }}</p>
    </div>
@endif
