{{--
    Public section heading: one consistent title + intro block for every marketing section.
    title, intro (optional), id (for aria-labelledby), as (h2 default), align (left | center), size (default | lg).
    Slot `actions` sits on the right on wide screens (cycle toggle, filter, "See all" link).
    <x-section-heading id="plans-title" title="Choose your plan" intro="Longer terms cost less per month.">
        <x-slot:actions><x-cycle-toggle … /></x-slot:actions>
    </x-section-heading>
--}}
@props(['title', 'intro' => null, 'id' => null, 'as' => 'h2', 'align' => 'left', 'size' => 'default'])
<div {{ $attributes->class([
    'flex flex-wrap gap-x-8 gap-y-5',
    'items-end justify-between' => $align !== 'center',
    'flex-col items-center text-center' => $align === 'center',
]) }}>
    <div @class(['min-w-0 max-w-2xl', 'mx-auto' => $align === 'center'])>
        <{{ $as }} @if ($id) id="{{ $id }}" @endif @class([
            'text-balance font-bold tracking-tight text-ink',
            'text-3xl md:text-[2.5rem] md:leading-[1.1]' => $size !== 'lg',
            'text-4xl md:text-5xl md:leading-[1.05]' => $size === 'lg',
        ])>{{ $title }}</{{ $as }}>
        @if ($intro)<p class="mt-3 text-pretty text-lg leading-relaxed text-ink-soft">{{ $intro }}</p>@endif
        {{ $slot }}
    </div>
    @isset($actions)<div class="flex flex-wrap items-center gap-3">{{ $actions }}</div>@endisset
</div>
