{{-- A value with a copy icon beside it (the icon appears once JS runs; the text is always selectable). `label` adds words to the icon. --}}
@props(['value', 'label' => null, 'mono' => true])
<span {{ $attributes->class('inline-flex max-w-full flex-wrap items-center gap-2') }}>
    <span data-copy-text @class(['select-all break-all text-ink', 'font-mono' => $mono])>{{ $value }}</span>
    <x-copy-button :value="$value" :label="$label" />
</span>
