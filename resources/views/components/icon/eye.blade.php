{{-- Show / hide password eye (owner 2026-12-25): an arc over a ring; `off` adds the line through it. --}}
@props(['off' => false])
<svg {{ $attributes->merge(['class' => 'size-5']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true">
    <path d="M3 13a9.2 9.2 0 0 1 18 0" /><circle cx="12" cy="14" r="3.4" />
    @if ($off)<path d="M4.5 20.5 19.5 4.5" />@endif
</svg>
