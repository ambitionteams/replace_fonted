{{-- Icon button that copies $value: the copy icon turns into a green tick and "Copied" (resources/js/ui.js initCopy). Hidden until JS runs. --}}
@props(['value', 'name' => null, 'label' => null])
<button type="button" hidden data-copy="{{ $value }}" title="Copy" aria-label="Copy {{ $name ?? $value }}"
        {{ $attributes->class('group/copy print:hidden inline-flex min-h-8 min-w-8 shrink-0 items-center justify-center gap-1 rounded-md border border-line-strong bg-paper px-1.5 font-sans text-xs font-semibold text-ink-strong transition-colors hover:border-cobalt hover:bg-cobalt-tint hover:text-cobalt') }}>
    <x-lucide name="copy" class="size-4 group-data-copied/copy:hidden" />
    <x-lucide name="check" class="hidden size-4 text-emerald-strong group-data-copied/copy:block" />
    <span data-copy-label role="status" class="empty:hidden">{{ $label }}</span>
</button>
