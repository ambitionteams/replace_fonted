{{-- FAQ accordion (shadcn accordion look on native <details>: works without JS and with the keyboard).
     items: [[question, answer], ...] from config/ambition.php. --}}
@props(['items'])
<div {{ $attributes->class('divide-y divide-line-sky overflow-hidden rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-card)]') }}>
    @foreach ($items as [$q, $a])
        <details class="group/faq" @if ($loop->first) open @endif>
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-4 text-left font-display text-[1.0625rem] font-semibold text-ink transition-colors hover:bg-cloud hover:text-cobalt sm:px-6 sm:py-5 [&::-webkit-details-marker]:hidden">
                {{ $q }}
                <span class="grid size-7 shrink-0 place-items-center rounded-full border border-line-sky bg-paper text-cobalt transition-transform duration-200 group-open/faq:rotate-180 group-open/faq:border-cobalt/40 group-open/faq:bg-cobalt-tint" aria-hidden="true"><x-lucide name="chevron-down" class="size-4" /></span>
            </summary>
            <p class="max-w-[68ch] px-5 pb-5 leading-relaxed text-ink-soft sm:px-6">{{ $a }}</p>
        </details>
    @endforeach
</div>
