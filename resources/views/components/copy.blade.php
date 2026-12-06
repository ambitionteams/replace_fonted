{{-- A value with a click-to-copy button (the button appears once JS runs; the text is always selectable). --}}
@props(['value', 'label' => 'Copy', 'mono' => true])
<span {{ $attributes->class('inline-flex max-w-full flex-wrap items-center gap-2') }}>
    <span @class(['select-all break-all text-ink', 'font-mono' => $mono])>{{ $value }}</span>
    <button type="button" hidden data-copy="{{ $value }}" class="inline-flex items-center gap-1 rounded-md border border-line-strong bg-paper px-2 py-0.5 text-xs font-semibold text-ink-strong hover:border-cobalt hover:text-cobalt">
        <x-lucide name="copy" class="size-3.5" /><span data-copy-label>{{ $label }}</span><span class="sr-only"> {{ $value }}</span>
    </button>
</span>
