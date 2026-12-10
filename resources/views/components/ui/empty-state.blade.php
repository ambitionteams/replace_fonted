{{--
    Empty state: icon chip, title, one line of help and an optional `actions` slot (or the default slot).
    <x-ui.empty-state icon="globe" title="No domains yet" description="Search for a name to get started.">
        <x-ui.button :href="route('domains.index')" variant="primary" icon="search">Find a domain</x-ui.button>
    </x-ui.empty-state>
--}}
@props(['icon' => 'inbox', 'title', 'description' => null])
<div data-slot="empty" {{ $attributes->class('flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-line-strong bg-paper px-6 py-12 text-center') }}>
    <span class="grid size-12 place-items-center rounded-xl bg-cobalt-tint text-cobalt ring-1 ring-inset ring-cobalt/10"><x-lucide :name="$icon" class="size-5.5" /></span>
    <div class="grid max-w-sm gap-1">
        <p class="font-display text-base font-semibold text-ink">{{ $title }}</p>
        @if ($description)<p class="text-sm text-ink-soft">{{ $description }}</p>@endif
    </div>
    @if ($slot->isNotEmpty())<div class="mt-2 flex flex-wrap items-center justify-center gap-2">{{ $slot }}</div>@endif
</div>
