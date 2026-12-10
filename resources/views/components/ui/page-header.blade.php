{{--
    Page header for client/admin pages: optional breadcrumb, h1 title, description and an `actions` slot (right on wide
    screens, below on phones). The shells already show a breadcrumb in the top bar; pass :breadcrumb only for deep pages.
    <x-ui.page-header title="Invoices" description="Every GST invoice, paid or due.">
        <x-slot:actions><x-ui.button variant="primary" icon="plus" :href="…">New invoice</x-ui.button></x-slot:actions>
    </x-ui.page-header>
--}}
@props(['title', 'description' => null, 'breadcrumb' => null, 'icon' => null])
<header data-slot="page-header" {{ $attributes->class('mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between') }}>
    <div class="min-w-0">
        @if ($breadcrumb)<x-ui.breadcrumb :items="$breadcrumb" class="mb-2" />@endif
        <div class="flex items-center gap-3">
            @if ($icon)<span class="grid size-10 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-5" /></span>@endif
            <h1 class="min-w-0 font-display text-2xl font-bold leading-tight text-ink md:text-[1.75rem]">{{ $title }}</h1>
        </div>
        @if ($description)<p class="mt-1.5 max-w-2xl text-ink-soft">{{ $description }}</p>@endif
        {{ $slot }}
    </div>
    @isset($actions)<div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>@endisset
</header>
