{{-- Layered infrastructure stack, top (what visitors touch) to bottom (hardware), with the server rack illustration. Dark band.
     layers: [[name, detail, lucide icon?], ...] --}}
@props(['layers', 'title' => "What's under every plan", 'intro' => null, 'rack' => true])
@php $n = count($layers); @endphp
<section {{ $attributes->class('on-dark relative overflow-hidden bg-midnight py-24') }}>
    <div aria-hidden="true" class="pointer-events-none absolute -left-40 top-1/3 size-[30rem] rounded-full bg-cobalt/15 blur-[120px]"></div>
    <div class="relative mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1fr_1.5fr] lg:items-center">
        <div>
            <h2 class="text-4xl font-bold">{{ $title }}</h2>
            @if ($intro)<p class="mt-4 max-w-md text-lg">{{ $intro }}</p>@endif
            @if ($rack)
                <x-art.server-rack class="mt-10 hidden w-56 lg:block" />
            @endif
        </div>
        <ol class="space-y-2.5" aria-label="Infrastructure stack, from top layer to hardware">
            @foreach ($layers as $i => $row)
                @php [$layer, $detail] = $row; $icon = $row[2] ?? 'layers'; @endphp
                <li class="flex gap-4 rounded-xl border border-line-dark bg-navy px-5 py-4 transition-colors hover:border-cobalt-bright/40 max-sm:!ml-0"
                    style="margin-inline: {{ max(0, ($n - 1 - $i)) * 1.25 }}rem 0">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt/15 text-cobalt-bright"><x-lucide :name="$icon" /></span>
                    <span>
                        <span class="block font-display font-semibold text-paper">{{ $layer }}</span>
                        <span class="mt-1 block text-sm">{{ $detail }}</span>
                    </span>
                </li>
            @endforeach
        </ol>
    </div>
</section>
