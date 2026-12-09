{{--
    Client portal shell: fixed left sidebar + top bar (global search, currency, cart, notifications, "Order new service").
    Child views: @extends('layouts.client', ['title' => '…']) and @section('client'). Private: noindex, auth-only routes.
    Without JS everything works: the notifications dropdown and the modals use the native `popover` attribute.
--}}
@php
    $user = auth()->user();
    $cartCount = app(\App\Services\Cart\Cart::class)->count();
    $alerts = app(\App\Services\Client\Notifications::class)->for($user);
    $badges = [
        'invoices' => $user->invoices()->billable()->where('status', 'unpaid')->count(),
        'tickets' => $user->tickets()->where('status', 'answered')->count(),
    ];
    $nav = [
        ['dashboard', 'Dashboard overview', 'layout-dashboard', 'dashboard', null],
        ['dashboard.services', 'My services', 'server', 'dashboard.services*', null],
        ['dashboard.domains', 'My domains', 'globe', 'dashboard.domains*', null],
        ['dashboard.vps', 'VPS & cloud servers', 'cloud', 'dashboard.vps*', null],
        ['dashboard.invoices', 'Billing & GST invoices', 'receipt-indian-rupee', 'dashboard.invoices*', 'invoices'],
        ['dashboard.wallet', 'Wallet', 'wallet', 'dashboard.wallet*', null],
        ['dashboard.tickets', 'Support tickets', 'life-buoy', 'dashboard.tickets*', 'tickets'],
        ['dashboard.security', 'Security & 2FA', 'shield-check', 'dashboard.security*', null],
        ['dashboard.account', 'Account profile', 'user-round', 'dashboard.account*', null],
    ];
    $initials = collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
@endphp
<!DOCTYPE html>
<html lang="en-IN" data-currency="{{ $currency ?? '' }}">
<head>
    @include('layouts.partials.head', ['title' => $title ?? 'Client area', 'noindex' => true])
</head>
<body class="min-h-screen bg-cloud font-sans text-ink-soft print:bg-paper">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-md focus:bg-cobalt focus:px-4 focus:py-2 focus:text-paper">Skip to content</a>

    {{-- ============================== SIDEBAR (lg and up) ============================== --}}
    <aside class="fixed inset-y-0 left-0 z-40 hidden w-64 flex-col border-r border-line-sky bg-paper lg:flex print:hidden">
        <div class="flex h-16 shrink-0 items-center border-b border-line-sky px-5">
            <a href="{{ route('home') }}" aria-label="{{ config('ambition.brand') }} home"><x-logo /></a>
        </div>
        <nav aria-label="Client area" class="flex-1 overflow-y-auto px-3 py-5">
            <ul class="space-y-1">
                @foreach ($nav as [$route, $label, $icon, $pattern, $badge])
                    <li>
                        <a href="{{ route($route) }}" class="side-link" @if (request()->routeIs($pattern)) aria-current="page" @endif>
                            <x-lucide :name="$icon" class="size-4.5" />{{ $label }}
                            @if ($badge && $badges[$badge] > 0)<span class="count-badge" aria-label="{{ $badges[$badge] }} need attention">{{ $badges[$badge] }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($user->isStaff() && Route::has('admin.dashboard'))
                <p class="mt-6 border-t border-line-sky pt-4"><a href="{{ route('admin.dashboard') }}" class="side-link"><x-lucide name="settings" class="size-4.5" />Admin area</a></p>
            @endif
        </nav>
        <div class="border-t border-line-sky p-3">
            <div class="flex items-center gap-3 px-2 py-2">
                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-cobalt-tint text-sm font-bold text-cobalt" aria-hidden="true">{{ $initials }}</span>
                <span class="min-w-0">
                    <span class="block truncate text-sm font-semibold text-ink">{{ $user->name }}</span>
                    <span class="block truncate text-xs">{{ $user->email }}</span>
                    @if ($user->clientLabel())<span class="block truncate text-xs">{{ $user->clientLabel() }}</span>@endif
                </span>
            </div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="side-link w-full"><x-lucide name="log-out" class="size-4.5" />Log out</button></form>
        </div>
    </aside>

    <div class="lg:pl-64 print:pl-0">
        {{-- ============================== TOP BAR ============================== --}}
        <header class="glass sticky top-0 z-30 print:hidden">
            <div class="flex h-16 items-center gap-2 px-4 sm:gap-3 lg:px-8">
                <a href="{{ route('dashboard') }}" class="shrink-0 lg:hidden" aria-label="Dashboard overview"><x-logo class="[&_span:last-child]:max-sm:hidden" /></a>

                <form role="search" method="GET" action="{{ route('dashboard.search') }}" class="relative min-w-0 flex-1 max-sm:hidden lg:max-w-xl">
                    <label for="global-search" class="sr-only">Search your account</label>
                    <x-lucide name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4.5 -translate-y-1/2 text-ink-soft" />
                    <input id="global-search" type="search" name="q" value="{{ request()->routeIs('dashboard.search') ? request('q') : '' }}" maxlength="80"
                           placeholder="Search services, domains, invoices, tickets" autocomplete="off"
                           class="w-full rounded-[var(--radius-control)] border border-line-strong bg-paper py-2.5 pl-10 pr-3 text-sm text-ink placeholder:text-ink-soft/70 focus:border-indigo focus:outline-none">
                </form>

                <div class="ml-auto flex shrink-0 items-center gap-2">
                    <a href="{{ route('dashboard.search') }}" class="icon-btn sm:hidden" aria-label="Search"><x-lucide name="search" class="size-4.5" /></a>
                    <x-currency-switcher class="max-md:hidden" />
                    <a href="{{ route('cart.index') }}" class="icon-btn" aria-label="Cart, {{ $cartCount }} {{ \Illuminate\Support\Str::plural('item', $cartCount) }}">
                        <x-lucide name="shopping-cart" class="size-4.5" />
                        @if ($cartCount)<span class="count-badge" aria-hidden="true">{{ $cartCount }}</span>@endif
                    </a>
                    @if ($user->support_pin)
                        <button type="button" popovertarget="client-pin" class="icon-btn" aria-label="Client ID and support PIN"><x-lucide name="key-round" class="size-4.5" /></button>
                    @endif
                    <button type="button" popovertarget="client-notifications" class="icon-btn" aria-label="Notifications, {{ $alerts->count() }}">
                        <x-lucide name="bell" class="size-4.5" />
                        @if ($alerts->isNotEmpty())<span class="count-badge" aria-hidden="true">{{ $alerts->count() }}</span>@endif
                    </button>
                    <a href="{{ route('dashboard.order') }}" class="btn-primary px-3 py-2.5 text-sm sm:px-4"><x-lucide name="plus" class="size-4" /><span class="max-sm:sr-only">Order new service</span></a>
                </div>
            </div>

            {{-- Section links below lg (the sidebar takes over from lg). --}}
            <nav aria-label="Client area" class="border-t border-line-sky lg:hidden">
                <ul class="flex gap-1 overflow-x-auto px-4 py-2">
                    @foreach ($nav as [$route, $label, $icon, $pattern, $badge])
                        <li><a href="{{ route($route) }}" class="side-link whitespace-nowrap py-2" @if (request()->routeIs($pattern)) aria-current="page" @endif><x-lucide :name="$icon" class="size-4" />{{ $label }}</a></li>
                    @endforeach
                    <li><form method="POST" action="{{ route('logout') }}">@csrf<button class="side-link whitespace-nowrap py-2"><x-lucide name="log-out" class="size-4" />Log out</button></form></li>
                </ul>
            </nav>
        </header>

        @if ($user->support_pin)
            <div id="client-pin" popover class="dropdown" aria-label="Client ID and support PIN">
                <div class="px-3 py-2">
                    <p class="font-display text-base font-semibold text-ink">{{ $user->clientLabel() ?? $user->name }}</p>
                    <p class="mt-2 text-sm">Support PIN</p>
                    <p class="price font-display text-2xl font-bold tracking-widest text-ink">{{ $user->support_pin }}</p>
                    <p class="mt-2 text-sm">Tell this PIN to our team on call or WhatsApp so we can verify you.</p>
                    <a href="{{ route('dashboard.account') }}#support-pin" class="mt-2 inline-block text-sm font-semibold text-cobalt hover:underline">Regenerate PIN</a>
                </div>
            </div>
        @endif

        <div id="client-notifications" popover class="dropdown" aria-label="Notifications">
            <p class="px-3 pb-2 pt-2 font-display text-base font-semibold text-ink">Notifications</p>
            @forelse ($alerts as $alert)
                <a href="{{ $alert['url'] }}" class="flex items-start gap-3 rounded-[var(--radius-control)] px-3 py-2.5 text-sm hover:bg-cloud">
                    <span @class(['mt-0.5 grid size-7 shrink-0 place-items-center rounded-full',
                        'bg-danger-tint text-danger' => $alert['tone'] === 'bad',
                        'bg-amber-tint text-amber-strong' => $alert['tone'] === 'warn',
                        'bg-cobalt-tint text-cobalt' => in_array($alert['tone'], ['info', 'good'], true)])><x-lucide :name="$alert['icon']" class="size-4" /></span>
                    <span class="text-ink-strong">{{ $alert['text'] }}</span>
                </a>
            @empty
                <p class="flex items-center gap-2 px-3 py-3 text-sm"><x-lucide name="circle-check" class="size-4.5 text-emerald" />You're all caught up.</p>
            @endforelse
        </div>

        <main id="main" class="px-4 py-8 lg:px-8 print:p-0">
            <div class="mx-auto max-w-6xl">
                <x-flash class="mb-6 print:hidden" />
                @yield('client')
            </div>
        </main>

        <footer class="border-t border-line-sky px-4 py-6 text-sm lg:px-8 print:hidden">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3">
                <p>&copy; {{ now()->year }} {{ config('ambition.legal_name') ?: config('ambition.brand') }}.</p>
                <ul class="flex flex-wrap gap-x-5 gap-y-2 font-semibold text-ink-strong">
                    <li><a href="{{ route('status') }}" class="hover:text-cobalt">Service status</a></li>
                    <li><a href="{{ route('contact') }}" class="hover:text-cobalt">Contact</a></li>
                    <li><a href="{{ route('legal.terms') }}" class="hover:text-cobalt">Terms</a></li>
                    <li><a href="{{ route('legal.privacy') }}" class="hover:text-cobalt">Privacy</a></li>
                </ul>
            </div>
        </footer>
    </div>
    @stack('scripts')
</body>
</html>
