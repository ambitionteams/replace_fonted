{{-- Card header: title + description, with an optional x-ui.card.action on the right. `border` adds a hairline under it. --}}
@props(['border' => false])
<div data-slot="card-header" {{ $attributes->class(['grid auto-rows-min grid-rows-[auto_auto] items-start gap-1.5 px-6 pt-6 has-data-[slot=card-action]:grid-cols-[1fr_auto]', 'border-b border-line-sky pb-5 mb-0' => $border, 'pb-4' => ! $border]) }}>{{ $slot }}</div>
