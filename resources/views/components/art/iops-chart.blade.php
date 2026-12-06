{{--
    4K random-read IOPS by storage type: one series, three bars, NVMe highlighted in cobalt, others neutral.
    Typical single-drive figures from enterprise drive spec sheets; it is NOT a plan limit (plan IOPS limits are in
    the "See full server specs" drawer). Includes a data table for screen readers and per-bar hover tooltips.
--}}
@props(['onDark' => false])
@php
    $rows = [
        ['NVMe Gen4 SSD', 'Our servers', 1000000, true],
        ['SATA SSD', 'Typical budget host', 98000, false],
        ['7,200 rpm hard disk', 'Older or bulk storage', 150, false],
    ];
    $max = 1000000;
    $ticks = [0, 250000, 500000, 750000, 1000000];
    $fmt = fn (int $n) => $n >= 1000000 ? number_format($n / 1000000, 0).'M' : ($n >= 1000 ? number_format($n / 1000, 0).'k' : (string) $n);
@endphp
<figure {{ $attributes->class(['rounded-[var(--radius-panel)] border p-6 sm:p-7', 'border-line-dark bg-navy' => $onDark, 'border-line bg-paper shadow-[var(--shadow-card)]' => ! $onDark]) }}>
    <figcaption>
        <p @class(['font-display text-lg font-semibold', 'text-paper' => $onDark, 'text-ink' => ! $onDark])>Random reads per second (4K IOPS)</p>
        <p class="mt-1 text-sm">Higher is better: how many small database reads one drive can serve every second.</p>
    </figcaption>

    <div class="mt-6" aria-hidden="true">
        <div class="relative">
            {{-- recessive grid --}}
            <div class="pointer-events-none absolute inset-y-0 left-[38%] right-0 sm:left-[32%]">
                @foreach ($ticks as $t)
                    <span @class(['absolute inset-y-0 w-px', 'bg-line-dark' => $onDark, 'bg-line' => ! $onDark]) style="left: {{ $t / $max * 82 }}%"></span>
                @endforeach
            </div>
            <ul class="relative space-y-5">
                @foreach ($rows as [$label, $sub, $value, $ours])
                    <li class="group relative grid grid-cols-[38%_1fr] items-center sm:grid-cols-[32%_1fr]">
                        <span class="pr-4 text-sm leading-tight">
                            <span @class(['block font-semibold', 'text-paper' => $onDark, 'text-ink' => ! $onDark])>{{ $label }}</span>
                            <span class="block text-xs">{{ $sub }}</span>
                        </span>
                        <span class="relative flex h-9 items-center">
                            <span @class([
                                'bar-fill h-3.5 rounded-r-[4px]',
                                'bg-cobalt' => $ours,
                                'bg-mute/60' => ! $ours && $onDark,
                                'bg-ink-soft/35' => ! $ours && ! $onDark,
                            ]) style="--w: max(3px, {{ $value / $max * 82 }}%); min-width: 3px" data-iops-bar></span>
                            <span @class(['price ml-2.5 text-sm font-bold', 'text-paper' => $onDark, 'text-ink' => ! $onDark])>{{ number_format($value) }}</span>
                            <span role="tooltip" class="pointer-events-none absolute -top-9 left-0 z-10 hidden whitespace-nowrap rounded-md bg-ink px-2.5 py-1.5 text-xs font-medium text-paper shadow-lg group-hover:block">{{ $label }}: {{ number_format($value) }} IOPS</span>
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="mt-2 grid grid-cols-[38%_1fr] text-xs sm:grid-cols-[32%_1fr]">
            <span></span>
            <span class="relative h-4">
                @foreach ($ticks as $t)
                    <span class="price absolute -translate-x-1/2 first:translate-x-0" style="left: {{ $t / $max * 82 }}%">{{ $fmt($t) }}</span>
                @endforeach
            </span>
        </div>
    </div>

    <div class="sr-only">
        <table>
            <caption>4K random read IOPS by storage type</caption>
            <thead><tr><th scope="col">Storage</th><th scope="col">IOPS</th></tr></thead>
            <tbody>
                @foreach ($rows as [$label, $sub, $value])
                    <tr><th scope="row">{{ $label }} ({{ $sub }})</th><td>{{ number_format($value) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <p class="mt-5 text-xs leading-relaxed">Typical single-drive figures from enterprise drive spec sheets (4K random read, queue depth 32+). Your plan's own disk limits are listed under "See full server specs".</p>
</figure>
