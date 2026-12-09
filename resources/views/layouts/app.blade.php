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
    $icons = [
        'unlimited' => 'M12 12c-2-2.7-3.5-4-5.5-4a4 4 0 0 0 0 8c2 0 3.5-1.3 5.5-4Zm0 0c2 2.7 3.5 4 5.5 4a4 4 0 0 0 0-8c-2 0-3.5 1.3-5.5 4Z',
        'shared' => 'M4 5h16v6H4zM4 13h16v6H4zM8 8h.01M8 16h.01',
        'wordpress' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18ZM5 9l4 10 3-8 3 8 4-10',
        'reseller' => 'M16 19v-1a4 4 0 0 0-8 0v1M12 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM20 19v-1a3 3 0 0 0-2-2.8M4 19v-1a3 3 0 0 1 2-2.8',
        'cloud' => 'M7 18a4 4 0 0 1-.6-8A6 6 0 0 1 18 9a4.5 4.5 0 0 1-.5 9H7Z',
        'vps' => 'M4 5h16v14H4zM8 10l3 2-3 2M13 15h3',
        'vps-managed' => 'M4 5h16v14H4zM9 12l2 2 4-4',
        'agent' => 'M12 8V4H8M6 8h12v12H6zM2 14h2M20 14h2M15 13v2M9 13v2',
        'agency' => 'M4 8h16v11H4zM9 8V5h6v3',
        'workspace' => 'M4 6h16v12H4zM4 7l8 6 8-6M15 17l2 2 3-4',
        'email' => 'M4 6h16v12H4zM4 7l8 6 8-6',
    ];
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

            {{-- Primary nav, in this order: Domains, Hosting, VPS, AI Hosting, Email (one line from xl up). --}}
            <nav aria-label="Primary" class="hidden xl:block">
                <ul class="flex items-center gap-0.5 whitespace-nowrap text-base font-semibold text-ink">
                    <li data-menu-item>
                        <button type="button" data-menu-trigger aria-expanded="false" aria-controls="menu-domains"
                                class="flex items-center gap-1 whitespace-nowrap rounded-md px-2.5 py-2 hover:bg-ice aria-expanded:text-cobalt 2xl:px-3">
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
                                    <li><a href="{{ route('offers') }}" class="group block rounded-lg p-4 hover:bg-ice">
                                        <span class="font-display text-base font-semibold text-ink group-hover:text-cobalt">Domain offers</span>
                                        <span class="mt-1 block text-sm font-normal text-ink-soft">.in and bulk .com deals through our sales team.</span>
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
                    @include('layouts.partials.menu-panels', ['keys' => ['hosting', 'cloud']])
                    <li>
                        <a href="{{ route('hosting.ai') }}" @class(['flex items-center gap-2 whitespace-nowrap rounded-md px-2.5 py-2 hover:bg-ice 2xl:px-3', 'text-cobalt' => request()->routeIs('hosting.ai')])>
                            AI Hosting <span class="rounded bg-emerald-tint px-1.5 py-0.5 text-[0.75rem] font-bold text-emerald-strong">New</span>
                        </a>
                    </li>
                    @include('layouts.partials.menu-panels', ['keys' => ['security']])
                </ul>
            </nav>

            {{-- Utility cluster: currency switcher, cart, client login. --}}
            <div class="ml-auto flex shrink-0 items-center gap-2 whitespace-nowrap sm:gap-3">
                <x-currency-switcher class="max-sm:hidden" />
                <a href="{{ route('cart.index') }}" class="relative inline-flex items-center gap-2 rounded-[var(--radius-control)] border border-line-strong bg-paper px-3 py-2 text-sm font-semibold text-ink hover:border-cobalt hover:text-cobalt" aria-label="Cart, {{ $cartCount }} items">
                    <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6"/><circle cx="10" cy="20.5" r="1.2"/><circle cx="17" cy="20.5" r="1.2"/></svg>
                    <span class="max-sm:sr-only">Cart</span>
                    <span data-cart-count class="rounded-full bg-cobalt px-1.5 text-xs font-bold text-paper" @if (! $cartCount) hidden @endif>{{ $cartCount }}</span>
                </a>
                <a href="{{ $clientArea }}" class="btn-primary py-2 text-sm max-sm:hidden">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                    {{ auth()->check() ? 'Client area' : 'Client Login' }}
                </a>
                <button type="button" data-drawer-toggle aria-expanded="false" aria-controls="mobile-drawer" class="rounded-md border border-line p-2 text-ink xl:hidden" aria-label="Open menu">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
            </div>
        </div>

        {{-- Mobile drawer --}}
        <div id="mobile-drawer" class="max-h-[calc(100dvh-64px)] overflow-y-auto border-t border-line bg-paper px-4 pb-8 pt-4 xl:hidden" hidden>
            <x-currency-switcher class="sm:hidden" />
            <p class="mt-6 text-sm font-semibold text-ink-soft">Domains</p>
            <ul class="mt-2 divide-y divide-line border-y border-line">
                <li><a href="{{ route('domains.index') }}" class="block py-3 font-semibold text-ink">Domain search</a></li>
                <li><a href="{{ route('domains.transfer') }}" class="block py-3 font-semibold text-ink">Domain transfer</a></li>
                <li><a href="{{ route('offers') }}" class="block py-3 font-semibold text-ink">Domain offers</a></li>
            </ul>
            @foreach (['hosting', 'cloud', 'ai', 'security'] as $key)
                @if ($key === 'ai')
                    <ul class="mt-6 divide-y divide-line border-y border-line">
                        <li><a href="{{ route('hosting.ai') }}" class="flex items-center gap-2 py-3 font-semibold text-ink">AI Hosting <span class="rounded bg-emerald-tint px-1.5 py-0.5 text-[0.75rem] font-bold text-emerald-strong">New</span></a></li>
                    </ul>
                    @continue
                @endif
                <p class="mt-6 text-sm font-semibold text-ink-soft">{{ $menu[$key]['label'] }}</p>
                <ul class="mt-2 divide-y divide-line border-y border-line">
                    @foreach ($menu[$key]['groups'] as $group)
                        @php $item = $productLink($group); @endphp
                        <li><a href="{{ $item['url'] }}" class="flex items-center justify-between py-3 font-semibold text-ink">{{ $item['name'] }}
                            @if ($item['slug'])<span class="text-sm font-medium text-ink-soft">from <x-price :plan="$item['slug']" class="text-ink" />{{ $item['unit'] }}</span>@endif
                        </a></li>
                    @endforeach
                </ul>
            @endforeach
            <ul class="mt-6 divide-y divide-line border-y border-line">
                <li><a href="{{ route('sales') }}" class="block py-3 font-semibold text-ink">Contact sales</a></li>
            </ul>
            <a href="{{ $clientArea }}" class="btn-primary mt-6 w-full">{{ auth()->check() ? 'Client area' : 'Client Login' }}</a>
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

            <div class="mt-14 grid gap-12 lg:grid-cols-[1.4fr_2.6fr]">
                <div class="max-w-sm">
                    <a href="{{ route('home') }}" aria-label="{{ config('ambition.brand') }} home"><x-logo /></a>
                    <p class="mt-4">{{ config('ambition.tagline') }}</p>
                    <x-status-indicator class="mt-6" />
                    <p class="mt-8 text-sm font-semibold text-ink">We accept</p>
                    <x-payment-badges class="mt-3" />
                </div>

                @php
                    $footerLinks = [
                        ['Hosting', 'server', collect(['shared', 'unlimited', 'wordpress', 'cloud', 'vps', 'vps-managed', 'agent'])
                            ->map(fn ($g) => [$pricing->group($g)['name'], $pricing->groupUrl($g)])->push(['AI Hosting', route('hosting.ai')])->all()],
                        ['Domains & Email', 'globe', [
                            ['Domain search', route('domains.index')], ['Domain pricing', route('domains.index').'#pricing'],
                            ['Domain transfer', route('domains.transfer')], ['Domain offers', route('offers')],
                            ['Business Email', route('email')], ['Business Gmail', route('email.workspace')],
                        ]],
                        ['Company', 'building-2', [
                            ['About us', route('about')], ['Contact', route('contact')], ['Sales team', route('sales')],
                            ['Service status', route('status')], [auth()->check() ? 'Client area' : 'Client login', $clientArea],
                        ]],
                        ['Legal', 'scale', [
                            ['Terms of service', route('legal.terms')], ['Privacy policy', route('legal.privacy')],
                            ['Refund policy', route('legal.refund')], ['Acceptable use', route('legal.aup')],
                        ]],
                    ];
                @endphp
                <div class="grid grid-cols-2 gap-x-8 gap-y-10 sm:grid-cols-4">
                    @foreach ($footerLinks as [$heading, $icon, $links])
                        <nav aria-label="{{ $heading }}">
                            <p class="flex items-center gap-2 whitespace-nowrap font-display font-semibold text-ink">
                                <span class="grid size-7 place-items-center rounded-lg bg-paper text-cobalt"><x-lucide :name="$icon" class="size-4" /></span>{{ $heading }}
                            </p>
                            <ul class="mt-4 space-y-3 text-[0.9375rem] text-ink-strong">
                                @foreach ($links as [$label, $url])
                                    <li><a class="hover:text-cobalt hover:underline" href="{{ $url }}">{{ $label }}</a></li>
                                @endforeach
                            </ul>
                        </nav>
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
