@props(['items'])
<div {{ $attributes->class('divide-y divide-line border-y border-line') }}>
    @foreach ($items as [$q, $a])
        <details class="group py-5">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-display text-lg font-semibold text-ink">
                {{ $q }}
                <span class="grid size-7 shrink-0 place-items-center rounded-full border border-line text-cobalt transition-transform group-open:rotate-45" aria-hidden="true">+</span>
            </summary>
            <p class="mt-3 max-w-[68ch] text-ink-soft">{{ $a }}</p>
        </details>
    @endforeach
</div>
