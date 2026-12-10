{{--
    Error pages (404, 419, 500, 503). Standalone on purpose: it renders without the web middleware, the session,
    the database or the active theme, so an error never cascades into a second one. Light canvas, kit card, real links.
    Child views set: code, title, message, icon, and optionally section('actions') and section('extra').
--}}
@php
    $home = \Illuminate\Support\Facades\Route::has('home') ? route('home') : url('/');
    $links = collect([
        ['hosting.shared', 'Web hosting', 'server'],
        ['domains.index', 'Domains', 'globe'],
        ['hosting.vps', 'VPS servers', 'cpu'],
        ['contact', 'Contact us', 'message-circle'],
    ])->filter(fn ($l) => \Illuminate\Support\Facades\Route::has($l[0]));
@endphp
<!DOCTYPE html>
<html lang="en-IN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#ffffff">
    <title>@yield('title') | {{ config('ambition.brand') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-paper font-sans text-ink-soft">
    <main id="main" class="hero-light relative flex min-h-screen flex-col overflow-hidden">
        <div aria-hidden="true" class="hero-grid pointer-events-none absolute inset-0"></div>
        <header class="relative mx-auto flex w-full max-w-5xl items-center justify-between gap-4 px-4 py-5">
            <a href="{{ $home }}" aria-label="{{ config('ambition.brand') }} home"><x-logo /></a>
            <x-ui.button :href="$home" variant="ghost" size="sm" icon="house">Home</x-ui.button>
        </header>

        <div class="relative mx-auto flex w-full max-w-2xl flex-1 flex-col justify-center px-4 pb-16 pt-6">
            <div class="rounded-xl border border-line-sky bg-paper p-6 shadow-[var(--shadow-lift)] sm:p-10">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt ring-1 ring-inset ring-cobalt/10" aria-hidden="true"><x-lucide :name="trim($__env->yieldContent('icon', 'compass'))" class="size-5.5" /></span>
                    <x-ui.badge variant="outline" class="font-mono">Error @yield('code')</x-ui.badge>
                </div>
                <h1 class="mt-6 text-balance text-3xl font-bold tracking-tight sm:text-4xl">@yield('title')</h1>
                <p class="mt-3 text-pretty text-lg leading-relaxed">@yield('message')</p>
                <div class="mt-8 flex flex-wrap gap-3">
                    @hasSection('actions')
                        @yield('actions')
                    @else
                        <x-ui.button :href="$home" variant="primary" size="lg" icon="house">Back to the homepage</x-ui.button>
                    @endif
                </div>

                @yield('extra')

                @if ($links->isNotEmpty())
                    <div class="mt-10 border-t border-line-sky pt-6">
                        <p class="text-sm font-semibold text-ink">Popular pages</p>
                        <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                            @foreach ($links as [$route, $label, $icon])
                                <li><a href="{{ route($route) }}" class="group flex items-center gap-3 rounded-lg border border-line-sky px-3.5 py-2.5 text-sm font-semibold text-ink-strong transition-colors hover:border-cobalt/50 hover:bg-cloud hover:text-cobalt">
                                    <x-lucide :name="$icon" class="size-4 text-cobalt" />{{ $label }}<x-lucide name="arrow-right" class="ml-auto size-4 text-ink-soft transition-transform group-hover:translate-x-0.5" />
                                </a></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
            <p class="mt-6 text-center text-sm">Need a hand? Email <a href="mailto:{{ config('ambition.contact.support_email') }}" class="font-semibold text-cobalt hover:underline">{{ config('ambition.contact.support_email') }}</a>@if (\Illuminate\Support\Facades\Route::has('status')) or <a href="{{ route('status') }}" class="font-semibold text-cobalt hover:underline">check service status</a>@endif.</p>
        </div>
    </main>
</body>
</html>
