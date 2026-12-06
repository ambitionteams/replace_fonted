{{--
    Master layout. Phase 1 = foundation (head, pricing boot, compact header, footer).
    Phase 2 replaces the header with the glassmorphism mega-menu and the footer with the full sitemap.
    RULE: only link to named routes that exist (see routes/web.php).
--}}
@php
    $trust = config('ambition.trust');
    $cartCount = app(\App\Services\Cart\Cart::class)->count();
@endphp
<!DOCTYPE html>
<html lang="en-IN" data-currency="{{ $currency ?? '' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' | ' : '' }}{{ config('ambition.brand') }}</title>
    @isset($description)<meta name="description" content="{{ $description }}">@endisset
    <meta name="theme-color" content="#073f40">
    <x-pricing-boot />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="min-h-screen bg-paper font-sans text-ink">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-marigold focus:px-4 focus:py-2 focus:text-ink">Skip to content</a>

    <div class="bg-peacock-deep text-paper">
        <ul class="mx-auto flex max-w-7xl flex-wrap items-center justify-center gap-x-6 gap-y-1 px-4 py-2 text-[13px] font-medium text-paper/90 sm:justify-start">
            <li>Trusted by {{ $trust['clients'] }} clients</li>
            <li>{{ $trust['datacenter'] }}</li>
            <li class="hidden sm:block">{{ $trust['stack'] }}</li>
            <li class="hidden sm:block">{{ $trust['security'] }} protection</li>
            <li class="hidden md:block">Pay with UPI or RuPay</li>
        </ul>
    </div>

    <header class="sticky top-0 z-40 border-b border-line bg-paper/90 backdrop-blur">
        <div class="mx-auto flex max-w-7xl items-center gap-3 px-4 py-3 sm:gap-6">
            <a href="{{ route('home') }}" class="flex items-center gap-2 text-ink" aria-label="{{ config('ambition.brand') }} home">
                <svg width="30" height="30" viewBox="0 0 32 32" aria-hidden="true">
                    <rect width="32" height="32" rx="9" fill="#0a6464"/>
                    <path d="M8 23 16 8l8 15" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                    <circle cx="16" cy="19" r="2.6" fill="#f4b31b"/>
                </svg>
                <span class="font-display text-lg font-bold tracking-tight sm:text-xl">Ambition<span class="text-peacock">Host</span></span>
            </a>

            <nav aria-label="Primary" class="hidden items-center gap-1 md:flex">
                <a href="{{ route('home') }}" @class(['rounded-md px-3 py-2 text-[15px] font-semibold hover:bg-mist', 'text-peacock' => request()->routeIs('home')])>Home</a>
                <a href="{{ route('hosting.ai') }}" @class(['rounded-md px-3 py-2 text-[15px] font-semibold hover:bg-mist', 'text-peacock' => request()->routeIs('hosting.ai')])>AI Hosting</a>
            </nav>

            <div class="ml-auto flex items-center gap-2 sm:gap-3">
                <x-currency-switcher />
                <a href="{{ route('cart.index') }}" class="relative inline-flex items-center gap-2 rounded-[var(--radius-control)] border border-line px-3 py-2 text-sm font-semibold hover:bg-mist">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6"/><circle cx="10" cy="20.5" r="1.2"/><circle cx="17" cy="20.5" r="1.2"/></svg>
                    <span class="max-sm:sr-only">Cart</span>
                    @if ($cartCount)
                        <span class="rounded-full bg-marigold px-1.5 text-xs font-bold text-ink">{{ $cartCount }}</span>
                    @endif
                </a>
            </div>
        </div>
        <nav aria-label="Primary mobile" class="flex gap-1 border-t border-line px-4 py-2 md:hidden">
            <a href="{{ route('home') }}" class="rounded-md px-3 py-1.5 text-sm font-semibold hover:bg-mist">Home</a>
            <a href="{{ route('hosting.ai') }}" class="rounded-md px-3 py-1.5 text-sm font-semibold hover:bg-mist">AI Hosting</a>
        </nav>
    </header>

    <main id="main">
        @yield('content')
    </main>

    <footer class="mt-24 bg-peacock-deep text-paper">
        <div class="mx-auto grid max-w-7xl gap-10 px-4 py-14 md:grid-cols-[2fr_1fr_1fr]">
            <div class="max-w-sm">
                <p class="font-display text-2xl font-bold">AmbitionHost</p>
                <p class="mt-3 text-paper/80">Web, cloud and AI hosting on LiteSpeed and NVMe servers in an {{ $trust['datacenter'] }}, backed by people who answer.</p>
                <ul class="mt-6 flex flex-wrap gap-2" aria-label="Payment methods we accept">
                    @foreach ($trust['payments'] as $method)
                        <li class="rounded-md border border-paper/25 px-2.5 py-1 text-xs font-semibold text-paper/90">{{ $method }}</li>
                    @endforeach
                </ul>
            </div>
            <div>
                <p class="font-semibold">Products</p>
                <ul class="mt-3 space-y-2 text-paper/80">
                    <li><a class="hover:text-paper hover:underline" href="{{ route('hosting.ai') }}">AI Hosting</a></li>
                    <li><a class="hover:text-paper hover:underline" href="{{ route('cart.index') }}">Your cart</a></li>
                </ul>
            </div>
            <div>
                <p class="font-semibold">Talk to us</p>
                <ul class="mt-3 space-y-2 text-paper/80">
                    <li><a class="hover:text-paper hover:underline" href="mailto:{{ config('ambition.contact.sales_email') }}">{{ config('ambition.contact.sales_email') }}</a></li>
                    <li><a class="hover:text-paper hover:underline" href="mailto:{{ config('ambition.contact.support_email') }}">{{ config('ambition.contact.support_email') }}</a></li>
                </ul>
            </div>
        </div>
        <div class="border-t border-paper/15">
            <p class="mx-auto max-w-7xl px-4 py-5 text-sm text-paper/70">&copy; {{ date('Y') }} AmbitionHost. Prices shown in your selected currency. <x-tax-note class="font-semibold text-paper/90" /></p>
        </div>
    </footer>
</body>
</html>
