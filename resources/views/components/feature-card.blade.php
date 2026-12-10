{{--
    Feature card for marketing grids (why us, use cases, what's included, how it works).
    icon (Lucide), title, tone (cobalt | indigo | emerald | violet), as (li default), href (whole card becomes a link).
    Slot = the description; optional `footer` slot (price line, link).
    <x-feature-card icon="shield-check" title="Imunify360">Malware blocked before it lands.</x-feature-card>
--}}
@props(['icon', 'title', 'tone' => 'cobalt', 'as' => 'li', 'href' => null])
@php
    $chip = [
        'cobalt' => 'bg-cobalt-tint text-cobalt ring-cobalt/10',
        'indigo' => 'bg-indigo-tint text-indigo ring-indigo/10',
        'emerald' => 'bg-emerald-tint text-emerald-strong ring-emerald/15',
        'violet' => 'bg-violet-tint text-violet ring-violet/10',
    ][$tone] ?? 'bg-cobalt-tint text-cobalt ring-cobalt/10';
@endphp
<{{ $as }} {{ $attributes->class([
    'relative flex flex-col rounded-xl border border-line-sky bg-paper p-6 shadow-[var(--shadow-card)]',
    'group transition-[border-color,box-shadow] hover:border-cobalt/50 hover:shadow-[var(--shadow-lift)] focus-within:border-cobalt' => $href,
]) }}>
    <span class="grid size-10 shrink-0 place-items-center rounded-lg ring-1 ring-inset {{ $chip }}" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
    <h3 class="mt-5 font-display text-lg font-semibold leading-snug text-ink">
        @if ($href)<a href="{{ $href }}" class="after:absolute after:inset-0 after:rounded-xl group-hover:text-cobalt">{{ $title }}</a>@else{{ $title }}@endif
    </h3>
    @if ($slot->isNotEmpty())<div class="mt-1.5 flex-1 text-[0.9375rem] leading-relaxed text-ink-soft">{{ $slot }}</div>@endif
    @isset($footer)<div class="mt-5">{{ $footer }}</div>@endisset
</{{ $as }}>
