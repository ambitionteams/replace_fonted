{{--
    Master layout: sticky glass mega-menu header + enterprise footer.
    RULE (zero broken links): every href is route('...') for a route that exists in routes/web.php.
    Menu content is built from PricingService groups + config/ambition.php, never hardcoded prices.
--}}
@php
    /** @var \App\Services\Pricing\PricingService $pricing */
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $cartCount = app(\App\Services\Cart\Cart::class)->count();
    $products = config('ambition.products');

    // Mega-menu: panel => product groups (URLs from PricingService::groupUrl(), config: ambition_pricing.groups.*.route).
    $menu = [
        'hosting' => ['label' => 'Hosting', 'groups' => ['shared', 'wordpress', 'reseller']],
        'cloud' => ['label' => 'Cloud & VPS', 'groups' => ['cloud', 'vps']],
        'security' => ['label' => 'Email & Security', 'groups' => ['email', 'ssl']],
    ];
    $productLink = function (string $group) use ($pricing, $products) {
        $slug = $pricing->cheapestPlan($group);
        return [
            'url' => $pricing->groupUrl($group),
            'name' => $pricing->group($group)['name'],
            'desc' => $products[$group]['menu'] ?? '',
            'slug' => $slug,
            'unit' => ($pricing->group($group)['per'] ?? 'month') === 'year' ? '/yr' : '/mo',
            'active' => request()->routeIs($pricing->group($group)['route'] ?? ''),
        ];
    };
    $icons = [
        'shared' => 'M4 5h16v6H4zM4 13h16v6H4zM8 8h.01M8 16h.01',
        'wordpress' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18ZM5 9l4 10 3-8 3 8 4-10',
        'reseller' => 'M16 19v-1a4 4 0 0 0-8 0v1M12 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM20 19v-1a3 3 0 0 0-2-2.8M4 19v-1a3 3 0 0 1 2-2.8',
        'cloud' => 'M7 18a4 4 0 0 1-.6-8A6 6 0 0 1 18 9a4.5 4.5 0 0 1-.5 9H7Z',
        'vps' => 'M4 5h16v14H4zM8 10l3 2-3 2M13 15h3',
        'email' => 'M4 6h16v12H4zM4 7l8 6 8-6',
        'ssl' => 'M6 11h12v9H6zM9 11V8a3 3 0 0 1 6 0v3',
    ];
    $clientArea = auth()->check() ? route('dashboard') : route('login');
@endphp
<!DOCTYPE html>
<html lang="en-IN" data-currency="{{ $currency ?? '' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        $seoTitle = (isset($title) ? $title.' | ' : '').config('ambition.brand');
        $seoDescription = $description ?? config('ambition.seo.description');
        $seoImage = asset($ogImage ?? config('ambition.seo.og_image'));
        $canonical = $canonical ?? url()->current();
    @endphp
    <title>{{ $seoTitle }}</title>
    <meta name="description" content="{{ $seoDescription }}">
    <link rel="canonical" href="{{ $canonical }}">
    @if (! empty($noindex))<meta name="robots" content="noindex">@endif
    <meta name="theme-color" content="#ffffff">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('ambition.brand') }}">
    <meta property="og:locale" content="en_IN">
    <meta property="og:title" content="{{ $seoTitle }}">
    <meta property="og:description" content="{{ $seoDescription }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="{{ $seoImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seoTitle }}">
    <meta name="twitter:description" content="{{ $seoDescription }}">
    <meta name="twitter:image" content="{{ $seoImage }}">
    @if (config('ambition.seo.twitter'))<meta name="twitter:site" content="{{ config('ambition.seo.twitter') }}">@endif
    <script type="application/ld+json">{!! json_encode(array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        'name' => config('ambition.brand'),
        'legalName' => config('ambition.legal_name'),
        'url' => route('home'),
        'logo' => asset('images/logo.png'),
        'email' => config('ambition.contact.support_email'),
        'telephone' => config('ambition.contact.phone') ?: null,
        'taxID' => config('ambition.gstin') ?: null,
        'address' => ['@type' => 'PostalAddress', 'addressCountry' => 'IN', 'streetAddress' => config('ambition.address')],
        'contactPoint' => [
            ['@type' => 'ContactPoint', 'contactType' => 'sales', 'email' => config('ambition.contact.sales_email'), 'areaServed' => 'IN', 'availableLanguage' => ['en', 'hi']],
            ['@type' => 'ContactPoint', 'contactType' => 'technical support', 'email' => config('ambition.contact.support_email'), 'areaServed' => 'IN', 'availableLanguage' => ['en', 'hi'], 'hoursAvailable' => 'Mo-Su 00:00-23:59'],
        ],
        'sameAs' => config('ambition.seo.same_as') ?: null,
    ]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @stack('schema')
    <x-pricing-boot />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="min-h-screen bg-paper font-sans text-ink-soft">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-md focus:bg-cobalt focus:px-4 focus:py-2 focus:text-paper">Skip to content</a>

    {{-- ============================== HEADER ============================== --}}
    <header class="glass sticky top-0 z-50 print:hidden">
        <div class="relative mx-auto flex max-w-7xl items-center gap-4 px-4 py-3 lg:gap-8">
            <a href="{{ route('home') }}" aria-label="{{ config('ambition.brand') }} home" class="shrink-0"><x-logo /></a>

            <nav aria-label="Primary" class="hidden lg:block">
                <ul class="flex items-center gap-1 text-[15px] font-semibold text-ink">
                    @foreach ($menu as $key => $section)
                        <li data-menu-item>
                            <button type="button" data-menu-trigger aria-expanded="false" aria-controls="menu-{{ $key }}"
                                    class="flex items-center gap-1 rounded-md px-3 py-2 hover:bg-ice aria-expanded:text-cobalt">
                                {{ $section['label'] }} <x-icon.chevron class="size-4 text-ink-soft" />
                            </button>
                            <div id="menu-{{ $key }}" data-menu-panel>
                                <div class="mx-auto grid max-w-3xl grid-cols-[1fr_16rem] overflow-hidden rounded-[var(--radius-panel)] border border-line bg-paper shadow-[0_24px_64px_-24px_rgb(15_23_42/0.35)]">
                                    <ul class="space-y-1 p-3">
                                        @foreach ($section['groups'] as $group)
                                            @php $item = $productLink($group); @endphp
                                            <li>
                                                <a href="{{ $item['url'] }}" class="group flex items-start gap-4 rounded-lg p-4 hover:bg-ice">
                                                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt group-hover:bg-cobalt group-hover:text-paper">
                                                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icons[$group] ?? '' }}"/></svg>
                                                    </span>
                                                    <span class="min-w-0 flex-1">
                                                        <span class="flex items-baseline justify-between gap-3">
                                                            <span class="font-display text-base font-semibold text-ink group-hover:text-cobalt">{{ $item['name'] }}</span>
                                                            @if ($item['slug'])
                                                                <span class="shrink-0 text-sm font-medium text-ink-soft">from <x-price :plan="$item['slug']" class="font-bold text-ink" />{{ $item['unit'] }}</span>
                                                            @endif
                                                        </span>
                                                        <span class="mt-0.5 block text-sm font-normal text-ink-soft">{{ $item['desc'] }}</span>
                                                    </span>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                    <div class="flex flex-col justify-between gap-6 border-l border-line-sky bg-cloud p-6 text-sm font-normal">
                                        <div>
                                            <p class="font-display text-base font-semibold text-ink">Not sure which plan fits?</p>
                                            <p class="mt-2">Tell us about your site and traffic. An engineer replies within one working day.</p>
                                        </div>
                                        <a href="{{ route('contact') }}" class="btn-soft py-2 text-sm">Talk to sales</a>
                                    </div>
                                </div>
                            </div>
                        </li>
                    @endforeach
                    <li>
                        <a href="{{ route('hosting.ai') }}" @class(['flex items-center gap-2 rounded-md px-3 py-2 hover:bg-ice', 'text-cobalt' => request()->routeIs('hosting.ai')])>
                            AI Hosting <span class="rounded bg-emerald-tint px-1.5 py-0.5 text-[11px] font-bold text-emerald-strong">New</span>
                        </a>
                    </li>
                    <li data-menu-item>
                        <button type="button" data-menu-trigger aria-expanded="false" aria-controls="menu-domains"
                                class="flex items-center gap-1 rounded-md px-3 py-2 hover:bg-ice aria-expanded:text-cobalt">
                            Domains <x-icon.chevron class="size-4 text-ink-soft" />
                        </button>
                        <div id="menu-domains" data-menu-panel>
                            <div class="mx-auto grid max-w-3xl grid-cols-[1fr_1fr] overflow-hidden rounded-[var(--radius-panel)] border border-line bg-paper shadow-[0_24px_64px_-24px_rgb(15_23_42/0.35)]">
                                <ul class="space-y-1 p-3">
                                    <li><a href="{{ route('domains.index') }}" class="group block rounded-lg p-4 hover:bg-ice">
                                        <span class="font-display text-base font-semibold text-ink group-hover:text-cobalt">Search for a domain</span>
                                        <span class="mt-1 block text-sm font-normal text-ink-soft">Check availability across .in, .com, .co.in and more.</span>
                                    </a></li>
                                    <li><a href="{{ route('domains.transfer') }}" class="group block rounded-lg p-4 hover:bg-ice">
                                        <span class="font-display text-base font-semibold text-ink group-hover:text-cobalt">Transfer a domain</span>
                                        <span class="mt-1 block text-sm font-normal text-ink-soft">Move it here with zero downtime. One year added.</span>
                                    </a></li>
                                    <li><a href="{{ route('domains.index') }}#pricing" class="group block rounded-lg p-4 hover:bg-ice">
                                        <span class="font-display text-base font-semibold text-ink group-hover:text-cobalt">Domain pricing</span>
                                        <span class="mt-1 block text-sm font-normal text-ink-soft">Registration, renewal and transfer prices for every extension.</span>
                                    </a></li>
                                </ul>
                                <div class="border-l border-line bg-ice p-6">
                                    <p class="text-sm font-semibold text-ink">Popular extensions</p>
                                    <ul class="mt-3 divide-y divide-line text-sm font-normal">
                                        @foreach (array_slice($pricing->tlds(featuredOnly: true), 0, 5) as $tld)
                                            <li class="flex justify-between py-2"><span class="font-semibold text-ink">.{{ $tld['tld'] }}</span><span><x-tld-price :tld="$tld['tld']" class="font-semibold text-ink" />/yr</span></li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </li>
                </ul>
            </nav>

            <div class="ml-auto flex items-center gap-2 sm:gap-3">
                <x-currency-switcher class="max-sm:hidden" />
                <a href="{{ $clientArea }}" class="btn-outline hidden py-2 text-sm md:inline-flex">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                    {{ auth()->check() ? 'Client area' : 'Client login' }}
                </a>
                <a href="{{ route('cart.index') }}" class="relative inline-flex items-center gap-2 rounded-[var(--radius-control)] border border-line-strong bg-paper px-3 py-2 text-sm font-semibold text-ink hover:border-cobalt hover:text-cobalt" aria-label="Cart, {{ $cartCount }} items">
                    <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6"/><circle cx="10" cy="20.5" r="1.2"/><circle cx="17" cy="20.5" r="1.2"/></svg>
                    <span class="max-sm:sr-only">Cart</span>
                    <span data-cart-count class="rounded-full bg-cobalt px-1.5 text-xs font-bold text-paper" @if (! $cartCount) hidden @endif>{{ $cartCount }}</span>
                </a>
                <button type="button" data-drawer-toggle aria-expanded="false" aria-controls="mobile-drawer" class="rounded-md border border-line p-2 text-ink lg:hidden" aria-label="Open menu">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
            </div>
        </div>

        {{-- Mobile drawer --}}
        <div id="mobile-drawer" class="max-h-[calc(100dvh-64px)] overflow-y-auto border-t border-line bg-paper px-4 pb-8 pt-4 lg:hidden" hidden>
            <x-currency-switcher class="sm:hidden" />
            @foreach ($menu as $section)
                <p class="mt-6 text-sm font-semibold text-ink-soft">{{ $section['label'] }}</p>
                <ul class="mt-2 divide-y divide-line border-y border-line">
                    @foreach ($section['groups'] as $group)
                        @php $item = $productLink($group); @endphp
                        <li><a href="{{ $item['url'] }}" class="flex items-center justify-between py-3 font-semibold text-ink">{{ $item['name'] }}
                            @if ($item['slug'])<span class="text-sm font-medium text-ink-soft">from <x-price :plan="$item['slug']" class="text-ink" />{{ $item['unit'] }}</span>@endif
                        </a></li>
                    @endforeach
                </ul>
            @endforeach
            <ul class="mt-6 divide-y divide-line border-y border-line">
                <li><a href="{{ route('hosting.ai') }}" class="flex items-center gap-2 py-3 font-semibold text-ink">AI Hosting <span class="rounded bg-emerald-tint px-1.5 py-0.5 text-[11px] font-bold text-emerald-strong">New</span></a></li>
                <li><a href="{{ route('domains.index') }}" class="block py-3 font-semibold text-ink">Domain search</a></li>
                <li><a href="{{ route('domains.transfer') }}" class="block py-3 font-semibold text-ink">Domain transfer</a></li>
                <li><a href="{{ route('contact') }}" class="block py-3 font-semibold text-ink">Contact sales</a></li>
            </ul>
            <a href="{{ $clientArea }}" class="btn-primary mt-6 w-full">{{ auth()->check() ? 'Client area' : 'Client login' }}</a>
        </div>
    </header>

    <main id="main">
        @yield('content')
    </main>

    {{-- ============================== FOOTER ============================== --}}
    <footer class="mt-0 border-t border-line bg-ice text-ink-soft print:hidden">
        <div class="mx-auto max-w-7xl px-4 pt-16">
            <div class="grid gap-12 lg:grid-cols-[1.4fr_2.6fr]">
                <div class="max-w-sm">
                    <a href="{{ route('home') }}" aria-label="{{ config('ambition.brand') }} home"><x-logo /></a>
                    <p class="mt-4">Web, cloud and AI hosting on LiteSpeed and NVMe servers in an {{ config('ambition.trust.datacenter') }}, with support from people who answer.</p>
                    <x-status-indicator class="mt-6" />
                    <p class="mt-8 text-sm font-semibold text-ink">We accept</p>
                    <x-payment-badges class="mt-3" />
                </div>

                <div class="grid grid-cols-2 gap-10 sm:grid-cols-4">
                    <nav aria-label="Hosting">
                        <p class="font-semibold text-ink">Hosting</p>
                        <ul class="mt-4 space-y-3 text-[15px] text-ink-strong">
                            @foreach (['shared', 'wordpress', 'cloud', 'vps', 'reseller'] as $group)
                                <li><a class="hover:text-cobalt hover:underline" href="{{ $pricing->groupUrl($group) }}">{{ $pricing->group($group)['name'] }}</a></li>
                            @endforeach
                            <li><a class="hover:text-cobalt hover:underline" href="{{ route('hosting.ai') }}">AI Hosting</a></li>
                        </ul>
                    </nav>
                    <nav aria-label="Domains and security">
                        <p class="font-semibold text-ink">Domains & Security</p>
                        <ul class="mt-4 space-y-3 text-[15px] text-ink-strong">
                            <li><a class="hover:text-cobalt hover:underline" href="{{ route('domains.index') }}">Domain search</a></li>
                            <li><a class="hover:text-cobalt hover:underline" href="{{ route('domains.index') }}#pricing">Domain pricing</a></li>
                            <li><a class="hover:text-cobalt hover:underline" href="{{ route('domains.transfer') }}">Domain transfer</a></li>
                            <li><a class="hover:text-cobalt hover:underline" href="{{ route('email') }}">Business Email</a></li>
                            <li><a class="hover:text-cobalt hover:underline" href="{{ route('ssl') }}">SSL Certificates</a></li>
                        </ul>
                    </nav>
                    <nav aria-label="Company">
                        <p class="font-semibold text-ink">Company</p>
                        <ul class="mt-4 space-y-3 text-[15px] text-ink-strong">
                            <li><a class="hover:text-cobalt hover:underline" href="{{ route('about') }}">About us</a></li>
                            <li><a class="hover:text-cobalt hover:underline" href="{{ route('contact') }}">Contact</a></li>
                            <li><a class="hover:text-cobalt hover:underline" href="{{ route('status') }}">Service status</a></li>
                            <li><a class="hover:text-cobalt hover:underline" href="{{ $clientArea }}">{{ auth()->check() ? 'Client area' : 'Client login' }}</a></li>
                        </ul>
                    </nav>
                    <nav aria-label="Legal">
                        <p class="font-semibold text-ink">Legal</p>
                        <ul class="mt-4 space-y-3 text-[15px] text-ink-strong">
                            <li><a class="hover:text-cobalt hover:underline" href="{{ route('legal.terms') }}">Terms of service</a></li>
                            <li><a class="hover:text-cobalt hover:underline" href="{{ route('legal.privacy') }}">Privacy policy</a></li>
                            <li><a class="hover:text-cobalt hover:underline" href="{{ route('legal.refund') }}">Refund policy</a></li>
                            <li><a class="hover:text-cobalt hover:underline" href="{{ route('legal.aup') }}">Acceptable use</a></li>
                        </ul>
                    </nav>
                </div>
            </div>

            <div class="mt-16 flex flex-col gap-3 border-t border-line py-6 text-sm sm:flex-row sm:items-center sm:justify-between">
                <p>&copy; {{ date('Y') }} {{ config('ambition.legal_name') }}. @if (config('ambition.gstin'))GSTIN {{ config('ambition.gstin') }}.@endif</p>
                <p>Prices in {{ implode(' or ', array_keys($pricing->currencies())) }}. <x-tax-note class="font-semibold text-ink" /></p>
            </div>
        </div>
    </footer>
</body>
</html>
