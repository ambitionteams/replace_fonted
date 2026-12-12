{{--
    Feature card for marketing grids (why us, use cases, what's included, how it works): a small coloured tile.
    icon (Lucide), title, tone (cobalt | indigo | emerald | violet | rose | cyan | amber; empty = the colour follows the
    card's position in its list, see .feature-tile in app.css), as (li default), href (whole card becomes a link).
    Slot = the description; optional `footer` slot (price line, link).
    <x-feature-card icon="shield-check" title="Imunify360">Malware blocked before it lands.</x-feature-card>
--}}
@props(['icon', 'title', 'tone' => null, 'as' => 'li', 'href' => null])
@php
    $tones = [
        'cobalt' => 'var(--color-cobalt)', 'indigo' => 'var(--color-indigo)', 'emerald' => 'var(--color-emerald-strong)',
        'violet' => 'var(--color-violet)', 'rose' => 'var(--color-rose)', 'cyan' => 'var(--color-cyan)', 'amber' => 'var(--color-amber-strong)',
    ];
@endphp
<{{ $as }} {{ $attributes->class(['feature-tile tile tile-wash flex flex-col p-5', 'group focus-within:border-cobalt' => $href])->merge(isset($tones[$tone]) ? ['style' => '--tile: '.$tones[$tone]] : []) }}>
    <span class="tile-chip" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
    <h3 class="mt-4 font-display text-[1.0625rem] font-semibold leading-snug text-ink">
        @if ($href)<a href="{{ $href }}" class="after:absolute after:inset-0 after:rounded-xl group-hover:text-cobalt">{{ $title }}</a>@else{{ $title }}@endif
    </h3>
    @if ($slot->isNotEmpty())<div class="mt-1 flex-1 text-[0.9375rem] leading-relaxed text-ink-soft">{{ $slot }}</div>@endif
    @isset($footer)<div class="mt-4">{{ $footer }}</div>@endisset
</{{ $as }}>
