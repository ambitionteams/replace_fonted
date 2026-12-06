{{--
    Interactive "server stack & speed" card (dark). Each layer is a real checkbox; switching it off adds back the
    time it saves. Figures are an ILLUSTRATIVE model from config('ambition.home.speed'), and the card says so.
    Without JS: shows the all-layers-on result.
--}}
@php
    $speed = config('ambition.home.speed');
    $total = $speed['baseline'] - array_sum(array_column($speed['layers'], 2));
    $ms = max($speed['floor'], $total);
@endphp
<figure {{ $attributes->class('relative') }} data-speed-model data-baseline="{{ $speed['baseline'] }}" data-floor="{{ $speed['floor'] }}" aria-labelledby="speed-title">
    <div class="rounded-[calc(var(--radius-panel)+6px)] border border-line-dark bg-navy/80 p-2 shadow-2xl shadow-black/50 backdrop-blur">
        <div class="rounded-[var(--radius-panel)] border border-line-dark bg-midnight p-5 sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p id="speed-title" class="font-display text-lg font-semibold text-paper">Server stack & speed</p>
                    <p class="text-sm">Switch layers off to see what each one is worth.</p>
                </div>
                <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold" data-speed-grade data-grade="good">Fast</span>
            </div>

            <div class="mt-5 grid grid-cols-2 gap-3">
                <div class="rounded-lg border border-line-dark bg-navy p-3.5">
                    <p class="flex items-center gap-1.5 text-xs"><x-lucide name="timer" class="size-3.5 text-cobalt-bright" />Time to first byte</p>
                    <p class="price mt-1 font-display text-3xl font-bold text-paper" data-speed-ms aria-live="polite">{{ number_format($ms) }} ms</p>
                </div>
                <div class="rounded-lg border border-line-dark bg-navy p-3.5">
                    <p class="flex items-center gap-1.5 text-xs"><x-lucide name="rocket" class="size-3.5 text-emerald-bright" />Faster than a budget host</p>
                    <p class="price mt-1 font-display text-3xl font-bold text-emerald-bright" data-speed-x>{{ number_format($speed['baseline'] / $ms, 1) }}x</p>
                </div>
            </div>

            <div class="mt-4 space-y-2 text-xs" aria-hidden="true">
                <div>
                    <div class="flex justify-between"><span class="font-semibold text-paper">AmbitionHost</span></div>
                    <div class="mt-1 h-2 rounded-full bg-paper/5"><div class="bar-fill h-2 rounded-full bg-cobalt" data-speed-bar style="--w: {{ max(3, $ms / $speed['baseline'] * 100) }}%"></div></div>
                </div>
                <div>
                    <div class="flex justify-between"><span>Budget host: US server, Apache, SATA, no cache</span><span class="price">{{ number_format($speed['baseline']) }} ms</span></div>
                    <div class="mt-1 h-2 rounded-full bg-paper/5"><div class="h-2 w-full rounded-full bg-line-dark"></div></div>
                </div>
            </div>

            <fieldset class="mt-5">
                <legend class="sr-only">Stack layers</legend>
                <ul class="divide-y divide-line-dark rounded-lg border border-line-dark">
                    @foreach ($speed['layers'] as $i => [$label, $icon, $saves, $hint])
                        <li>
                            <label class="flex cursor-pointer items-center gap-3 px-3.5 py-2.5 hover:bg-paper/[.03]">
                                <span class="grid size-8 shrink-0 place-items-center rounded-md bg-cobalt/15 text-cobalt-bright"><x-lucide :name="$icon" class="size-4" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-semibold text-paper">{{ $label }}</span>
                                    <span class="block text-xs sm:truncate">{{ $hint }}</span>
                                </span>
                                <span class="price hidden text-xs font-semibold text-emerald-bright sm:inline">&minus;{{ $saves }} ms</span>
                                <input type="checkbox" class="peer sr-only" data-saves="{{ $saves }}" checked>
                                <span class="switch" aria-hidden="true"></span>
                            </label>
                        </li>
                    @endforeach
                </ul>
            </fieldset>
            <p class="mt-3 flex items-start gap-1.5 text-[11px] leading-snug"><x-lucide name="info" class="mt-px size-3.5" />Illustrative model of a typical WordPress page for visitors in India. Real results depend on your site, theme and plugins.</p>
        </div>
    </div>
</figure>
