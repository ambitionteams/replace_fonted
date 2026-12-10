{{--
    Sheet (shadcn/ui sheet): a side drawer on native <dialog> (focus trap, Esc, backdrop click closes). Same open/close
    hooks as x-ui.dialog: data-dialog-open="{id}" / data-dialog-close. side: left | right. Used for mobile navigation and filters.
    <x-ui.sheet id="filters" side="right" title="Filters">…</x-ui.sheet>
--}}
@props(['id', 'title' => null, 'side' => 'left', 'description' => null])
<dialog id="{{ $id }}" data-dialog data-side="{{ $side }}" @if ($title) aria-labelledby="{{ $id }}-title" @else aria-label="Menu" @endif {{ $attributes->class('ui-sheet') }}>
    <div class="flex min-h-full flex-col">
        <div class="flex items-start justify-between gap-3 border-b border-line-sky px-5 py-4">
            <div class="grid gap-1">
                @isset($header){{ $header }}@else
                    @if ($title)<h2 id="{{ $id }}-title" class="font-display text-lg font-semibold text-ink">{{ $title }}</h2>@endif
                    @if ($description)<p class="text-sm text-ink-soft">{{ $description }}</p>@endif
                @endisset
            </div>
            <button type="button" data-dialog-close class="-mr-1 grid size-8 shrink-0 place-items-center rounded-md text-ink-soft hover:bg-cloud hover:text-ink" aria-label="Close"><x-lucide name="x" class="size-4" /></button>
        </div>
        <div class="flex-1 px-5 py-4">{{ $slot }}</div>
        @isset($footer)<div class="border-t border-line-sky px-5 py-4">{{ $footer }}</div>@endisset
    </div>
</dialog>
