{{-- Layered infrastructure stack, top (what visitors touch) to bottom (hardware). Dark band. --}}
@props(['layers', 'title' => "What's under every plan", 'intro' => null])
@php $n = count($layers); @endphp
<section {{ $attributes->class('on-dark bg-midnight py-24') }}>
    <div class="mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1fr_1.5fr] lg:items-center">
        <div>
            <h2 class="text-4xl font-bold">{{ $title }}</h2>
            @if ($intro)<p class="mt-4 max-w-md text-lg">{{ $intro }}</p>@endif
        </div>
        <ol class="space-y-2" aria-label="Infrastructure stack, from top layer to hardware">
            @foreach ($layers as $i => [$layer, $detail])
                <li class="rounded-xl border border-line-dark bg-navy px-5 py-4"
                    style="margin-inline: {{ max(0, ($n - 1 - $i)) * 1.25 }}rem 0">
                    <p class="font-display font-semibold text-paper">{{ $layer }}</p>
                    <p class="mt-1 text-sm">{{ $detail }}</p>
                </li>
            @endforeach
        </ol>
    </div>
</section>
