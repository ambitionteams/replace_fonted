{{--
    Hero illustration for the legal pages: a policy sheet on a small stack, its key points ticking in one by one,
    a round stamp and a small note card floating beside it. Decorative (aria-hidden): the page text is the content.
    icon (Lucide), tone (CSS colour, e.g. var(--color-violet)), title, points (labels from the page), stamp, stampIcon, note, noteIcon.
--}}
@props(['icon' => 'file-text', 'tone' => 'var(--color-cobalt)', 'title' => '', 'points' => [], 'stamp' => null, 'stampIcon' => 'badge-check', 'note' => null, 'noteIcon' => 'languages'])

<div class="relative mx-auto w-full max-w-md px-4 pb-8 pt-6 sm:px-6" style="--tile: {{ $tone }}" aria-hidden="true">
    {{-- Paper stack behind the sheet --}}
    <div class="absolute inset-x-10 bottom-14 top-6 -rotate-6 rounded-2xl border border-line-sky bg-paper/70 shadow-sm"></div>
    <div class="absolute inset-x-7 bottom-12 top-7 rotate-3 rounded-2xl border border-line-sky tile-wash"></div>

    <div class="tile float-y relative rounded-2xl p-5 sm:p-6">
        <span class="absolute inset-x-0 top-0 h-1 bg-(--tile)"></span>
        <div class="flex items-center gap-3">
            <span class="tile-chip"><x-lucide :name="$icon" class="size-5" /></span>
            <div class="min-w-0">
                <p class="truncate font-display text-lg font-semibold text-ink">{{ $title }}</p>
                <p class="text-xs text-ink-soft">{{ config('ambition.brand') }}</p>
            </div>
        </div>

        {{-- Text lines --}}
        <div class="mt-4 space-y-2">
            <span class="block h-2 w-full rounded-full bg-line"></span>
            <span class="block h-2 w-11/12 rounded-full bg-line"></span>
            <span class="art-meter block h-2 w-3/4 rounded-full" style="background: color-mix(in srgb, var(--tile) 35%, white)"></span>
        </div>

        <ul class="mt-4 space-y-2">
            @foreach ($points as $i => $point)
                <li class="legal-tick flex items-center gap-2.5 rounded-lg border border-line-sky bg-paper px-3 py-1.5 text-sm font-medium text-ink-strong" style="animation-delay: {{ $i * 0.9 }}s">
                    <span class="legal-tick-chip grid size-5 shrink-0 place-items-center rounded-full text-paper" style="animation-delay: {{ $i * 0.9 }}s"><x-lucide name="check" class="size-3" /></span>
                    <span class="truncate">{{ $point }}</span>
                </li>
            @endforeach
        </ul>

        {{-- Signature line --}}
        <div class="mt-5 flex items-end justify-between gap-4 border-t border-dashed border-line-strong pt-4">
            <svg viewBox="0 0 120 30" class="h-7 w-28 text-(--tile)" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path class="legal-sign" d="M3 22c8-14 14-16 15-9s-4 12 2 9 8-15 13-13-2 14 4 12 7-10 11-9 1 8 6 7 9-6 14-6 6 4 12 3 12-5 18-6"/></svg>
            <span class="h-2 w-16 rounded-full bg-line"></span>
        </div>
    </div>

    @if ($stamp)
        <div class="float-y float-y-slow absolute -top-1 right-0 sm:-right-2">
            <div class="grid size-24 rotate-12 place-items-center rounded-full border-2 border-dashed bg-paper p-2 text-center shadow-[var(--shadow-card)]" style="border-color: color-mix(in srgb, var(--tile) 55%, white)">
                <span class="grid place-items-center gap-0.5">
                    <x-lucide :name="$stampIcon" class="size-5 text-(--tile)" />
                    <span class="text-[0.6875rem] font-bold leading-tight text-ink">{{ $stamp }}</span>
                </span>
            </div>
        </div>
    @endif

    @if ($note)
        <div class="float-y float-y-late absolute bottom-0 left-0 flex items-center gap-2.5 rounded-xl border border-line-sky bg-paper px-3.5 py-2.5 shadow-[var(--shadow-card)] sm:-left-2">
            <span class="grid size-8 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$noteIcon" class="size-4" /></span>
            <span class="text-sm font-semibold text-ink">{{ $note }}</span>
        </div>
    @endif
</div>
