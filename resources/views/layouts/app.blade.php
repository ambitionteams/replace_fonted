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
        'hosting' => ['label' => 'Hosting', 'groups' => ['shared', 'unlimited', 'wordpress', 'cloud']],
        'cloud' => ['label' => 'VPS', 'groups' => ['vps', 'vps-managed', 'agent']],
        'security' => ['label' => 'Email', 'groups' => ['email', 'workspace']],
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
    $icons = config('ambition.group_icons', []); // Lucide names per product group
    $clientArea = auth()->check() ? route('dashboard') : route('login');
@endphp
<!DOCTYPE html>
<html lang="en-IN" data-currency="{{ $currency ?? '' }}">
<head>
    @include('layouts.partials.head')
</head>
<body class="min-h-screen bg-paper font-sans text-ink-soft">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-md focus:bg-cobalt focus:px-4 focus:py-2 focus:text-paper">Skip to content</a>

    {{-- ============================== HEADER ============================== --}}
    <header class="glass sticky top-0 z-50 print:hidden">
        <div class="relative mx-auto flex max-w-7xl items-center gap-4 px-4 py-3 xl:gap-6">
            <a href="{{ route('home') }}" aria-label="{{ config('ambition.brand') }} home" class="shrink-0"><x-logo /></a>

            {{-- Primary nav, in this order: Domains, Hosting, VPS (incl. AI Agent VPS), Agency, Email (one line from xl up). AI Hosting is in the footer. --}}
            <nav aria-label="Primary" class="hidden xl:block">
                <ul class="flex items-center gap-0.5 whitespace-nowrap text-base font-semibold text-ink">
                    <li data-menu-item>
                        <button type="button" data-menu-trigger aria-expanded="false" aria-controls="menu-domains"
                                class="flex h-9.5 items-center gap-1 whitespace-nowrap rounded-lg px-2.5 transition-colors hover:bg-cloud hover:text-cobalt aria-expanded:bg-cloud aria-expanded:text-cobalt 2xl:px-3">
                            Domains <x-icon.chevron class="size-4 text-ink-soft" />
                        </button>
                        <div id="menu-domains" data-menu-panel>
                            <div class="mx-auto grid max-w-3xl grid-cols-[1fr_1fr] overflow-hidden rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-mock)]">
                                <ul class="space-y-1 p-3">
                                    <li><a href="{{ route('domains.index') }}" class="group block rounded-lg p-3.5 transition-colors hover:bg-cloud">
                                        <span class="font-display text-base font-semibold text-ink group-hover:text-cobalt">Search for a domain</span>
                                        <span class="mt-1 block text-sm font-normal text-ink-soft">Check availability across .in, .com, .co.in and more.</span>
                                    </a></li>
                                    <li><a href="{{ route('domains.transfer') }}" class="group block rounded-lg p-3.5 transition-colors hover:bg-cloud">
                                        <span class="font-display text-base font-semibold text-ink group-hover:text-cobalt">Transfer a domain</span>
                                        <span class="mt-1 block text-sm font-normal text-ink-soft">Move it here with zero downtime. One year added.</span>
                                    </a></li>
                                    <li><a href="{{ route('domains.index') }}#pricing" class="group block rounded-lg p-3.5 transition-colors hover:bg-cloud">
                                        <span class="font-display text-base font-semibold text-ink group-hover:text-cobalt">Domain pricing</span>
                                        <span class="mt-1 block text-sm font-normal text-ink-soft">Registration, renewal and transfer prices for every extension.</span>
                                    </a></li>
                                    <li><a href="{{ route('offers') }}" class="group block rounded-lg p-3.5 transition-colors hover:bg-cloud">
                                        <span class="font-display text-base font-semibold text-ink group-hover:text-cobalt">Domain offers</span>
                                        <span class="mt-1 block text-sm font-normal text-ink-soft">.in and bulk .com deals through our sales team.</span>
                                    </a></li>
                                </ul>
                                <div class="border-l border-line-sky bg-cloud p-6">
                                    <p class="text-sm font-semibold text-ink">Popular extensions</p>
                                    <ul class="mt-3 divide-y divide-line-sky text-sm font-normal">
                                        @foreach (array_slice($pricing->tlds(featuredOnly: true), 0, 5) as $tld)
                                            <li class="flex justify-between py-2"><span class="font-semibold text-ink">.{{ $tld['tld'] }}</span><span><x-tld-price :tld="$tld['tld']" class="font-semibold text-ink" />/yr</span></li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </li>
                    @include('layouts.partials.menu-panels', ['keys' => ['hosting', 'cloud']])
                    <li>
                        <a href="{{ route('hosting.agency') }}" @class(['flex h-9.5 items-center gap-2 whitespace-nowrap rounded-lg px-2.5 transition-colors hover:bg-cloud hover:text-cobalt 2xl:px-3', 'text-cobalt' => request()->routeIs('hosting.agency')]) @if (request()->routeIs('hosting.agency')) aria-current="page" @endif>
                            Agency
                        </a>
                    </li>
                    @include('layouts.partials.menu-panels', ['keys' => ['security']])
                </ul>
            </nav>

            {{-- Utility cluster: currency switcher, cart, client login. --}}
            <div class="ml-auto flex shrink-0 items-center gap-2 whitespace-nowrap sm:gap-3">
                <x-currency-switcher class="max-sm:hidden" />
                <a href="{{ route('cart.index') }}" class="relative inline-flex h-9.5 items-center gap-2 rounded-lg border border-line-strong bg-paper px-3 text-sm font-semibold text-ink shadow-xs transition-colors hover:border-cobalt/60 hover:bg-cobalt-tint/50 hover:text-cobalt" aria-label="Cart, {{ $cartCount }} items">
                    <x-lucide name="shopping-cart" class="size-4.5" />
                    <span class="max-sm:sr-only">Cart</span>
                    <span data-cart-count class="inline-grid h-5 min-w-5 place-items-center rounded-full bg-cobalt px-1.5 text-xs font-bold text-paper" @if (! $cartCount) hidden @endif>{{ $cartCount }}</span>
                </a>
                <x-ui.button :href="$clientArea" variant="primary" icon="circle-user-round" class="max-sm:hidden">{{ auth()->check() ? 'Client area' : 'Client Login' }}</x-ui.button>
                <button type="button" data-drawer-toggle aria-expanded="false" aria-controls="mobile-drawer" class="icon-btn size-9.5 xl:hidden aria-expanded:border-cobalt aria-expanded:text-cobalt" aria-label="Open menu">
                    <x-lucide name="menu" class="size-5" />
                </button>
            </div>
        </div>

        {{-- Mobile drawer --}}
        <div id="mobile-drawer" class="max-h-[calc(100dvh-64px)] overflow-y-auto border-t border-line-sky bg-paper px-4 pb-8 pt-4 xl:hidden" hidden>
            <x-currency-switcher class="sm:hidden" />
            <p class="sb-group mt-6">Domains</p>
            <ul class="grid gap-0.5">
                <li><a href="{{ route('domains.index') }}" class="flex h-11 items-center rounded-lg px-2.5 font-semibold text-ink hover:bg-cloud hover:text-cobalt">Domain search</a></li>
                <li><a href="{{ route('domains.transfer') }}" class="flex h-11 items-center rounded-lg px-2.5 font-semibold text-ink hover:bg-cloud hover:text-cobalt">Domain transfer</a></li>
                <li><a href="{{ route('offers') }}" class="flex h-11 items-center rounded-lg px-2.5 font-semibold text-ink hover:bg-cloud hover:text-cobalt">Domain offers</a></li>
            </ul>
            @foreach (['hosting', 'cloud', 'ai', 'security'] as $key)
                @if ($key === 'ai')
                    <ul class="mt-4 grid gap-0.5 border-t border-line-sky pt-4">
                        <li><a href="{{ route('hosting.agency') }}" class="flex h-11 items-center gap-2 rounded-lg px-2.5 font-semibold text-ink hover:bg-cloud hover:text-cobalt"><span class="grid size-8 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide name="briefcase" class="size-4" /></span>Agency</a></li>
                    </ul>
                    @continue
                @endif
                <p class="sb-group mt-6">{{ $menu[$key]['label'] }}</p>
                <ul class="grid gap-0.5">
                    @foreach ($menu[$key]['groups'] as $group)
                        @php $item = $productLink($group); @endphp
                        <li><a href="{{ $item['url'] }}" class="flex min-h-11 items-center justify-between gap-3 rounded-lg px-2.5 py-2 font-semibold text-ink hover:bg-cloud hover:text-cobalt"><span class="flex items-center gap-2.5"><span class="grid size-8 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icons[$group] ?? 'server'" class="size-4" /></span>{{ $item['name'] }}</span>
                            @if ($item['slug'])<span class="text-sm font-medium text-ink-soft">from <x-price :plan="$item['slug']" class="text-ink" />{{ $item['unit'] }}</span>@endif
                        </a></li>
                    @endforeach
                </ul>
            @endforeach
            <ul class="mt-4 grid gap-0.5 border-t border-line-sky pt-4">
                <li><a href="{{ route('sales') }}" class="flex h-11 items-center rounded-lg px-2.5 font-semibold text-ink hover:bg-cloud hover:text-cobalt">Contact sales</a></li>
            </ul>
            <a href="{{ $clientArea }}" class="btn-primary mt-6 w-full py-2.5">{{ auth()->check() ? 'Client area' : 'Client Login' }}</a>
        </div>
    </header>

    <main id="main">
        @yield('content')
    </main>

    {{-- ============================== FOOTER ============================== --}}
    <footer class="mt-0 border-t border-line-sky bg-sky text-ink-soft print:hidden">
        <div class="h-1 bg-linear-to-r from-cobalt via-indigo to-violet" aria-hidden="true"></div>
        <div class="mx-auto max-w-7xl px-4 pt-12">
            {{-- Help strip: the three ways to reach a person. --}}
            @php $c = config('ambition.contact'); @endphp
            <ul class="grid grid-cols-1 gap-4 md:grid-cols-3" role="list" aria-label="Get help">
                @foreach ([
                    ['message-circle', 'bg-emerald-tint text-emerald-strong', 'Talk to sales', 'Plans, custom servers and offers', route('sales'), 'Contact sales'],
                    ['life-buoy', 'bg-cobalt-tint text-cobalt', 'Support, 24/7', 'Tickets answered day and night', auth()->check() ? route('dashboard.tickets') : route('contact'), auth()->check() ? 'Open a ticket' : 'Get support'],
                    ['mail', 'bg-violet-tint text-violet', 'Email us', $c['support_email'], 'mailto:'.$c['support_email'], 'Write to support'],
                ] as [$icon, $chip, $title, $text, $url, $cta])
                    <li>
                        <a href="{{ $url }}" class="group flex h-full items-center gap-4 rounded-[var(--radius-panel)] border border-paper bg-paper p-5 shadow-[var(--shadow-card)] transition-colors hover:border-cobalt">
                            <span class="grid size-11 shrink-0 place-items-center rounded-xl {{ $chip }}"><x-lucide :name="$icon" class="size-5" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold text-ink">{{ $title }}</span>
                                <span class="block text-sm [overflow-wrap:anywhere]">{{ $text }}</span>
                            </span>
                            <span class="grid size-9 shrink-0 place-items-center rounded-full border border-line-sky text-cobalt transition-colors group-hover:border-cobalt group-hover:bg-cobalt-tint"><span class="sr-only">{{ $cta }}</span><x-lucide name="arrow-right" class="size-4" /></span>
                        </a>
                    </li>
                @endforeach
            </ul>

            <div class="mt-14 grid gap-12 lg:grid-cols-[minmax(0,19rem)_minmax(0,1fr)] lg:gap-14">
                <div class="max-w-sm">
                    <a href="{{ route('home') }}" aria-label="{{ config('ambition.brand') }} home"><x-logo /></a>
                    <p class="mt-4">{{ config('ambition.tagline') }}</p>
                    <x-status-indicator class="mt-6" />
                    <p class="mt-8 text-sm font-semibold text-ink">We accept</p>
                    <x-payment-badges class="mt-3" />
                </div>

                @php
                    // Five balanced columns; a column may hold two short sections (VPS + Email). Product names/URLs come from PricingService.
                    $groupLinks = fn (array $groups) => collect($groups)->filter(fn ($g) => $pricing->group($g))
                        ->map(fn ($g) => [$pricing->group($g)['name'], $pricing->groupUrl($g)])->values()->all();
                    $footerColumns = [
                        [['Hosting', 'server', [...$groupLinks(['shared', 'unlimited', 'wordpress', 'cloud', 'agency']), ['AI Hosting', route('hosting.ai')]]]],
                        [['VPS', 'cpu', $groupLinks(['vps', 'vps-managed', 'agent'])], ['Email', 'mail', $groupLinks(['email', 'workspace'])]],
                        [['Domains', 'globe', [
                            ['Domain search', route('domains.index')], ['Domain pricing', route('domains.index').'#pricing'],
                            ['Domain transfer', route('domains.transfer')], ['Domain offers', route('offers')],
                        ]]],
                        [['Company', 'building-2', [
                            ['About us', route('about')], ['Contact', route('contact')], ['Sales team', route('sales')],
                            ['Service status', route('status')], [auth()->check() ? 'Client area' : 'Client login', $clientArea],
                        ]]],
                        [['Legal', 'scale', [
                            ['Terms of service', route('legal.terms')], ['Privacy policy', route('legal.privacy')],
                            ['Refund policy', route('legal.refund')], ['Acceptable use', route('legal.aup')],
                        ]]],
                    ];
                @endphp
                <div class="grid grid-cols-2 gap-x-6 gap-y-10 sm:grid-cols-3 xl:grid-cols-5">
                    @foreach ($footerColumns as $sections)
                        <div class="grid content-start gap-8">
                            @foreach ($sections as [$heading, $icon, $links])
                                <nav aria-label="{{ $heading }}">
                                    <p class="flex items-center gap-2 whitespace-nowrap font-display font-semibold text-ink">
                                        <span class="grid size-7 place-items-center rounded-lg bg-paper text-cobalt"><x-lucide :name="$icon" class="size-4" /></span>{{ $heading }}
                                    </p>
                                    <ul class="mt-4 space-y-2.5 text-[0.9375rem] text-ink-strong">
                                        @foreach ($links as [$label, $url])
                                            <li><a class="rounded-sm hover:text-cobalt hover:underline" href="{{ $url }}">{{ $label }}</a></li>
                                        @endforeach
                                    </ul>
                                </nav>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="mt-14 flex flex-col gap-3 border-t border-paper py-6 text-sm text-ink-strong sm:flex-row sm:items-center sm:justify-between">
                <p>&copy; {{ date('Y') }} {{ config('ambition.legal_name') }}. @if (config('ambition.gstin'))GSTIN {{ config('ambition.gstin') }}.@endif</p>
                <p>Prices in {{ implode(' or ', array_keys($pricing->currencies())) }}. <x-tax-note class="font-semibold text-ink" /></p>
            </div>
        </div>
    </footer>
</body>
</html>
