{{--
    Interactive "server stack & speed" card (light glass). Each layer is a real checkbox; switching it off adds back the
    time it saves. Figures are an ILLUSTRATIVE model from config('ambition.home.speed'), and the card says so.
    Without JS: shows the all-layers-on result.
--}}
@php
    $speed = config('ambition.home.speed');
    $total = $speed['baseline'] - array_sum(array_column($speed['layers'], 2));
    $ms = max($speed['floor'], $total);
@endphp
<figure {{ $attributes->class('relative') }} data-speed-model data-baseline="{{ $speed['baseline'] }}" data-floor="{{ $speed['floor'] }}" aria-labelledby="speed-title">
    <div class="rounded-[calc(var(--radius-panel)+6px)] border border-line-sky bg-paper/60 p-2 shadow-[var(--shadow-mock)] backdrop-blur">
        <div class="rounded-[var(--radius-panel)] border border-line-sky bg-paper p-5 sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p id="speed-title" class="font-display text-lg font-semibold text-ink">Server stack & speed</p>
                    <p class="text-sm text-ink-soft">Switch layers off to see what each one is worth.</p>
                </div>
                <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold" data-speed-grade data-grade="good">Fast</span>
            </div>

            <div class="mt-5 grid grid-cols-2 gap-3">
                <div class="mock-tile p-3.5">
                    <p class="flex items-center gap-1.5 text-xs text-ink-soft"><x-lucide name="timer" class="size-3.5 text-cobalt" />Time to first byte</p>
                    <p class="price mt-1 font-display text-3xl font-bold text-ink" data-speed-ms aria-live="polite">{{ number_format($ms) }} ms</p>
                </div>
                <div class="rounded-lg border border-emerald/20 bg-emerald-tint p-3.5">
                    <p class="flex items-center gap-1.5 text-xs text-ink-soft"><x-lucide name="rocket" class="size-3.5 text-emerald" />Faster than a budget host</p>
                    <p class="price mt-1 font-display text-3xl font-bold text-emerald-strong" data-speed-x>{{ number_format($speed['baseline'] / $ms, 1) }}x</p>
                </div>
            </div>

            <div class="mt-4 space-y-2 text-xs text-ink-soft" aria-hidden="true">
                <div>
                    <div class="flex justify-between"><span class="font-semibold text-ink">{{ config('ambition.brand') }}</span></div>
                    <div class="mt-1 h-2 rounded-full bg-cobalt-tint"><div class="bar-fill h-2 rounded-full bg-linear-to-r from-cobalt to-indigo" data-speed-bar style="--w: {{ max(3, $ms / $speed['baseline'] * 100) }}%"></div></div>
                </div>
                <div>
                    <div class="flex justify-between"><span>Budget host: US server, Apache, SATA, no cache</span><span class="price">{{ number_format($speed['baseline']) }} ms</span></div>
                    <div class="mt-1 h-2 rounded-full bg-ice"><div class="h-2 w-full rounded-full bg-line-strong"></div></div>
                </div>
            </div>

            <fieldset class="mt-5">
                <legend class="sr-only">Stack layers</legend>
                <ul class="divide-y divide-line-sky rounded-lg border border-line-sky">
                    @foreach ($speed['layers'] as $i => [$label, $icon, $saves, $hint])
                        <li>
                            <label class="flex cursor-pointer items-center gap-3 px-3.5 py-2.5 hover:bg-cloud">
                                <span class="grid size-8 shrink-0 place-items-center rounded-md bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-4" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-semibold text-ink">{{ $label }}</span>
                                    <span class="block text-xs text-ink-soft sm:truncate">{{ $hint }}</span>
                                </span>
                                <span class="price hidden text-xs font-semibold text-emerald-strong sm:inline">&minus;{{ $saves }} ms</span>
                                <input type="checkbox" class="peer sr-only" data-saves="{{ $saves }}" checked>
                                <span class="switch" aria-hidden="true"></span>
                            </label>
                        </li>
                    @endforeach
                </ul>
            </fieldset>
            <p class="mt-3 flex items-start gap-1.5 text-[0.75rem] leading-snug text-ink-soft"><x-lucide name="info" class="mt-px size-3.5" />Illustrative model of a typical WordPress page for visitors in India. Real results depend on your site, theme and plugins.</p>
        </div>
    </div>
</figure>
