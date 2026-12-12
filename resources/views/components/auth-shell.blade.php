{{--
    Auth / standalone screen shell (login, register, password reset, email code, 2FA, gateway pages):
    light hero canvas, one kit card with an icon chip, title and description, and (aside=true) a brand panel beside it
    with the trust points from config('ambition.cart_trust'). size: sm (max-w-md) | lg (max-w-xl).
    <x-auth-shell title="Log in" description="…" icon="log-in">…form…<x-slot:footer>…</x-slot:footer></x-auth-shell>
--}}
@props(['title', 'description' => null, 'icon' => null, 'iconTone' => 'cobalt', 'size' => 'sm', 'aside' => true, 'center' => false])
@php
    $chip = ['cobalt' => 'var(--color-cobalt)', 'amber' => 'var(--color-amber-strong)', 'emerald' => 'var(--color-emerald-strong)'][$iconTone] ?? 'var(--color-cobalt)';
@endphp
<section class="hero-light relative overflow-hidden px-4 py-12 sm:py-20">
    <div aria-hidden="true" class="aurora"><span></span><span></span><span></span><span></span></div>
    <div class="hero-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>
    <div @class([
        'relative mx-auto grid items-start gap-8',
        'max-w-5xl lg:grid-cols-[minmax(0,24rem)_minmax(0,1fr)] lg:items-center' => $aside, // brand panel left, form right
        'max-w-md' => ! $aside && $size === 'sm',
        'max-w-xl' => ! $aside && $size === 'lg',
    ])>
        <div @class(['relative w-full rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-lift)]', 'mx-auto max-w-md' => $aside && $size === 'sm', 'mx-auto max-w-xl' => $aside && $size === 'lg', 'text-center' => $center])>
            <span aria-hidden="true" class="absolute inset-x-0 top-0 h-1.5 rounded-t-xl bg-linear-to-r from-cobalt via-violet to-rose"></span>
            <div class="p-6 sm:p-8">
                @if ($icon)
                    <span @class(['tile-chip size-11 rounded-xl', 'mx-auto' => $center]) style="--tile: {{ $chip }}" aria-hidden="true"><x-lucide :name="$icon" class="size-5.5" /></span>
                @endif
                <h1 @class(['text-balance text-[1.75rem] font-bold leading-tight tracking-tight sm:text-3xl', 'mt-5' => $icon])>{{ $title }}</h1>
                @if ($description)<p class="mt-2 text-pretty text-ink-soft">{{ $description }}</p>@endif
                {{ $slot }}
            </div>
            @isset($footer)
                <div class="rounded-b-xl border-t border-line-sky bg-ice/60 px-6 py-4 text-sm sm:px-8">{{ $footer }}</div>
            @endisset
        </div>

        @if ($aside)
            <aside class="tile tile-wash hidden p-7 backdrop-blur lg:order-first lg:block" style="--tile: var(--color-indigo)" aria-label="Why {{ config('ambition.brand') }}">
                <x-logo />
                <p class="mt-4 text-[0.9375rem]">{{ config('ambition.tagline') }}</p>
                <ul class="mt-6 space-y-4">
                    @foreach (config('ambition.cart_trust', []) as [$tIcon, $tTitle, $tNote])
                        <li class="feature-tile flex gap-3">
                            <span class="tile-chip size-9" aria-hidden="true"><x-lucide :name="$tIcon" class="size-4.5" /></span>
                            <span class="min-w-0 text-sm"><span class="block font-semibold text-ink">{{ $tTitle }}</span>{{ $tNote }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-6 border-t border-line-sky pt-5">
                    <x-payment-badges />
                </div>
                <a href="{{ route('status') }}" class="mt-5 inline-flex items-center gap-2 text-sm font-semibold text-ink-strong hover:text-cobalt"><span class="status-dot" aria-hidden="true"></span>{{ config('ambition.status.uptime_30d') }} uptime, last 30 days</a>
            </aside>
        @endif
    </div>
</section>
