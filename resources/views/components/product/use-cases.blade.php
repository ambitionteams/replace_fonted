{{-- "Made for what you're building": items [[icon, title, text], ...] from config('ambition.products.{key}.use_cases'). --}}
@props(['items' => [], 'title' => 'Made for what you are building', 'intro' => null, 'surface' => 'bg-cloud'])
@if ($items)
@php $ucId = 'uses-'.substr(md5($title), 0, 6); @endphp
<section {{ $attributes->class(['py-20 md:py-24', $surface, 'border-y border-line-sky' => $surface === 'bg-cloud']) }} aria-labelledby="{{ $ucId }}">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading :id="$ucId" :title="$title" :intro="$intro" />
        <ul class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($items as [$icon, $name, $text])
                <x-feature-card :icon="$icon" :title="$name" tone="indigo">{{ $text }}</x-feature-card>
            @endforeach
        </ul>
    </div>
</section>
@endif
