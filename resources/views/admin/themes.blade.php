@extends('layouts.admin', ['title' => 'Themes'])

@section('admin')
<x-ui.page-header icon="layout-template" tone="rose" title="Themes" description="Each theme changes only how the public site and client area look. Prices, cart, billing, GST invoices and provisioning stay the same whichever theme is live. Preview a theme on the real site before you activate it; only staff see a preview.">
    <x-slot:actions>
        @if (auth()->user()->hasPermission('pricing.view'))
            <x-ui.button variant="secondary" icon="indian-rupee" :href="route('admin.pricing')">Manage pricing</x-ui.button>
        @endif
    </x-slot:actions>
</x-ui.page-header>

<ul class="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-3" aria-label="Installed themes">
    @foreach ($themes as $slug => $theme)
        @php $isActive = $slug === $active; @endphp
        <li @class(['flex min-w-0 flex-col overflow-hidden rounded-xl border bg-paper shadow-[var(--shadow-card)] transition-shadow hover:shadow-[var(--shadow-lift)]', 'border-emerald ring-1 ring-emerald' => $isActive, 'border-line-sky' => ! $isActive])>
            <div class="aspect-[16/10] border-b border-line-sky bg-cloud">
                @if ($theme['screenshot'])
                    <img src="{{ route('admin.themes.screenshot', $slug) }}" alt="Preview of the {{ $theme['name'] }} theme" class="size-full object-cover object-top" loading="lazy">
                @else
                    <div class="grid size-full place-items-center text-ink-soft"><x-lucide name="layout-template" class="size-10" /></div>
                @endif
            </div>
            <div class="flex flex-1 flex-col p-5">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-display text-lg font-semibold text-ink">{{ $theme['name'] }}</h2>
                    @if ($isActive)
                        <x-ui.badge variant="success" dot>Live</x-ui.badge>
                    @endif
                    <x-ui.badge variant="muted">Built in</x-ui.badge>
                </div>
                <p class="mt-1 text-sm">Version {{ $theme['version'] }} · by {{ $theme['author'] }}</p>
                @if ($theme['description'])
                    <p class="mt-3 text-sm">{{ $theme['description'] }}</p>
                @endif
                <dl class="mt-4 grid grid-cols-2 gap-3 rounded-lg bg-ice/70 px-3 py-2.5 text-sm">
                    <div><dt>Views changed</dt><dd class="font-semibold text-ink">{{ $slug === \App\Services\Brand\ThemeManager::DEFAULT ? 'Base design' : $theme['overrides'] }}</dd></div>
                    <div><dt>Layouts</dt><dd class="font-semibold text-ink">{{ $theme['layouts'] ? implode(', ', $theme['layouts']) : 'All' }}</dd></div>
                </dl>
                <div class="mt-auto flex flex-wrap gap-2 border-t border-line-sky pt-4 mt-5">
                    @unless ($isActive)
                        <form method="POST" action="{{ route('admin.themes.activate', $slug) }}">
                            @csrf
                            <x-ui.button variant="primary" size="sm" icon="check">Activate<span class="sr-only"> {{ $theme['name'] }}</span></x-ui.button>
                        </form>
                    @endunless
                    <x-ui.button variant="outline" size="sm" icon="eye" :href="route('home', ['preview_theme' => $slug])" target="_blank" rel="noopener">Live preview<span class="sr-only"> of {{ $theme['name'] }} (opens in a new tab)</span></x-ui.button>
                </div>
            </div>
        </li>
    @endforeach
</ul>

<p class="mt-8 text-sm text-ink-soft">Themes ship with the code (resources/themes). Uploading a theme ZIP is switched off for security: a theme is code that runs on the server.</p>
@endsection
