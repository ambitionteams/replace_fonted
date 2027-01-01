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
        'cloud' => ['label' => 'VPS', 'groups' => ['vps', 'vps-managed', 'rdp', 'residential', 'agent']],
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
<body data-clean-url class="min-h-screen bg-paper font-sans text-ink-soft">
    @include('partials.impersonation-bar')
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-md focus:bg-cobalt focus:px-4 focus:py-2 focus:text-paper">Skip to content</a>

    {{-- ============================== UTILITY BAR (offer, like the live site) ============================== --}}
    @php
        $offerBar = config('ambition.offer_bar');
        $domainOffers = config('ambition_pricing.domain_offers', []);
        $comBest = collect($domainOffers['com_bulk'] ?? [])->min(fn ($tier) => $tier[1]);
    @endphp
    @if (! empty($offerBar['text']) && $comBest && ! empty($domainOffers['in_first_year']))
        <a href="{{ route('offers') }}" class="grad-move group relative block px-4 py-2 text-center text-sm font-medium text-paper print:hidden">
            <span aria-hidden="true">🚀</span>
            {{-- Offer prices follow the currency switcher (converted from the INR offer in config). --}}
            @php
                $offerPrice = function (float $inr) use ($pricing) {
                    $amounts = $pricing->convertedAmounts($inr);

                    return '<span class="price" data-amounts=\''.e(json_encode($amounts)).'\'>'.e($pricing->format($amounts[$pricing->currency()] ?? $inr)).'</span>';
                };
            @endphp
            {!! strtr(e($offerBar['text']), [':com' => $offerPrice((float) $comBest), ':in' => $offerPrice((float) $domainOffers['in_first_year'])]) !!}
            <span class="ml-2 inline-flex items-center gap-1 rounded-full bg-paper px-2.5 py-0.5 text-xs font-bold text-cobalt transition-transform group-hover:translate-x-0.5">{{ $offerBar['cta'] }}<x-lucide name="arrow-right" class="size-3.5" /></span>
        </a>
    @endif

    {{-- ============================== HEADER ============================== --}}
    <header class="glass sticky top-0 z-50 print:hidden">
        <div class="relative mx-auto flex max-w-7xl flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 md:pb-1.5 xl:flex-nowrap xl:gap-6 xl:py-3">
            <a href="{{ route('home') }}" aria-label="{{ config('ambition.brand') }} home" class="shrink-0"><x-logo /></a>

            {{-- Primary nav, like the live site: Domains, Hosting, VPS, AI VPS, Email, Super Intelligence. Inline from xl up, its own row under the logo from md to xl, and on phones only in the menu drawer (owner, 2026-12-12). Agency is in the footer. --}}
            <nav aria-label="Primary" class="order-last max-md:hidden -mx-2 w-[calc(100%+1rem)] overflow-x-auto lg:overflow-visible xl:order-none xl:mx-0 xl:w-auto">
                <ul class="flex items-center justify-between gap-0 whitespace-nowrap sm:gap-0.5 text-[15px] font-semibold text-ink max-[400px]:text-sm sm:justify-center sm:text-base xl:justify-start">
                    <li data-menu-item>
                        <button type="button" data-menu-trigger aria-expanded="false" aria-controls="menu-domains"
                                class="flex h-9.5 items-center gap-0.5 whitespace-nowrap rounded-lg px-[0.3rem] transition-colors min-[400px]:px-2 sm:px-2.5 hover:bg-cloud hover:text-cobalt aria-expanded:bg-cloud aria-expanded:text-cobalt 2xl:px-3">
                            Domains <x-icon.chevron class="size-4 text-ink-soft max-[400px]:size-3.5" />
                        </button>
                        <div id="menu-domains" data-menu-panel>
                            <div class="mx-auto grid max-w-3xl overflow-hidden max-lg:max-h-[calc(100dvh-8rem)] max-lg:overflow-y-auto md:grid-cols-[1fr_1fr] rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-mock)]">
                                <ul class="space-y-1 p-3">
                                    <li><a href="{{ route('domains.index') }}" class="group block rounded-lg p-3.5 transition-colors hover:bg-cloud">
                                        <span class="font-display text-base font-semibold text-ink group-hover:text-cobalt">Search for a domain</span>
                                        <span class="mt-1 block text-sm font-normal text-ink-soft">Check availability across .in, .com, .co.in and more.</span>
                                    </a></li>
                                    <li><a href="{{ route('domains.transfer') }}" class="group block rounded-lg p-3.5 transition-colors hover:bg-cloud">
                                        <span class="font-display text-base font-semibold text-ink group-hover:text-cobalt">Transfer a domain</span>
                                        <span class="mt-1 block text-sm font-normal text-ink-soft">Move it here with zero downtime. One year added.</span>
                                    </a></li>
                                    <li><a href="{{ route('domains.pricing') }}" class="group block rounded-lg p-3.5 transition-colors hover:bg-cloud">
                                        <span class="font-display text-base font-semibold text-ink group-hover:text-cobalt">Domain pricing</span>
                                        <span class="mt-1 block text-sm font-normal text-ink-soft">Registration, renewal and transfer prices for every extension.</span>
                                    </a></li>
                                    <li><a href="{{ route('offers') }}" class="group block rounded-lg p-3.5 transition-colors hover:bg-cloud">
                                        <span class="font-display text-base font-semibold text-ink group-hover:text-cobalt">Domain offers</span>
                                        <span class="mt-1 block text-sm font-normal text-ink-soft">.in and bulk .com deals through our sales team.</span>
                                    </a></li>
                                </ul>
                                <div class="border-line-sky bg-cloud p-6 max-md:border-t md:border-l">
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
                        <a href="{{ route('hosting.agent') }}" @class(['flex h-9.5 items-center gap-2 whitespace-nowrap rounded-lg px-[0.3rem] transition-colors min-[400px]:px-2 sm:px-2.5 hover:bg-cloud hover:text-cobalt 2xl:px-3', 'text-cobalt' => request()->routeIs('hosting.agent')]) @if (request()->routeIs('hosting.agent')) aria-current="page" @endif>
                            AI VPS
                        </a>
                    </li>
                    @include('layouts.partials.menu-panels', ['keys' => ['security']])
                    <li>
                        <a href="{{ route('super-intelligence') }}" @class(['flex h-9.5 items-center whitespace-nowrap rounded-lg px-[0.3rem] transition-colors min-[400px]:px-2 sm:px-2.5 hover:bg-cloud hover:text-cobalt 2xl:px-3', 'text-cobalt' => request()->routeIs('super-intelligence')]) @if (request()->routeIs('super-intelligence')) aria-current="page" @endif>
                            Super Intelligence
                        </a>
                    </li>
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
                <x-ui.button :href="$clientArea" variant="primary" icon="circle-user-round" class="max-sm:hidden">{{ auth()->check() ? 'Client area' : 'Login' }}</x-ui.button>
                <button type="button" data-drawer-toggle aria-expanded="false" aria-controls="mobile-drawer" class="icon-btn size-9.5 lg:hidden aria-expanded:border-cobalt aria-expanded:text-cobalt" aria-label="Open menu">
                    <x-lucide name="menu" class="size-5" />
                </button>
            </div>
        </div>

        {{-- Mobile drawer: on phones the whole menu lives here, in the header's order (Domains, Hosting, VPS, AI VPS, Email), as an accordion. --}}
        <div id="mobile-drawer" class="max-h-[calc(100dvh-4.5rem)] overflow-y-auto overscroll-contain border-t border-line-sky bg-paper px-4 pb-8 pt-3 md:max-h-[calc(100dvh-7.5rem)] lg:hidden" hidden>
            <nav aria-label="Menu">
                <ul class="divide-y divide-line-sky">
                    <li>
                        <details class="drawer-section group" name="drawer-menu">
                            <summary class="flex min-h-13 cursor-pointer list-none items-center justify-between gap-3 py-2 font-display text-lg font-semibold text-ink [&::-webkit-details-marker]:hidden">
                                <span class="flex items-center gap-3"><span class="grid size-9 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide name="globe" class="size-4.5" /></span>Domains</span>
                                <x-icon.chevron class="size-5 text-ink-soft transition-transform group-open:rotate-180" />
                            </summary>
                            <ul class="grid gap-0.5 pb-3 pl-12">
                                <li><a href="{{ route('domains.index') }}" class="flex min-h-11 items-center rounded-lg px-2.5 font-semibold text-ink-strong hover:bg-cloud hover:text-cobalt">Search for a domain</a></li>
                                <li><a href="{{ route('domains.transfer') }}" class="flex min-h-11 items-center rounded-lg px-2.5 font-semibold text-ink-strong hover:bg-cloud hover:text-cobalt">Transfer a domain</a></li>
                                <li><a href="{{ route('domains.pricing') }}" class="flex min-h-11 items-center rounded-lg px-2.5 font-semibold text-ink-strong hover:bg-cloud hover:text-cobalt">Domain pricing</a></li>
                                <li><a href="{{ route('offers') }}" class="flex min-h-11 items-center rounded-lg px-2.5 font-semibold text-ink-strong hover:bg-cloud hover:text-cobalt">Domain offers</a></li>
                            </ul>
                        </details>
                    </li>
                    @foreach (['hosting' => 'server', 'cloud' => 'cpu', 'ai' => 'bot', 'security' => 'mail'] as $key => $sectionIcon)
                        <li>
                            @if ($key === 'ai')
                                <a href="{{ route('hosting.agent') }}" class="flex min-h-13 items-center gap-3 py-2 font-display text-lg font-semibold text-ink hover:text-cobalt" @if (request()->routeIs('hosting.agent')) aria-current="page" @endif>
                                    <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$sectionIcon" class="size-4.5" /></span>AI VPS
                                </a>
                                @continue
                            @endif
                            <details class="drawer-section group" name="drawer-menu">
                                <summary class="flex min-h-13 cursor-pointer list-none items-center justify-between gap-3 py-2 font-display text-lg font-semibold text-ink [&::-webkit-details-marker]:hidden">
                                    <span class="flex items-center gap-3"><span class="grid size-9 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$sectionIcon" class="size-4.5" /></span>{{ $menu[$key]['label'] }}</span>
                                    <x-icon.chevron class="size-5 text-ink-soft transition-transform group-open:rotate-180" />
                                </summary>
                                <ul class="grid gap-0.5 pb-3 pl-12">
                                    @foreach ($menu[$key]['groups'] as $group)
                                        @php $item = $productLink($group); @endphp
                                        <li><a href="{{ $item['url'] }}" class="flex min-h-11 flex-wrap items-center justify-between gap-x-3 rounded-lg px-2.5 py-2 font-semibold text-ink-strong hover:bg-cloud hover:text-cobalt">
                                            <span class="flex items-center gap-2"><x-lucide :name="$icons[$group] ?? 'server'" class="size-4 text-cobalt" />{{ $item['name'] }}</span>
                                            @if ($item['slug'])<span class="text-sm font-medium text-ink-soft">from <x-price :plan="$item['slug']" class="text-ink" />{{ $item['unit'] }}</span>@endif
                                        </a></li>
                                    @endforeach
                                </ul>
                            </details>
                        </li>
                    @endforeach
                    <li>
                        <a href="{{ route('super-intelligence') }}" class="flex min-h-13 items-center gap-3 py-2 font-display text-lg font-semibold text-ink hover:text-cobalt" @if (request()->routeIs('super-intelligence')) aria-current="page" @endif>
                            <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide name="sparkles" class="size-4.5" /></span>Super Intelligence
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('sales') }}" class="flex min-h-13 items-center gap-3 py-2 font-display text-lg font-semibold text-ink hover:text-cobalt">
                            <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide name="headset" class="size-4.5" /></span>Contact sales
                        </a>
                    </li>
                </ul>
            </nav>
            <div class="mt-4 border-t border-line-sky pt-5 sm:hidden">
                <x-currency-switcher align="left" class="w-fit" />
            </div>
            <a href="{{ $clientArea }}" class="btn-primary mt-4 w-full py-3">{{ auth()->check() ? 'Client area' : 'Login' }}</a>
        </div>
    </header>

    <main id="main">
        @yield('content')
    </main>

    {{-- ============================== FOOTER ============================== --}}
    @php
        $c = config('ambition.contact');
        $brandName = (string) config('ambition.brand');
        $footerLinks = [
            ['Hosting', 'server', 'var(--color-cobalt)', collect(['shared', 'unlimited', 'wordpress', 'cloud', 'agency', 'vps', 'vps-managed', 'rdp', 'residential', 'agent'])
                ->map(fn ($g) => [$pricing->group($g)['name'], $pricing->groupUrl($g)])->all()],
            ['Domains & Email', 'globe', 'var(--color-violet)', [
                ['Domain search', route('domains.index')], ['Domain pricing', route('domains.pricing')],
                ['Domain transfer', route('domains.transfer')], ['Domain offers', route('offers')],
                ['Business Email', route('email')], ['Business Gmail', route('email.workspace')],
            ]],
            ['Company', 'building-2', 'var(--color-emerald-strong)', [
                ['About us', route('about')], ['Contact', route('contact')], ['Help docs', route('docs')], ['AI assistants (MCP)', route('mcp.page')], ['Sales team', route('sales')],
                ['Submit a ticket', route('dashboard.tickets.create')], ['Service status', route('status')], [auth()->check() ? 'Client area' : 'Client login', $clientArea],
            ]],
            ['Legal', 'scale', 'var(--color-rose)', [
                ['Terms of service', route('legal.terms')], ['Privacy policy', route('legal.privacy')],
                ['Refund policy', route('legal.refund')], ['Acceptable use', route('legal.aup')],
            ]],
        ];
    @endphp
    <footer class="mt-0 border-t border-line-sky bg-sky bg-linear-to-b from-cloud-deep to-sky text-ink-soft print:hidden">
        <div class="h-1 bg-linear-to-r from-cobalt via-violet to-rose" aria-hidden="true"></div>
        <div class="mx-auto max-w-7xl px-4 pt-10">
            {{-- Help strip: one white panel, three ways to reach a person. --}}
            <div class="grid overflow-hidden rounded-2xl border border-paper bg-paper shadow-[var(--shadow-card)] lg:grid-cols-[auto_1fr]">
                <div class="flex items-center gap-3 bg-linear-to-r from-cobalt to-indigo px-6 py-5 text-paper">
                    <x-lucide name="headset" class="size-6" />
                    <p class="leading-tight"><span class="block font-display text-lg font-semibold">Talk to a real person</span><span class="block text-sm text-paper/90">{{ $c['languages'] }}, tickets 24/7</span></p>
                </div>
                <ul class="grid gap-px bg-line-sky sm:grid-cols-2" role="list" aria-label="Get help">
                    @foreach (array_filter([
                        $c['sales_whatsapp'] ? ['messages-square', 'var(--color-emerald-strong)', 'Sales WhatsApp', 'Chat with sales on WhatsApp', \App\Support\Phone::whatsapp($c['sales_whatsapp'], 'Hello Sales Team,')] : ['message-circle', 'var(--color-emerald-strong)', 'Talk to sales', 'Plans and offers', route('sales')],
                        $c['whatsapp'] ? ['message-circle', 'var(--color-cyan)', 'Support WhatsApp', 'Chat with support on WhatsApp', \App\Support\Phone::whatsapp($c['whatsapp'], 'Hello Support Team,')] : null,
                        ['ticket', 'var(--color-cobalt)', 'Support ticket, 24/7', auth()->check() ? 'Open a new ticket' : 'Sign in and open a ticket', route('dashboard.tickets.create')],
                        ['mail', 'var(--color-violet)', 'Email us', $c['support_email'], 'mailto:'.$c['support_email']],
                    ]) as [$icon, $colour, $title, $text, $url])
                        <li class="bg-paper" style="--tile: {{ $colour }}">
                            <a href="{{ $url }}" @if (str_starts_with($url, 'https://wa.me/')) target="_blank" rel="noopener" @endif class="group flex h-full items-center gap-3 px-5 py-4 transition-colors hover:bg-cloud">
                                <span class="tile-chip size-9" aria-hidden="true"><x-lucide :name="$icon" class="size-4.5" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-ink group-hover:text-cobalt">{{ $title }}</span>
                                    <span class="block text-sm [overflow-wrap:anywhere]">{{ $text }}</span>
                                </span>
                                <x-lucide name="arrow-up-right" class="size-4 text-ink-soft transition-transform group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-cobalt" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="mt-12 grid gap-10 lg:grid-cols-[1.3fr_2.7fr]">
                <div class="max-w-sm">
                    <a href="{{ route('home') }}" aria-label="{{ $brandName }} home"><x-logo /></a>
                    <p class="mt-4 text-[0.9375rem] leading-relaxed">{{ config('ambition.tagline') }}</p>
                    <x-status-indicator class="mt-5" />
                </div>

                <div class="grid grid-cols-2 gap-x-8 gap-y-10 sm:grid-cols-4">
                    @foreach ($footerLinks as [$heading, $icon, $colour, $links])
                        <nav aria-label="{{ $heading }}" style="--tile: {{ $colour }}">
                            <p class="flex items-center gap-2 font-display sm:whitespace-nowrap font-semibold text-ink">
                                <span class="tile-chip size-7 rounded-md" aria-hidden="true"><x-lucide :name="$icon" class="size-3.5" /></span>{{ $heading }}
                            </p>
                            <ul class="mt-4 space-y-2.5 text-[0.9375rem] text-ink-strong">
                                @foreach ($links as [$label, $url])
                                    <li><a class="inline-block transition-[color,transform] hover:translate-x-0.5 hover:text-cobalt" href="{{ $url }}">{{ $label }}</a></li>
                                @endforeach
                            </ul>
                        </nav>
                    @endforeach
                </div>
            </div>

            <div class="mt-12 flex flex-col gap-3 border-t border-paper/80 py-6 text-sm text-ink-strong md:flex-row md:items-center md:justify-between">
                <p>&copy; {{ date('Y') }} {{ $brandName }}. All rights reserved. <span class="text-ink-soft max-sm:hidden" aria-hidden="true">|</span> <span class="max-sm:block">{{ config('ambition.footer_note') }}</span></p>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2"><span>We Accept:</span><x-payment-logos /></div>
            </div>
        </div>
    </footer>
    <x-cookie-bar />
</body>
</html>
