{{--
    Status hero: radar pulse around a status mark, the 30-day uptime figure and the services from ambition.status.
    Real data only (config), decorative copy of the list below (aria-hidden).
--}}
@props(['allUp' => true])
@php $status = config('ambition.status'); @endphp
<div class="relative mx-auto w-full max-w-md py-4" aria-hidden="true">
    <div class="tile float-y relative rounded-2xl p-6" style="--tile: {{ $allUp ? 'var(--color-emerald-strong)' : 'var(--color-amber-strong)' }}">
        <span class="absolute inset-x-0 top-0 h-1 bg-(--tile)"></span>
        <div class="flex items-center gap-5">
            <div class="relative grid size-24 shrink-0 place-items-center">
                <svg viewBox="0 0 100 100" class="absolute inset-0 size-full" fill="none">
                    <circle cx="50" cy="50" r="20" fill="{{ $allUp ? '#10B981' : '#F59E0B' }}" fill-opacity=".25" class="art-pulse" />
                    <circle cx="50" cy="50" r="20" fill="{{ $allUp ? '#10B981' : '#F59E0B' }}" fill-opacity=".2" class="art-pulse" style="animation-delay: -1.5s" />
                    <circle cx="50" cy="50" r="46" stroke="#DBEAFE" stroke-width="2" stroke-dasharray="3 6" class="orbit-spin" />
                </svg>
                <span class="tile-chip relative size-14 rounded-full"><x-lucide :name="$allUp ? 'circle-check' : 'triangle-alert'" class="size-7" /></span>
            </div>
            <div>
                <p class="font-display text-4xl font-bold tracking-tight text-ink">{{ $status['uptime_30d'] }}</p>
                <p class="text-sm text-ink-soft">uptime, last 30 days</p>
            </div>
        </div>
        <ul class="mt-6 grid gap-2 sm:grid-cols-2">
            @foreach (array_slice($status['services'], 0, 6, true) as $service => $state)
                <li class="flex items-center gap-2 rounded-lg border border-line-sky bg-paper px-3 py-2 text-sm font-medium text-ink-strong">
                    @if ($state === 'operational')<span class="status-dot shrink-0"></span>@else<span class="size-2.5 shrink-0 rounded-full bg-amber"></span>@endif
                    <span class="truncate">{{ $service }}</span>
                </li>
            @endforeach
        </ul>
    </div>
    <div class="float-y float-y-slow absolute -right-1 -top-2 sm:-right-4">
        <span class="flex items-center gap-2 rounded-full border border-line-sky bg-paper px-3 py-1.5 text-xs font-semibold text-ink shadow-[var(--shadow-card)]"><x-lucide name="activity" class="size-4 text-cobalt" />Service status</span>
    </div>
</div>
