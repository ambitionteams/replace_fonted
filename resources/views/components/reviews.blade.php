{{-- Customer reviews: real, permissioned reviews only (config('ambition.reviews.items')). Hidden when empty. --}}
@props(['title' => 'What our customers say'])
@php $items = config('ambition.reviews.items', []); @endphp
@if ($items)
<section {{ $attributes->class("bg-paper py-20 md:py-24") }}>
    <div class="mx-auto max-w-7xl px-4">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <x-section-heading :title="$title" />
            <x-rating-badge />
        </div>
        <div class="mt-12 grid gap-6 md:grid-cols-3">
            @foreach ($items as $t)
                <figure class="flex flex-col rounded-xl border border-line-sky bg-paper p-7 shadow-[var(--shadow-card)]">
                    <x-lucide name="quote" class="size-8 text-cobalt" />
                    <blockquote class="mt-5 flex-1 text-lg leading-relaxed text-ink">{{ $t['quote'] }}</blockquote>
                    <figcaption class="mt-6 border-t border-line pt-5">
                        <span class="block font-semibold text-ink">{{ $t['name'] }}</span>
                        <span class="block text-sm text-ink-soft">{{ $t['role'] }}@if (! empty($t['source'])) · via {{ $t['source'] }}@endif</span>
                    </figcaption>
                </figure>
            @endforeach
        </div>
    </div>
</section>
@endif
