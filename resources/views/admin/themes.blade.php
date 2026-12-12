@extends('layouts.admin', ['title' => 'Themes'])

@section('admin')
<x-ui.page-header icon="layout-template" tone="rose" title="Themes" description="Each theme changes only how the public site and client area look. Prices, cart, billing, GST invoices and provisioning stay the same whichever theme is live. Preview a theme on the real site before you activate it; only staff see a preview.">
    <x-slot:actions>
        @if (auth()->user()->hasPermission('pricing.view'))
            <x-ui.button variant="secondary" icon="indian-rupee" :href="route('admin.pricing')">Manage pricing</x-ui.button>
        @endif
        <form method="GET" action="{{ route('admin.themes.starter-kit') }}" class="inline-flex">
            <x-ui.button type="submit" variant="outline" icon="download">Download starter theme</x-ui.button>
        </form>
    </x-slot:actions>
</x-ui.page-header>

@if (session('theme_errors'))
    <x-ui.alert variant="destructive" title="The theme was not installed. Fix these and upload it again:" class="mb-6">
        <ul class="mt-2 list-disc space-y-1 pl-5">
            @foreach (session('theme_errors') as $problem)<li class="break-words">{{ $problem }}</li>@endforeach
        </ul>
    </x-ui.alert>
@endif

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
                    <x-ui.badge variant="muted">{{ $theme['source'] === 'bundled' ? 'Built in' : 'Uploaded' }}</x-ui.badge>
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
                    @if ($theme['source'] === 'installed' && ! $isActive)
                        <x-ui.button type="button" variant="destructive-outline" size="sm" icon="trash-2" data-dialog-open="del-theme-{{ $slug }}">Delete<span class="sr-only"> {{ $theme['name'] }}</span></x-ui.button>
                        <x-ui.dialog.confirm :id="'del-theme-'.$slug" :title="'Delete the '.$theme['name'].' theme?'" :action="route('admin.themes.destroy', $slug)" method="DELETE" confirm="Delete theme">
                            Its files are removed from the server. Upload the ZIP again to bring it back.
                        </x-ui.dialog.confirm>
                    @endif
                </div>
            </div>
        </li>
    @endforeach
</ul>

<section class="mt-10 grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]" aria-labelledby="h-upload">
    <form method="POST" action="{{ route('admin.themes.store') }}" enctype="multipart/form-data" class="card min-w-0 p-6">
        @csrf
        <h2 id="h-upload" class="font-display text-lg font-semibold text-ink">Upload a theme</h2>
        <p class="mt-1 text-sm">A .zip of up to 5 MB. It is checked file by file, installed switched off, and you can preview it before anyone else sees it.</p>
        <x-ui.label for="theme-zip" class="mt-5 mb-2">Theme ZIP</x-ui.label>
        <x-ui.input id="theme-zip" name="theme" type="file" accept=".zip,application/zip" required :aria-invalid="$errors->has('theme') ? 'true' : null" :aria-describedby="$errors->has('theme') ? 'theme-zip-error' : null" />
        @error('theme')<p id="theme-zip-error" class="field-error">{{ $message }}</p>@enderror
        <x-ui.checkbox name="replace" value="1" id="theme-replace" label="Replace an uploaded theme with the same slug (upgrade)" class="mt-4" />
        <x-ui.button variant="primary" icon="upload" class="mt-6">Check and install</x-ui.button>
    </form>

    <div class="card min-w-0 p-6 text-sm">
        <h2 class="font-display text-lg font-semibold text-ink">What a theme ZIP may contain</h2>
        <ul class="mt-3 space-y-2">
            <li><code class="font-mono text-ink">theme.json</code>: <code class="font-mono">slug</code>, <code class="font-mono">name</code>, <code class="font-mono">version</code>, <code class="font-mono">author</code>, <code class="font-mono">description</code>, <code class="font-mono">screenshot</code>, <code class="font-mono">layouts</code></li>
            <li>A screenshot next to it (PNG, JPG or WebP)</li>
            <li><code class="font-mono text-ink">views/**/*.blade.php</code>: only the views it changes, with the same names as the built-in ones</li>
            <li><code class="font-mono text-ink">assets/*.css</code> plus WOFF2 fonts and images, linked after the core stylesheet</li>
        </ul>
        <p class="mt-4">Refused: PHP tags, <code class="font-mono">@@inject</code>, <code class="font-mono">@@use</code>, shell, file, network and database calls, facades and models, JavaScript or SVG files, and views for admin, GST invoices, email and payments. A theme reads prices through <code class="font-mono">&lt;x-price&gt;</code> and <code class="font-mono">PricingService</code>, and brand details through <code class="font-mono">config('ambition.*')</code>.</p>
        <p class="mt-3 font-semibold text-ink">A theme is still code that runs on your server: install themes only from authors you trust.</p>
    </div>
</section>
@endsection
