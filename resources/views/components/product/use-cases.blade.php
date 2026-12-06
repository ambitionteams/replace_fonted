{{-- "Made for what you're building": items [[icon, title, text], ...] from config('ambition.products.{key}.use_cases'). --}}
@props(['items' => [], 'title' => 'Made for what you are building', 'intro' => null])
@if ($items)
<section {{ $attributes->class('border-y border-line-sky bg-cloud py-20') }}>
    <div class="mx-auto max-w-7xl px-4">
        <h2 class="text-3xl font-bold md:text-4xl">{{ $title }}</h2>
        @if ($intro)<p class="mt-3 max-w-2xl text-lg">{{ $intro }}</p>@endif
        <ul class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($items as [$icon, $name, $text])
                <li class="rounded-[var(--radius-panel)] border border-line-sky bg-paper p-6">
                    <span class="grid size-11 place-items-center rounded-xl bg-indigo-tint text-indigo" aria-hidden="true"><x-lucide :name="$icon" /></span>
                    <h3 class="mt-4 text-lg font-bold">{{ $name }}</h3>
                    <p class="mt-1.5">{{ $text }}</p>
                </li>
            @endforeach
        </ul>
    </div>
</section>
@endif
