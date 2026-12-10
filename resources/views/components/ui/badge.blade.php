{{--
    Badge (shadcn/ui badge) on the status-pill colours: tint background, *-strong text (bright shades are dots only).
    variant: default (cobalt tint) | solid (cobalt, white text) | secondary | outline | success | warning | info | danger | muted | popular (emerald-strong, white)
    dot: leading status dot. icon: Lucide name. <x-ui.badge variant="success" dot>Active</x-ui.badge>
--}}
@props(['variant' => 'default', 'dot' => false, 'icon' => null])
@php
    $variants = [
        'default' => 'bg-cobalt-tint text-cobalt ring-cobalt/15',
        'info' => 'bg-cobalt-tint text-cobalt ring-cobalt/15',
        'solid' => 'bg-cobalt text-paper ring-transparent',
        'secondary' => 'bg-indigo-tint text-indigo ring-indigo/15',
        'outline' => 'bg-paper text-ink-strong ring-line-strong',
        'success' => 'bg-emerald-tint text-emerald-strong ring-emerald/20',
        'warning' => 'bg-amber-tint text-amber-strong ring-amber/25',
        'danger' => 'bg-danger-tint text-danger ring-danger/15',
        'destructive' => 'bg-danger-tint text-danger ring-danger/15',
        'muted' => 'bg-ice text-ink-soft ring-line',
        'popular' => 'bg-emerald-strong text-paper ring-transparent',
    ];
    $dots = ['success' => 'bg-emerald-bright', 'warning' => 'bg-amber', 'popular' => 'bg-paper', 'solid' => 'bg-paper'];
@endphp
<span data-slot="badge" {{ $attributes->class('inline-flex w-fit shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset [&_svg]:size-3 '.($variants[$variant] ?? $variants['default'])) }}>
    @if ($dot)<span class="size-1.5 rounded-full {{ $dots[$variant] ?? 'bg-current' }}" aria-hidden="true"></span>@endif
    @if ($icon)<x-lucide :name="$icon" />@endif{{ $slot }}
</span>
