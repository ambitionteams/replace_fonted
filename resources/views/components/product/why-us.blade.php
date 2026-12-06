{{-- "Why choose {brand}" cards. set = a key of config('ambition.why_us') (hosting, domains, vps, managed, email).
     stats: show the trust strip (uptime, support, data center) from config('ambition.trust'). --}}
@props(['set' => 'hosting', 'stats' => false])
@php
    $why = config("ambition.why_us.$set");
    $trust = config('ambition.trust');
@endphp
@if ($why)
<section {{ $attributes->class('bg-paper py-20') }} aria-labelledby="why-{{ $set }}-title">
    <div class="mx-auto max-w-7xl px-4">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <div class="max-w-2xl">
                <h2 id="why-{{ $set }}-title" class="text-3xl font-bold md:text-4xl">Why choose {{ config('ambition.brand') }}{{ $why['suffix'] ?? '' }}</h2>
                <p class="mt-3 text-lg">{{ $why['intro'] }}</p>
            </div>
            @if ($stats)
                <ul class="flex flex-wrap gap-2 text-sm font-semibold text-ink-strong">
                    @foreach (array_filter([[$trust['uptime'] ?? null, 'activity'], ['24/7 support', 'headset'], [$trust['datacenter'] ?? null, 'building-2']], fn ($s) => $s[0]) as [$label, $icon])
                        <li class="inline-flex items-center gap-2 rounded-full border border-line-sky bg-cloud px-3.5 py-1.5"><x-lucide :name="$icon" class="size-4 text-cobalt" />{{ $label }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
        <ul class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($why['items'] as [$icon, $title, $text])
                <li class="card p-6">
                    <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt" aria-hidden="true"><x-lucide :name="$icon" /></span>
                    <h3 class="mt-4 text-lg font-bold">{{ $title }}</h3>
                    <p class="mt-1.5">{{ $text }}</p>
                </li>
            @endforeach
        </ul>
    </div>
</section>
@endif
