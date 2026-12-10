{{--
    Card (shadcn/ui card): white panel, sky hairline, soft blue elevation.
    Either use the sub-components (x-ui.card.header / .title / .description / .action / .content / .footer)
    or the shorthand props `title`, `description` and the `actions` slot, then put the body in the slot.
    padding=false drops the body padding (tables, lists that run edge to edge). `as` changes the tag (section, article…).
    <x-ui.card title="Billing details" description="Shown on your GST invoice.">…</x-ui.card>
--}}
@props(['title' => null, 'description' => null, 'as' => 'div', 'padding' => true, 'actions' => null])
<{{ $as }} data-slot="card" {{ $attributes->class('flex flex-col rounded-xl border border-line-sky bg-paper text-ink-soft shadow-[var(--shadow-card)]') }}>
    @if ($title || $actions)
        <x-ui.card.header>
            @if ($title)<x-ui.card.title>{{ $title }}</x-ui.card.title>@endif
            @if ($description)<x-ui.card.description>{{ $description }}</x-ui.card.description>@endif
            @if ($actions)<x-ui.card.action>{{ $actions }}</x-ui.card.action>@endif
        </x-ui.card.header>
        <div @class(['px-6 pb-6' => $padding, 'min-w-0'])>{{ $slot }}</div>
    @elseif ($padding === true && $slot->isNotEmpty() && ! str_contains($slot, 'data-slot="card-'))
        <div class="min-w-0 p-6">{{ $slot }}</div>
    @else
        {{ $slot }}
    @endif
</{{ $as }}>
