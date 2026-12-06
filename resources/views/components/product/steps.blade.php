{{-- A real sequence (migration, staging, transfer), so numbered markers are meaningful here.
     steps: [[title, detail, lucide icon?], ...] --}}
@props(['steps', 'title', 'intro' => null])
<section {{ $attributes->class('mx-auto max-w-7xl px-4 py-20') }}>
    <h2 class="text-3xl font-bold md:text-4xl">{{ $title }}</h2>
    @if ($intro)<p class="mt-3 max-w-2xl text-lg">{{ $intro }}</p>@endif
    <ol @class(['mt-10 grid gap-8', 'md:grid-cols-3' => count($steps) === 3, 'md:grid-cols-2 lg:grid-cols-5' => count($steps) >= 4])>
        @foreach ($steps as $i => $row)
            @php [$step, $detail] = $row; $icon = $row[2] ?? null; @endphp
            <li class="relative border-t-2 border-cobalt pt-5">
                <div class="flex items-center gap-3">
                    @if ($icon)<span class="grid size-10 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>@endif
                    <span class="font-display text-sm font-bold text-cobalt">Step {{ $i + 1 }}</span>
                </div>
                <h3 class="mt-3 text-xl font-bold">{{ $step }}</h3>
                <p class="mt-2">{{ $detail }}</p>
            </li>
        @endforeach
    </ol>
</section>
