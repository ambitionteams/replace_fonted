{{-- A real sequence (migration, staging, transfer), so numbered markers are meaningful here. --}}
@props(['steps', 'title'])
<section {{ $attributes->class('mx-auto max-w-7xl px-4 py-20') }}>
    <h2 class="text-3xl font-bold md:text-4xl">{{ $title }}</h2>
    <ol @class(['mt-10 grid gap-8', 'md:grid-cols-3' => count($steps) === 3, 'md:grid-cols-2 lg:grid-cols-5' => count($steps) >= 4])>
        @foreach ($steps as $i => [$step, $detail])
            <li class="relative border-t-2 border-cobalt pt-5">
                <span class="font-display text-sm font-bold text-cobalt">Step {{ $i + 1 }}</span>
                <h3 class="mt-1 text-xl font-bold">{{ $step }}</h3>
                <p class="mt-2">{{ $detail }}</p>
            </li>
        @endforeach
    </ol>
</section>
