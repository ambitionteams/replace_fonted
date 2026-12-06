{{--
    Brand mark (white-label). With a logo URL in /admin/settings it shows that image; otherwise the built-in mark plus
    the brand name, with a CamelCase last word ("AmbitionHost" -> "Host") in cobalt.
--}}
@php
    $name = (string) config('ambition.brand');
    $parts = preg_match('/^(\S+?)([A-Z][a-z0-9]+)$/u', $name, $m) ? [$m[1], $m[2]] : [$name, ''];
@endphp
@if (config('ambition.logo_url'))
    <img src="{{ config('ambition.logo_url') }}" alt="{{ $name }}" {{ $attributes->class('h-8 w-auto max-w-[11rem] object-contain') }}>
@else
    <span {{ $attributes->class('flex items-center gap-2.5') }}>
        <svg width="30" height="30" viewBox="0 0 32 32" aria-hidden="true">
            <rect width="32" height="32" rx="8" fill="#2563eb"/>
            <path d="M8 23 16 8l8 15" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
            <circle cx="16" cy="19" r="2.6" fill="#10b981"/>
        </svg>
        <span class="whitespace-nowrap font-display text-lg font-bold tracking-tight text-ink sm:text-xl">{{ $parts[0] }}@if ($parts[1] !== '')<span class="text-cobalt">{{ $parts[1] }}</span>@endif</span>
    </span>
@endif
