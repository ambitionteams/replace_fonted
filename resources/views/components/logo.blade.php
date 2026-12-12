{{--
    Brand mark (white-label). With a logo URL in /admin/settings it shows that image. Otherwise the built-in wordmark,
    drawn after the owner's AmbitionHost logo (2026-12-12) in the site's cobalt → indigo instead of green: rising bars,
    the first word with a swoosh over its first letter and a target in place of its last "o", the CamelCase last word
    ("AmbitionHost" -> "Host") in light grey. [data-wordmark] wraps the words (hide it to show the bars only).
--}}
@php
    $name = (string) config('ambition.brand');
    [$first, $last] = preg_match('/^(\S+?)([A-Z][a-z0-9]+)$/u', $name, $m) ? [$m[1], $m[2]] : [$name, ''];
    $o = mb_strrpos($first, 'o');
    $uid = 'lg'.substr(md5(uniqid('', true)), 0, 6); // gradient ids must be unique when the logo appears twice
@endphp
@if (config('ambition.logo_url'))
    <img src="{{ config('ambition.logo_url') }}" alt="{{ $name }}" {{ $attributes->class('h-8 w-auto max-w-[11rem] object-contain') }}>
@else
    <span {{ $attributes->class('inline-flex items-end gap-1.5 leading-none') }} role="img" aria-label="{{ $name }}">
        <svg viewBox="0 0 30 30" class="h-[1.85rem] w-auto shrink-0 sm:h-8" aria-hidden="true">
            <defs><linearGradient id="{{ $uid }}b" x1="0" y1="1" x2="1" y2="0"><stop offset="0" stop-color="#2563EB"/><stop offset="1" stop-color="#4F46E5"/></linearGradient></defs>
            <rect x="0" y="18" width="5.5" height="12" rx="1.6" fill="url(#{{ $uid }}b)"/>
            <rect x="8" y="12" width="5.5" height="18" rx="1.6" fill="url(#{{ $uid }}b)"/>
            <rect x="16" y="6" width="5.5" height="24" rx="1.6" fill="url(#{{ $uid }}b)"/>
            <rect x="24" y="0" width="5.5" height="30" rx="1.6" fill="url(#{{ $uid }}b)"/>
        </svg>
        <span data-wordmark aria-hidden="true" class="relative inline-flex items-baseline whitespace-nowrap font-display text-[1.45rem] font-extrabold tracking-tight sm:text-[1.6rem]">
            {{-- Swoosh over the first letter, like the logo's "A". --}}
            <svg viewBox="0 0 60 16" class="pointer-events-none absolute -top-[0.28em] left-[0.05em] h-[0.6em] w-[2.4em]" aria-hidden="true">
                <defs><linearGradient id="{{ $uid }}s" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#2563EB"/><stop offset="1" stop-color="#4F46E5" stop-opacity=".15"/></linearGradient></defs>
                <path d="M2 15 C 18 4, 38 1, 58 3 C 40 4, 22 8, 6 15 Z" fill="url(#{{ $uid }}s)"/>
            </svg>
            <span class="bg-linear-to-r from-cobalt to-indigo bg-clip-text text-transparent">{{ $o !== false ? mb_substr($first, 0, $o) : $first }}</span>@if ($o !== false)<svg viewBox="0 0 24 24" class="mx-[0.02em] inline-block size-[0.74em] shrink-0 self-center translate-y-[0.06em]" aria-hidden="true">
                <circle cx="11" cy="13" r="9.5" fill="none" stroke="#2563EB" stroke-width="2.6"/>
                <circle cx="11" cy="13" r="5.4" fill="none" stroke="#4F46E5" stroke-width="2.4"/>
                <circle cx="11" cy="13" r="2" fill="#E11D48"/>
                <path d="M11 13 21.5 2.5" stroke="#B45309" stroke-width="1.8" stroke-linecap="round"/>
                <path d="M18.6 2.2 22 1.8 21.6 5.2" fill="none" stroke="#B45309" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
            </svg><span class="bg-linear-to-r from-indigo to-indigo bg-clip-text text-transparent">{{ mb_substr($first, $o + 1) }}</span>@endif
            @if ($last !== '')<span class="ml-[0.04em] font-semibold text-slate-400">{{ $last }}</span>@endif
        </span>
    </span>
@endif
