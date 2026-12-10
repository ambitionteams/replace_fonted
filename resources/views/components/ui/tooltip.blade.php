{{--
    Tooltip (shadcn/ui tooltip, CSS only): shows `text` on hover and keyboard focus. ui-kit.js links it to the first
    focusable element in the slot with aria-describedby. side: top | bottom | right. Never put essential info only here.
    <x-ui.tooltip text="Copy to clipboard"><x-ui.button size="icon-sm" variant="ghost" type="button" aria-label="Copy"><x-lucide name="copy" /></x-ui.button></x-ui.tooltip>
--}}
@props(['text', 'side' => 'top'])
@php $tipId = 'tip-'.\Illuminate\Support\Str::random(6); @endphp
<span data-tooltip="{{ $tipId }}" {{ $attributes->class('relative inline-flex') }}>
    {{ $slot }}
    <span id="{{ $tipId }}" role="tooltip" class="ui-tooltip" data-side="{{ $side }}">{{ $text }}</span>
</span>
