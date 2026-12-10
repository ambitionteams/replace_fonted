{{--
    Button (shadcn/ui button). Renders <a> when `href` is given, otherwise <button> (type defaults to "submit", like HTML).
    variant: default (solid cobalt) | primary (cobalt→indigo CTA gradient) | secondary (cobalt tint) | outline | ghost | destructive | link
    size:    sm | default | lg | icon | icon-sm
    icon / icon-right: Lucide names. loading: shows a spinner, sets aria-busy and disables the button.
    Any button inside a form also turns busy on submit (ui-kit.js), so double posts are avoided.
    <x-ui.button variant="primary" icon="plus" :href="route('admin.coupons.create')">New coupon</x-ui.button>
    <x-ui.button variant="outline" size="sm" type="button">Cancel</x-ui.button>
--}}
@props(['variant' => 'default', 'size' => 'default', 'href' => null, 'type' => 'submit', 'icon' => null, 'iconRight' => null, 'loading' => false, 'disabled' => false])
@php
    $base = 'inline-flex shrink-0 cursor-pointer items-center justify-center gap-2 whitespace-nowrap rounded-lg font-semibold transition-[color,background-color,border-color,box-shadow,transform,--tw-gradient-from,--tw-gradient-to] duration-150 ease-out active:scale-[0.98] disabled:pointer-events-none disabled:opacity-50 aria-disabled:pointer-events-none aria-disabled:opacity-50 aria-busy:cursor-progress [&_svg]:pointer-events-none [&_svg]:shrink-0';
    $variants = [
        'default' => 'bg-cobalt text-paper shadow-xs hover:bg-cobalt-hover',
        'primary' => 'bg-linear-to-r from-cobalt to-indigo text-paper shadow-[0_8px_20px_-10px_rgb(37_99_235/0.6)] hover:from-cobalt-hover hover:to-indigo-hover',
        'secondary' => 'bg-cobalt-tint text-cobalt hover:bg-line-sky',
        'outline' => 'border border-line-strong bg-paper text-ink shadow-xs hover:border-cobalt/60 hover:bg-cobalt-tint/50 hover:text-cobalt',
        'ghost' => 'text-ink-strong hover:bg-cloud hover:text-cobalt',
        'destructive' => 'bg-danger text-paper shadow-xs hover:bg-danger/90',
        'destructive-outline' => 'border border-danger/30 bg-paper text-danger shadow-xs hover:bg-danger-tint',
        'link' => 'h-auto px-0 text-cobalt underline-offset-4 hover:underline',
    ];
    $sizes = [
        'sm' => 'h-8 gap-1.5 px-3 text-sm [&_svg]:size-4',
        'default' => 'h-9.5 px-4 text-sm [&_svg]:size-4',
        'lg' => 'h-11 px-6 text-base [&_svg]:size-4.5',
        'icon' => 'size-9.5 [&_svg]:size-4.5',
        'icon-sm' => 'size-8 [&_svg]:size-4',
    ];
    $classes = $base.' '.($variants[$variant] ?? $variants['default']).' '.($variant === 'link' ? 'text-sm' : ($sizes[$size] ?? $sizes['default']));
@endphp
@if ($href)
    <a href="{{ $href }}" data-slot="button" @if ($disabled) aria-disabled="true" tabindex="-1" @endif {{ $attributes->class($classes) }}>
        @if ($icon)<x-lucide :name="$icon" />@endif{{ $slot }}@if ($iconRight)<x-lucide :name="$iconRight" />@endif
    </a>
@else
    <button type="{{ $type }}" data-slot="button" @disabled($disabled || $loading) @if ($loading) aria-busy="true" @endif {{ $attributes->class($classes) }}>
        @if ($loading)<x-lucide name="loader-circle" class="animate-spin" />@elseif ($icon)<x-lucide :name="$icon" />@endif{{ $slot }}@if ($iconRight)<x-lucide :name="$iconRight" />@endif
    </button>
@endif
