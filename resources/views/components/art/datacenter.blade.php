{{--
    Sky-tinted "Indian data center" band: server rack + network topology illustrations, facility facts
    (config('ambition.home.datacenter')) and the software stack as chips.
--}}
@props([
    'title' => 'Your site runs in India, on hardware we chose part by part',
    'intro' => 'One data center in India, multiple upstream networks, and a server stack built for PHP and WordPress. Visitors across the country get short round trips, and your data never leaves India.',
    'stack' => ['LiteSpeed Enterprise', 'LSCache', 'NVMe Gen4 RAID-10', 'DDR5 ECC memory', 'CloudLinux LVE', 'Imunify360', 'MariaDB + Redis', 'JetBackup'],
])
<section {{ $attributes->class('relative overflow-hidden border-y border-line-sky bg-cloud py-24') }}>
    <div aria-hidden="true" class="pointer-events-none absolute left-1/2 top-0 h-px w-[80%] -translate-x-1/2 bg-gradient-to-r from-transparent via-cobalt/40 to-transparent"></div>
    <div class="mx-auto max-w-7xl px-4">
        <div class="grid gap-12 lg:grid-cols-[1fr_1.1fr] lg:items-end">
            <div>
                <h2 class="text-4xl font-bold md:text-5xl">{{ $title }}</h2>
                <p class="mt-5 max-w-xl text-lg text-ink-soft">{{ $intro }}</p>
            </div>
            <ul class="grid gap-4 sm:grid-cols-2">
                @foreach (config('ambition.home.datacenter') as [$t, $icon, $d])
                    <li class="flex gap-3 rounded-[var(--radius-panel)] border border-line-sky bg-paper p-4 shadow-[var(--shadow-card)]">
                        <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>
                        <span><span class="block font-semibold text-ink">{{ $t }}</span><span class="block text-sm text-ink-soft">{{ $d }}</span></span>
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="mt-14 grid items-center gap-10 lg:grid-cols-[minmax(0,0.75fr)_minmax(0,1.25fr)]">
            <div class="mx-auto w-full max-w-[19rem]">
                <x-art.server-rack />
            </div>
            <div class="mock p-3 sm:p-5">
                <x-art.network-topology />
            </div>
        </div>

        <ul class="mt-12 flex flex-wrap justify-center gap-2.5" aria-label="Server stack">
            @foreach ($stack as $item)
                <li class="inline-flex items-center gap-2 rounded-full border border-line-sky bg-paper px-3.5 py-1.5 text-sm font-medium text-ink shadow-[var(--shadow-card)]"><x-lucide name="check" class="size-4 text-emerald" />{{ $item }}</li>
            @endforeach
        </ul>
    </div>
</section>
