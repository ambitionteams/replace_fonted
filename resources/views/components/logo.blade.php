@props(['onDark' => false])
<span {{ $attributes->class('flex items-center gap-2.5') }}>
    <svg width="30" height="30" viewBox="0 0 32 32" aria-hidden="true">
        <rect width="32" height="32" rx="8" fill="#2563eb"/>
        <path d="M8 23 16 8l8 15" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
        <circle cx="16" cy="19" r="2.6" fill="#10b981"/>
    </svg>
    <span @class(['font-display text-lg font-bold tracking-tight sm:text-xl', 'text-paper' => $onDark, 'text-ink' => ! $onDark])>Ambition<span @class(['text-cobalt-bright' => $onDark, 'text-cobalt' => ! $onDark])>Host</span></span>
</span>
