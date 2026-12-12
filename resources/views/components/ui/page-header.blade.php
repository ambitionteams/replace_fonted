{{--
    Page header for client/admin pages: a soft colour banner (owner, 2026-12-12) with optional breadcrumb, h1 title,
    description and an `actions` slot (right on wide screens, below on phones). With `icon` the title gets a gradient
    chip (`tone` = a colour token: cobalt, violet, emerald-strong, rose, cyan, amber-strong); without it a colour bar.
    <x-ui.page-header title="Invoices" icon="receipt-indian-rupee" description="Every GST invoice, paid or due.">
        <x-slot:actions><x-ui.button variant="primary" icon="plus" :href="…">New invoice</x-ui.button></x-slot:actions>
    </x-ui.page-header>
--}}
@props(['title', 'description' => null, 'breadcrumb' => null, 'icon' => null, 'tone' => 'cobalt'])
<header data-slot="page-header" {{ $attributes->class('page-banner mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between') }}>
    <div class="min-w-0">
        @if ($breadcrumb)<x-ui.breadcrumb :items="$breadcrumb" class="mb-2" />@endif
        <div class="flex items-center gap-3">
            @if ($icon)
                <span class="tile-chip size-11 rounded-xl" style="--tile: var(--color-{{ $tone }})" aria-hidden="true"><x-lucide :name="$icon" class="size-5.5" /></span>
            @else
                <span class="h-8 w-1.5 shrink-0 rounded-full bg-linear-to-b from-cobalt via-violet to-rose" aria-hidden="true"></span>
            @endif
            <h1 class="min-w-0 font-display text-2xl font-bold leading-tight text-ink md:text-[1.75rem]">{{ $title }}</h1>
        </div>
        @if ($description)<p class="mt-1.5 max-w-2xl text-ink-soft">{{ $description }}</p>@endif
        {{ $slot }}
    </div>
    @isset($actions)<div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>@endisset
</header>
