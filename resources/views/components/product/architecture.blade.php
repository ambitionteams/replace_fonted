{{-- Layered infrastructure stack, top (what visitors touch) to bottom (hardware), with the server rack illustration. Sky-tinted band.
     layers: [[name, detail, lucide icon?], ...] --}}
@props(['layers', 'title' => "What's under every plan", 'intro' => null, 'rack' => true])
@php $n = count($layers); @endphp
@php $archId = 'stack-'.substr(md5($title), 0, 6); @endphp
<section {{ $attributes->class('relative overflow-hidden border-y border-line-sky bg-cloud py-20 md:py-24') }} aria-labelledby="{{ $archId }}">
    <div aria-hidden="true" class="pointer-events-none absolute -left-40 top-1/3 size-[30rem] rounded-full bg-indigo/10 blur-[120px]"></div>
    <div class="relative mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1fr_1.5fr] lg:items-center">
        <div>
            <x-section-heading :id="$archId" :title="$title" :intro="$intro" />
            @if ($rack)
                <x-art.server-rack class="mt-10 hidden w-56 lg:block" />
            @endif
        </div>
        <ol class="space-y-2.5" aria-label="Infrastructure stack, from top layer to hardware">
            @foreach ($layers as $i => $row)
                @php [$layer, $detail] = $row; $icon = $row[2] ?? 'layers'; @endphp
                <li class="flex gap-4 rounded-xl border border-line-sky bg-paper px-5 py-4 shadow-[var(--shadow-card)] max-sm:!ml-0"
                    style="margin-inline: {{ max(0, ($n - 1 - $i)) * 1.25 }}rem 0">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt ring-1 ring-inset ring-cobalt/10" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                    <span>
                        <span class="block font-display font-semibold text-ink">{{ $layer }}</span>
                        <span class="mt-1 block text-sm text-ink-soft">{{ $detail }}</span>
                    </span>
                </li>
            @endforeach
        </ol>
    </div>
</section>
