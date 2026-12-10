{{--
    Dropdown menu (shadcn/ui dropdown-menu) on the native popover API: the trigger works without JS; ui-kit.js places the
    menu under the trigger (align start | end), focuses the first item and adds Arrow / Home / End keys. Esc and outside
    clicks close it (native). Items: x-ui.dropdown.item, .label, .separator.
    Props: id, align (end), width (Tailwind class, default w-56), triggerClass, label (aria-label of the trigger).
    Slots: `trigger` (button content), default (items).
    <x-ui.dropdown id="row-42" label="Actions for invoice 42">
        <x-slot:trigger><x-lucide name="ellipsis" class="size-4" /></x-slot:trigger>
        <x-ui.dropdown.item :href="route(…)" icon="eye">View</x-ui.dropdown.item>
        <x-ui.dropdown.separator />
        <x-ui.dropdown.item icon="trash-2" variant="destructive" data-dialog-open="del-42">Delete</x-ui.dropdown.item>
    </x-ui.dropdown>
--}}
@props(['id', 'align' => 'end', 'width' => 'w-56', 'triggerClass' => null, 'label' => null])
<button type="button" popovertarget="{{ $id }}" aria-haspopup="menu" aria-controls="{{ $id }}" @if ($label) aria-label="{{ $label }}" @endif data-menu-trigger-for="{{ $id }}"
        class="{{ $triggerClass ?? 'inline-flex h-9 min-w-9 items-center justify-center gap-2 rounded-lg px-2.5 text-sm font-semibold text-ink-strong transition-colors hover:bg-cloud hover:text-cobalt aria-expanded:bg-cloud focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30' }}">{{ $trigger }}</button>
<div id="{{ $id }}" popover role="menu" data-ui-menu data-align="{{ $align }}" @if ($label) aria-label="{{ $label }}" @endif {{ $attributes->class('ui-menu '.$width) }}>
    {{ $slot }}
</div>
