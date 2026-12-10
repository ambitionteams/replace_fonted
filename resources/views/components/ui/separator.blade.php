{{-- Separator (shadcn/ui separator). orientation: horizontal | vertical. decorative (default) hides it from screen readers. --}}
@props(['orientation' => 'horizontal', 'decorative' => true])
<div @if ($decorative) role="none" @else role="separator" aria-orientation="{{ $orientation }}" @endif {{ $attributes->class(['shrink-0 bg-line', 'h-px w-full' => $orientation === 'horizontal', 'h-full min-h-4 w-px self-stretch' => $orientation === 'vertical']) }}></div>
