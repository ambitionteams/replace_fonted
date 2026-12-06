{{--
    Interactive LiteSpeed Cache plugin preview (light). Each optimisation is a real checkbox feeding the
    same speed model as the hero (resources/js/ui.js). Illustrative figures, labelled on the card.
--}}
@php
    $baseline = 720;
    $options = [
        ['Page cache', 'Serve stored HTML instead of running PHP', 'layers', 430],
        ['Object cache (Redis)', 'Keep database query results in memory', 'database-zap', 90],
        ['Image optimisation (WebP)', 'Smaller images, same quality', 'image', 40],
        ['CSS & JS minify + combine', 'Fewer, smaller files to download', 'file-code', 35],
        ['QUIC.cloud CDN', 'Static files served from the nearest edge', 'globe', 45],
    ];
    $ms = max(60, $baseline - array_sum(array_column($options, 3)));
@endphp
<figure {{ $attributes->class('relative') }} data-speed-model data-baseline="{{ $baseline }}" data-floor="60" aria-labelledby="lscache-title">
    <div class="pointer-events-none absolute -inset-5 max-sm:inset-0 rounded-[2rem] bg-cobalt/10 blur-2xl"></div>
    <div class="relative overflow-hidden rounded-[calc(var(--radius-panel)+4px)] border border-line-sky bg-paper shadow-[var(--shadow-mock)]">
        <div class="flex items-center justify-between gap-3 border-b border-line-sky bg-cloud px-5 py-3.5">
            <p id="lscache-title" class="flex items-center gap-2 font-semibold text-ink"><span class="grid size-7 place-items-center rounded-md bg-cobalt text-paper"><x-lucide name="zap" class="size-4" /></span>LiteSpeed Cache</p>
            <span class="text-xs text-ink-soft">WordPress › Settings · example site</span>
        </div>
        <div class="grid gap-5 p-5 sm:grid-cols-[1fr_11rem]">
            <ul class="divide-y divide-line-sky rounded-lg border border-line-sky">
                @foreach ($options as [$label, $hint, $icon, $saves])
                    <li>
                        <label class="flex cursor-pointer items-center gap-3 px-3.5 py-3 hover:bg-cloud">
                            <x-lucide :name="$icon" class="size-[18px] text-cobalt" />
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold text-ink">{{ $label }}</span>
                                <span class="block text-xs text-ink-soft">{{ $hint }}</span>
                            </span>
                            <input type="checkbox" class="sr-only" data-saves="{{ $saves }}" checked>
                            <span class="switch switch-light" aria-hidden="true"></span>
                        </label>
                    </li>
                @endforeach
            </ul>
            <div class="flex flex-col gap-3">
                <div class="rounded-lg border border-line-sky p-4 text-center">
                    <p class="text-xs text-ink-soft">Time to first byte</p>
                    <p class="price mt-1 font-display text-3xl font-bold text-ink" data-speed-ms aria-live="polite">{{ $ms }} ms</p>
                    <div class="mt-3 h-1.5 rounded-full bg-cobalt-tint"><div class="bar-fill h-1.5 rounded-full bg-linear-to-r from-cobalt to-indigo" data-speed-bar style="--w: {{ $ms / $baseline * 100 }}%"></div></div>
                    <p class="mt-2 text-xs text-ink-soft"><span class="font-bold text-emerald-strong" data-speed-x>{{ number_format($baseline / $ms, 1) }}x</span> faster than uncached</p>
                </div>
                <div class="rounded-lg border border-line-sky p-4 text-center">
                    <p class="text-xs text-ink-soft">Cache hit rate</p>
                    <p class="mt-1 font-display text-2xl font-bold text-ink">94%</p>
                </div>
                <div class="relative">
                    <button type="button" class="btn-outline w-full px-3 py-2 text-sm" data-purge><x-lucide name="refresh-cw" class="size-4" />Purge all</button>
                    <p class="absolute inset-x-0 top-full mt-1.5 text-center text-xs font-semibold text-emerald-strong" data-purge-done hidden role="status">Cache purged. Rebuilding…</p>
                </div>
            </div>
        </div>
        <p class="border-t border-line-sky px-5 py-3 text-xs text-ink-soft">Illustrative figures for a typical WordPress page. Switch options off to compare.</p>
    </div>
</figure>
