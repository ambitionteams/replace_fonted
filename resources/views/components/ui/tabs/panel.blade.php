{{-- One tab panel of x-ui.tabs (`name` matches a key of the parent's :tabs). --}}
@aware(['id' => 'tabs'])
@props(['name'])
<div role="tabpanel" id="{{ $id }}-panel-{{ $name }}" data-tab-panel="{{ $name }}" aria-labelledby="{{ $id }}-tab-{{ $name }}" tabindex="0" {{ $attributes->class('min-w-0 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/25 rounded-lg') }}>{{ $slot }}</div>
