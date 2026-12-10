{{--
    Alert (shadcn/ui alert): an inline callout with an icon, optional title and description (slot).
    variant: default | info | success | warning | destructive. icon overrides the variant icon (icon=false hides it).
    destructive/warning use role="alert", the others role="status". dismissible adds a close button (ui-kit.js).
    <x-ui.alert variant="warning" title="Payment overdue">Invoice #2041 was due on 3 Dec.</x-ui.alert>
--}}
@props(['variant' => 'default', 'title' => null, 'icon' => null, 'dismissible' => false])
@php
    $styles = [
        'default' => ['border-line-sky bg-paper text-ink-soft', 'text-cobalt', 'info'],
        'info' => ['border-cobalt/25 bg-cobalt-tint text-ink-strong', 'text-cobalt', 'info'],
        'success' => ['border-emerald/30 bg-emerald-tint text-emerald-strong', 'text-emerald-strong', 'circle-check'],
        'warning' => ['border-amber/40 bg-amber-tint text-amber-strong', 'text-amber-strong', 'triangle-alert'],
        'destructive' => ['border-danger/30 bg-danger-tint text-danger', 'text-danger', 'circle-alert'],
    ];
    [$box, $iconColour, $defaultIcon] = $styles[$variant] ?? $styles['default'];
    $icon = $icon === false ? null : ($icon ?? $defaultIcon);
@endphp
<div data-slot="alert" role="{{ in_array($variant, ['destructive', 'warning'], true) ? 'alert' : 'status' }}" {{ $attributes->class('relative flex w-full items-start gap-3 rounded-xl border px-4 py-3 text-sm '.$box) }}>
    @if ($icon)<x-lucide :name="$icon" class="mt-0.5 size-4.5 {{ $iconColour }}" />@endif
    <div class="min-w-0 flex-1">
        @if ($title)<p class="font-semibold leading-snug {{ $variant === 'default' || $variant === 'info' ? 'text-ink' : '' }}">{{ $title }}</p>@endif
        @if ($slot->isNotEmpty())<div @class(['leading-relaxed [&_a]:font-semibold [&_a]:underline', 'mt-1' => $title, 'opacity-90' => $title && $variant !== 'default'])>{{ $slot }}</div>@endif
    </div>
    @isset($actions)<div class="flex shrink-0 items-center gap-2">{{ $actions }}</div>@endisset
    @if ($dismissible)
        <button type="button" data-alert-dismiss class="-m-1 grid size-7 shrink-0 place-items-center rounded-md opacity-70 hover:bg-paper/60 hover:opacity-100" aria-label="Dismiss"><x-lucide name="x" class="size-4" /></button>
    @endif
</div>
