@extends('layouts.admin', ['title' => 'Themes'])

@section('admin')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold">Themes</h1>
        <p class="mt-1 max-w-3xl">Each theme changes only how the public site and client area look. Prices, cart, billing, GST invoices and provisioning stay the same whichever theme is live. Preview a theme on the real site before you activate it; only staff see a preview.</p>
    </div>
</div>

<x-flash class="mt-6" />
@if (session('theme_errors'))
    <div class="mt-6 rounded-[var(--radius-control)] border border-danger/30 bg-danger-tint p-4 text-sm text-danger" role="alert">
        <p class="font-semibold">The theme was not installed. Fix these and upload it again:</p>
        <ul class="mt-2 list-disc space-y-1 pl-5">
            @foreach (session('theme_errors') as $problem)<li class="break-words">{{ $problem }}</li>@endforeach
        </ul>
    </div>
@endif

<ul class="mt-8 grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-3" aria-label="Installed themes">
    @foreach ($themes as $slug => $theme)
        @php $isActive = $slug === $active; @endphp
        <li @class(['card flex min-w-0 flex-col overflow-hidden', 'ring-2 ring-emerald' => $isActive])>
            <div class="aspect-[16/10] border-b border-line-sky bg-cloud">
                @if ($theme['screenshot'])
                    <img src="{{ route('admin.themes.screenshot', $slug) }}" alt="Preview of the {{ $theme['name'] }} theme" class="size-full object-cover object-top" loading="lazy">
                @else
                    <div class="grid size-full place-items-center text-ink-soft"><x-lucide name="layout-template" class="size-10" /></div>
                @endif
            </div>
            <div class="flex flex-1 flex-col p-5">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-xl font-bold">{{ $theme['name'] }}</h2>
                    @if ($isActive)
                        <span class="pill-good"><span class="pill-dot"></span>Live</span>
                    @endif
                    <span class="pill-muted">{{ $theme['source'] === 'bundled' ? 'Built in' : 'Uploaded' }}</span>
                </div>
                <p class="mt-1 text-sm">Version {{ $theme['version'] }} · by {{ $theme['author'] }}</p>
                @if ($theme['description'])
                    <p class="mt-3 text-sm">{{ $theme['description'] }}</p>
                @endif
                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                    <div><dt>Views changed</dt><dd class="font-semibold text-ink">{{ $slug === \App\Services\Brand\ThemeManager::DEFAULT ? 'Base design' : $theme['overrides'] }}</dd></div>
                    <div><dt>Layouts</dt><dd class="font-semibold text-ink">{{ $theme['layouts'] ? implode(', ', $theme['layouts']) : 'All' }}</dd></div>
                </dl>
                <div class="mt-auto flex flex-wrap gap-2 pt-5">
                    @unless ($isActive)
                        <form method="POST" action="{{ route('admin.themes.activate', $slug) }}">
                            @csrf
                            <button class="btn-primary px-4 py-2 text-sm">Activate<span class="sr-only"> {{ $theme['name'] }}</span></button>
                        </form>
                    @endunless
                    <a href="{{ route('home', ['preview_theme' => $slug]) }}" target="_blank" rel="noopener" class="btn-outline px-4 py-2 text-sm">
                        <x-lucide name="eye" class="size-4" />Live preview<span class="sr-only"> of {{ $theme['name'] }} (opens in a new tab)</span>
                    </a>
                    @if ($theme['source'] === 'installed' && ! $isActive)
                        <form method="POST" action="{{ route('admin.themes.destroy', $slug) }}" onsubmit="return confirm('Delete the {{ e($theme['name']) }} theme?')">
                            @csrf @method('DELETE')
                            <button class="btn-soft px-4 py-2 text-sm text-danger">Delete<span class="sr-only"> {{ $theme['name'] }}</span></button>
                        </form>
                    @endif
                </div>
            </div>
        </li>
    @endforeach
</ul>

<section class="mt-12 grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]" aria-labelledby="h-upload">
    <form method="POST" action="{{ route('admin.themes.store') }}" enctype="multipart/form-data" class="card p-6">
        @csrf
        <h2 id="h-upload" class="text-xl font-bold">Upload a theme</h2>
        <p class="mt-1 text-sm">A .zip of up to 5 MB. It is checked file by file, installed switched off, and you can preview it before anyone else sees it.</p>
        <label for="theme-zip" class="field-label mt-5">Theme ZIP</label>
        <input id="theme-zip" name="theme" type="file" accept=".zip,application/zip" required class="field py-2.5" @error('theme') aria-invalid="true" aria-describedby="theme-zip-error" @enderror>
        @error('theme')<p id="theme-zip-error" class="field-error">{{ $message }}</p>@enderror
        <label class="mt-4 flex items-center gap-2.5 text-sm text-ink">
            <input type="checkbox" name="replace" value="1" class="size-4 accent-cobalt">
            Replace an uploaded theme with the same slug (upgrade)
        </label>
        <button class="btn-primary mt-6"><x-lucide name="upload" class="size-4" />Check and install</button>
    </form>

    <div class="card p-6 text-sm">
        <h2 class="text-xl font-bold">What a theme ZIP may contain</h2>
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
