{{--
    About hero: the brand at the centre of its server locations (ambition.about.locations), traffic flowing along the
    links, slow orbit rings and two fact chips. Decorative (aria-hidden); the facts are repeated in the page text.
--}}
@php
    $about = config('ambition.about');
    // Pin positions (percent of the scene) for up to four locations, and the matching SVG points (viewBox 500 x 400).
    $spots = [[18, 20, 90, 80], [82, 18, 410, 72], [15, 78, 75, 312], [85, 80, 425, 320]];
    $tones = ['var(--color-emerald-strong)', 'var(--color-cobalt)', 'var(--color-rose)', 'var(--color-violet)'];
@endphp
<div class="relative mx-auto aspect-[5/4] w-full max-w-lg" aria-hidden="true">
    <svg viewBox="0 0 500 400" class="absolute inset-0 size-full" fill="none">
        <defs>
            <radialGradient id="about-glow" cx="50%" cy="50%" r="50%"><stop offset="0" stop-color="#DBEAFE" /><stop offset="1" stop-color="#DBEAFE" stop-opacity="0" /></radialGradient>
        </defs>
        <circle cx="250" cy="200" r="190" fill="url(#about-glow)" />
        <g class="orbit-spin"><circle cx="250" cy="200" r="150" stroke="#BFDBFE" stroke-width="1.5" stroke-dasharray="4 10" /></g>
        <circle cx="250" cy="200" r="100" stroke="#DBEAFE" stroke-width="1.5" />
        @foreach (array_slice($spots, 0, count($about['locations'])) as $i => [, , $x, $y])
            <path d="M250 200 Q {{ ($x + 250) / 2 + ($i % 2 ? 30 : -30) }} {{ ($y + 200) / 2 }} {{ $x }} {{ $y }}" stroke="#BFDBFE" stroke-width="2" />
            <path d="M250 200 Q {{ ($x + 250) / 2 + ($i % 2 ? 30 : -30) }} {{ ($y + 200) / 2 }} {{ $x }} {{ $y }}" stroke="#2563EB" stroke-width="2.5" stroke-linecap="round" class="art-flow" style="animation-delay: -{{ $i * 0.7 }}s" />
            <circle cx="{{ $x }}" cy="{{ $y }}" r="9" fill="#2563EB" fill-opacity=".35" class="art-pulse" style="animation-delay: -{{ $i * 0.75 }}s" />
        @endforeach
    </svg>

    {{-- Centre: the brand --}}
    <div class="float-y absolute left-1/2 top-1/2 w-44 -translate-x-1/2 -translate-y-1/2">
        <div class="ring-spin rounded-2xl bg-paper px-4 py-4 text-center shadow-[var(--shadow-lift)]">
            <span class="tile-chip mx-auto size-12 rounded-xl" style="--tile: var(--color-cobalt)"><x-lucide name="server" class="size-6" /></span>
            <p class="mt-2.5 font-display font-semibold text-ink">{{ config('ambition.brand') }}</p>
            <p class="text-xs text-ink-soft">{{ $about['since_label'] }}</p>
        </div>
    </div>

    {{-- Locations --}}
    @foreach (array_slice($about['locations'], 0, 4) as $i => $place)
        <div class="absolute -translate-x-1/2 -translate-y-1/2" style="left: {{ $spots[$i][0] }}%; top: {{ $spots[$i][1] }}%; --tile: {{ $tones[$i] }}">
            <span class="flex items-center gap-1.5 whitespace-nowrap rounded-full border border-line-sky bg-paper py-1 pl-1 pr-3 text-sm font-semibold text-ink shadow-[var(--shadow-card)]">
                <span class="tile-chip size-6 rounded-full"><x-lucide name="map-pin" class="size-3.5" /></span>{{ $place }}
            </span>
        </div>
    @endforeach

    {{-- Fact chips --}}
    <div class="float-y float-y-slow absolute left-1/2 top-[2%] -translate-x-1/2">
        <span class="flex items-center gap-2 whitespace-nowrap rounded-full bg-emerald-tint px-3 py-1.5 text-xs font-semibold text-emerald-strong ring-1 ring-inset ring-emerald/20"><span class="status-dot"></span>{{ config('ambition.trust.uptime') }}</span>
    </div>
    <div class="float-y float-y-late absolute bottom-[2%] left-1/2 -translate-x-1/2">
        <span class="flex items-center gap-2 whitespace-nowrap rounded-full bg-paper px-3 py-1.5 text-xs font-semibold text-ink shadow-[var(--shadow-card)] ring-1 ring-inset ring-line-sky"><x-lucide name="headset" class="size-4 text-cobalt" />24/7 support, {{ config('ambition.contact.languages') }}</span>
    </div>
</div>
