{{--
    Client portal shell (UI kit, same family as the admin shell but lighter): sidebar that collapses to an icon rail on lg and
    is an off-canvas sheet below lg, top bar (global search, currency, cart, support PIN, notifications, "Order new service"),
    x-ui.toaster for session messages.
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
        'transfers' => \App\Models\ServiceTransfer::open()->where('to_user_id', $user->id)->count(),
    ];
    $nav = [
        ['dashboard', 'Dashboard overview', 'layout-dashboard', 'dashboard', null],
        ['dashboard.services', 'My services', 'server', 'dashboard.services*', null],
        ['dashboard.domains', 'My domains', 'globe', 'dashboard.domains*', null],
        ['dashboard.vps', 'My VPS', 'cloud', ['dashboard.vps*', 'dashboard.servers*'], null],
        ['dashboard.invoices', 'Billing', 'receipt-indian-rupee', 'dashboard.invoices*', 'invoices'],
        ['dashboard.quotes', 'Quotes', 'file-text', 'dashboard.quotes*', null],
        ['dashboard.wallet', 'Wallet', 'wallet', 'dashboard.wallet*', null],
        ['dashboard.transfers', 'Transfers', 'arrow-right-left', 'dashboard.transfers*', 'transfers'],
        ['dashboard.tickets', 'Support tickets', 'life-buoy', 'dashboard.tickets*', 'tickets'],
        ['dashboard.mcp', 'AI assistants', 'bot', 'dashboard.mcp*', null],
        ['dashboard.security', 'Security & 2FA', 'shield-check', 'dashboard.security*', null],
        ['dashboard.account', 'Account profile', 'user-round', 'dashboard.account*', null],
    ];
@endphp
<!DOCTYPE html>
<html lang="en-IN" data-currency="{{ $currency ?? '' }}">
<head>
    @include('layouts.partials.head', ['title' => $title ?? 'Client area', 'noindex' => true])
    <script>try { if (localStorage.getItem('ah_sidebar') === 'collapsed') document.documentElement.setAttribute('data-sidebar-collapsed', ''); } catch (e) {}</script>
</head>
<body class="portal-glow min-h-screen bg-cloud font-sans text-ink-soft print:bg-paper">
    @include('partials.impersonation-bar')
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-md focus:bg-cobalt focus:px-4 focus:py-2 focus:text-paper">Skip to content</a>

    {{-- ============================== SIDEBAR (icon rail on lg, sheet below lg) ============================== --}}
    <div data-sidebar-overlay class="sb-overlay print:hidden" aria-hidden="true"></div>
    <aside id="client-sidebar" data-sidebar aria-label="Client area navigation" class="sb print:hidden">
        <div class="sb-head">
            <a href="{{ route('home') }}" class="sb-hide min-w-0 flex-1 px-1.5" aria-label="{{ config('ambition.brand') }} home"><x-logo /></a>
            <a href="{{ route('dashboard') }}" class="hidden size-9 place-items-center rounded-lg bg-cobalt-tint text-cobalt [[data-sidebar-collapsed]_&]:lg:grid" aria-label="Dashboard overview"><x-lucide name="layout-dashboard" class="size-4.5" /></a>
            <button type="button" data-sidebar-close class="grid size-8 place-items-center rounded-md text-ink-soft hover:bg-cloud hover:text-ink lg:hidden" aria-label="Close menu"><x-lucide name="x" class="size-4.5" /></button>
        </div>
        <nav aria-label="Client area" class="sb-nav">
            <p class="sb-group">My account</p>
            <ul class="grid gap-0.5">
                @foreach ($nav as [$route, $label, $icon, $pattern, $badge])
                    <li>
                        <a href="{{ route($route) }}" class="sb-link" title="{{ $label }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>
                            <x-lucide :name="$icon" /><span class="sb-text">{{ $label }}</span>
                            @if ($badge && $badges[$badge] > 0)<span class="sb-badge" aria-label="{{ $badges[$badge] }} need attention">{{ $badges[$badge] }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($user->isStaff() && Route::has('admin.dashboard'))
                <p class="sb-group">Staff</p>
                <a href="{{ route('admin.dashboard') }}" class="sb-link" title="Admin area"><x-lucide name="settings" /><span class="sb-text">Admin area</span></a>
            @endif
        </nav>
        <div class="sb-foot grid gap-1">
            <div class="flex items-center gap-2.5 rounded-lg px-1.5 py-1.5" title="{{ $user->name }}">
                <x-ui.avatar :name="$user->name" variant="soft" size="sm" class="size-8" />
                <span class="sb-text grid leading-tight">
                    <span class="truncate text-sm font-semibold text-ink">{{ $user->name }}</span>
                    <span class="truncate text-xs">{{ $user->email }}</span>
                    @if ($user->clientLabel())<span class="truncate text-xs">{{ $user->clientLabel() }}</span>@endif
                </span>
            </div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="sb-link w-full" title="Log out"><x-lucide name="log-out" /><span class="sb-text text-left">Log out</span></button></form>
            <button type="button" data-sidebar-toggle aria-controls="client-sidebar" class="sb-link w-full max-lg:hidden" title="Collapse or expand the sidebar"><x-lucide name="panel-left" /><span class="sb-text text-left">Collapse sidebar</span></button>
        </div>
    </aside>

    <div class="sb-main print:pl-0">
        {{-- ============================== TOP BAR ============================== --}}
        <header class="topbar print:hidden">
            <button type="button" data-sidebar-open class="icon-btn size-9 lg:hidden" aria-controls="client-sidebar" aria-expanded="false" aria-label="Open menu"><x-lucide name="menu" class="size-4.5" /></button>
            <a href="{{ route('dashboard') }}" class="shrink-0 lg:hidden" aria-label="Dashboard overview"><x-logo class="[&_[data-wordmark]]:max-sm:hidden" /></a>

            <form role="search" method="GET" action="{{ route('dashboard.search') }}" class="relative min-w-0 flex-1 max-sm:hidden lg:max-w-xl">
                <label for="global-search" class="sr-only">Search your account</label>
                <x-lucide name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-soft" />
                <input id="global-search" type="search" name="q" value="{{ request()->routeIs('dashboard.search') ? \App\Support\ClientSearch::term(request()->query('q')) : '' }}" maxlength="80"
                       placeholder="Search services, domains, invoices, tickets" autocomplete="off" data-command-search
                       class="h-9.5 w-full rounded-lg border border-input bg-ice/60 pl-9 pr-12 text-sm text-ink shadow-xs transition-[color,box-shadow,border-color,background-color] placeholder:text-ink-soft/80 hover:bg-paper focus-visible:border-ring focus-visible:bg-paper focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/25">
                <x-ui.kbd class="absolute right-2.5 top-1/2 -translate-y-1/2 max-lg:hidden">/</x-ui.kbd>
            </form>

            <div class="ml-auto flex shrink-0 items-center gap-1.5">
                <a href="{{ route('dashboard.search') }}" class="icon-btn size-9 sm:hidden" aria-label="Search"><x-lucide name="search" class="size-4.5" /></a>
                <x-currency-switcher class="max-md:hidden" />
                <a href="{{ route('cart.index') }}" class="icon-btn size-9" aria-label="Cart, {{ $cartCount }} {{ \Illuminate\Support\Str::plural('item', $cartCount) }}">
                    <x-lucide name="shopping-cart" class="size-4.5" />
                    @if ($cartCount)<span class="count-badge" aria-hidden="true">{{ $cartCount }}</span>@endif
                </a>
                @if ($user->support_pin)
                    <button type="button" popovertarget="client-pin" class="icon-btn size-9" aria-label="Client ID and support PIN"><x-lucide name="key-round" class="size-4.5" /></button>
                @endif
                <button type="button" popovertarget="client-notifications" class="icon-btn size-9" aria-label="Notifications, {{ $alerts->count() }}">
                    <x-lucide name="bell" class="size-4.5" />
                    @if ($alerts->isNotEmpty())<span class="count-badge" aria-hidden="true">{{ $alerts->count() }}</span>@endif
                </button>
                <x-ui.button :href="route('dashboard.order')" variant="primary" icon="plus" class="max-sm:size-9 max-sm:px-0"><span class="max-sm:sr-only">Order new service</span></x-ui.button>
            </div>
        </header>

        @if ($user->support_pin)
            <div id="client-pin" popover class="dropdown" aria-label="Client ID and support PIN">
                <div class="px-2.5 py-2">
                    <p class="font-display text-base font-semibold text-ink">{{ $user->clientLabel() ?? $user->name }}</p>
                    <p class="mt-2 text-sm">Support PIN</p>
                    <p class="price font-display text-2xl font-bold tracking-widest text-ink">{{ $user->support_pin }}</p>
                    <p class="mt-2 text-sm">Tell this PIN to our team on call or WhatsApp so we can verify you.</p>
                    <button type="button" data-dialog-open="regen-pin" class="mt-2 inline-block text-sm font-semibold text-cobalt hover:underline">Regenerate PIN</button>
                </div>
            </div>
        @endif

        {{-- Opened from the key menu above on every page, and from the button on the account page. --}}
        <x-ui.dialog.confirm id="regen-pin" :title="$user->support_pin ? 'Create a new support PIN?' : 'Create a support PIN?'" :action="route('dashboard.account.pin')"
                             :variant="$user->support_pin ? 'destructive' : 'primary'" icon="refresh-cw" :confirm="$user->support_pin ? 'Regenerate PIN' : 'Create PIN'">
            @if ($user->support_pin)The old PIN stops working straight away. Use the new one the next time you call or message us.@else We'll create a PIN you can quote on call or WhatsApp so our team can verify you.@endif
        </x-ui.dialog.confirm>

        <div id="client-notifications" popover class="dropdown" aria-label="Notifications">
            <p class="px-2.5 pb-2 pt-1.5 font-display text-base font-semibold text-ink">Notifications</p>
            @forelse ($alerts as $alert)
                <a href="{{ $alert['url'] }}" class="flex items-start gap-3 rounded-lg px-2.5 py-2 text-sm hover:bg-cloud">
                    <span @class(['mt-0.5 grid size-7 shrink-0 place-items-center rounded-full',
                        'bg-danger-tint text-danger' => $alert['tone'] === 'bad',
                        'bg-amber-tint text-amber-strong' => $alert['tone'] === 'warn',
                        'bg-cobalt-tint text-cobalt' => in_array($alert['tone'], ['info', 'good'], true)])><x-lucide :name="$alert['icon']" class="size-4" /></span>
                    <span class="text-ink-strong">{{ $alert['text'] }}</span>
                </a>
            @empty
                <p class="flex items-center gap-2 px-2.5 py-3 text-sm"><x-lucide name="circle-check" class="size-4.5 text-emerald" />You're all caught up.</p>
            @endforelse
        </div>

        <main id="main" class="overflow-x-clip px-4 py-8 lg:px-8 print:p-0">
            <div class="mx-auto max-w-6xl">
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
    <x-ui.toaster />
    @stack('scripts')
</body>
</html>
