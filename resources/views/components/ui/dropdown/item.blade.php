{{--
    Dropdown item: <a> with href, otherwise <button> (type="button" unless you pass type="submit" inside a form).
    icon: Lucide name; shortcut: hint on the right; variant="destructive" paints it red; disabled greys it out.
--}}
@props(['href' => null, 'icon' => null, 'variant' => null, 'shortcut' => null, 'disabled' => false, 'type' => 'button'])
@if ($href)
    <a href="{{ $href }}" role="menuitem" tabindex="-1" @if ($variant) data-variant="{{ $variant }}" @endif @if ($disabled) aria-disabled="true" @endif {{ $attributes->class('menu-item') }}>
        @if ($icon)<x-lucide :name="$icon" />@endif<span class="min-w-0 flex-1 truncate">{{ $slot }}</span>@if ($shortcut)<span class="ml-auto text-xs text-ink-soft">{{ $shortcut }}</span>@endif
    </a>
@else
    <button type="{{ $type }}" role="menuitem" tabindex="-1" @if ($variant) data-variant="{{ $variant }}" @endif @if ($disabled) aria-disabled="true" disabled @endif {{ $attributes->class('menu-item text-left') }}>
        @if ($icon)<x-lucide :name="$icon" />@endif<span class="min-w-0 flex-1 truncate">{{ $slot }}</span>@if ($shortcut)<span class="ml-auto text-xs text-ink-soft">{{ $shortcut }}</span>@endif
    </button>
@endif
