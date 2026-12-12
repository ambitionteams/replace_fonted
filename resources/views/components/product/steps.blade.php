{{-- A real sequence (migration, staging, transfer), so numbered markers are meaningful here.
     steps: [[title, detail, lucide icon?], ...]. surface: bg-paper | bg-cloud. --}}
@props(['steps', 'title', 'intro' => null, 'surface' => 'bg-paper'])
@php $stepsId = 'steps-'.substr(md5($title), 0, 6); $n = count($steps); @endphp
<section {{ $attributes->class(['py-16 md:py-20', $surface, 'border-y border-line-sky' => $surface === 'bg-cloud']) }} aria-labelledby="{{ $stepsId }}">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading :id="$stepsId" :title="$title" :intro="$intro" />
        <ol @class(['relative mt-12 grid gap-5', 'md:grid-cols-3' => $n === 3, 'md:grid-cols-2' => $n === 2 || $n === 4, 'lg:grid-cols-4' => $n === 4, 'md:grid-cols-2 lg:grid-cols-5' => $n >= 5])>
            @foreach ($steps as $i => $row)
                @php [$step, $detail] = $row; $icon = $row[2] ?? null; @endphp
                <li class="feature-tile tile tile-wash flex flex-col p-5">
                    <div class="flex items-center justify-between gap-3">
                        @if ($icon)<span class="tile-chip" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>@endif
                        <x-ui.badge variant="outline">Step {{ $i + 1 }}</x-ui.badge>
                    </div>
                    <h3 class="mt-4 font-display text-[1.0625rem] font-semibold leading-snug text-ink">{{ $step }}</h3>
                    <p class="mt-1.5 text-[0.9375rem] leading-relaxed">{{ $detail }}</p>
                </li>
            @endforeach
        </ol>
    </div>
</section>
