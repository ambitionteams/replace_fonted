{{--
    Contact hero aside: the real ways to reach the team as a floating stack of link cards (support WhatsApp,
    sales WhatsApp, 24/7 ticket, email) around a pulsing headset. Real links, so not aria-hidden.
--}}
@php
    $Phone = \App\Support\Phone::class;
    $c = config('ambition.contact');
    $channels = array_values(array_filter([
        $c['whatsapp'] ? ['message-circle', 'var(--color-emerald-strong)', 'WhatsApp support', $Phone::display($c['whatsapp']), $Phone::whatsapp($c['whatsapp'], 'Hello Support Team,'), true] : null,
        $c['sales_whatsapp'] ? ['messages-square', 'var(--color-rose)', 'WhatsApp sales', $Phone::display($c['sales_whatsapp']), $Phone::whatsapp($c['sales_whatsapp'], 'Hello Sales Team,'), true] : null,
        ['ticket', 'var(--color-cobalt)', 'Support ticket, 24/7', auth()->check() ? 'Open a new ticket' : 'Sign in, then open a ticket', route('dashboard.tickets.create'), false],
        ['mail', 'var(--color-violet)', 'Email support', $c['support_email'], 'mailto:'.$c['support_email'], false],
    ]));
@endphp
<div class="relative mx-auto w-full max-w-md py-4">
    <div aria-hidden="true" class="pointer-events-none absolute left-1/2 top-1/2 -z-0 size-72 -translate-x-1/2 -translate-y-1/2">
        <svg viewBox="0 0 200 200" class="size-full" fill="none">
            <circle cx="100" cy="100" r="40" fill="#2563EB" fill-opacity=".14" class="art-pulse" />
            <circle cx="100" cy="100" r="40" fill="#7C3AED" fill-opacity=".1" class="art-pulse" style="animation-delay: -1.5s" />
            <circle cx="100" cy="100" r="92" stroke="#BFDBFE" stroke-width="1.5" stroke-dasharray="3 7" class="orbit-spin" />
        </svg>
    </div>
    <ul class="relative grid gap-3" aria-label="Ways to reach us">
        @foreach ($channels as $i => [$icon, $tone, $title, $text, $url, $external])
            <li @class(['float-y', 'float-y-slow' => $i % 3 === 1, 'float-y-late' => $i % 3 === 2, 'sm:ml-10' => $i % 2 === 1, 'sm:mr-10' => $i % 2 === 0]) style="--tile: {{ $tone }}">
                <a href="{{ $url }}" @if ($external) target="_blank" rel="noopener" @endif class="tile group flex items-center gap-3 rounded-xl px-4 py-3.5">
                    <span class="tile-chip" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-ink group-hover:text-cobalt">{{ $title }}</span>
                        <span class="block text-sm [overflow-wrap:anywhere]">{{ $text }}</span>
                    </span>
                    <x-lucide name="arrow-up-right" class="size-4 text-ink-soft transition-transform group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-cobalt" />
                </a>
            </li>
        @endforeach
    </ul>
</div>
