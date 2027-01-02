{{--
    Admin panel shell (standalone, no marketing header), shadcn "sidebar-07" on the UI kit: grouped sidebar that collapses to
    an icon rail on lg (saved per browser) and is an off-canvas sheet below lg; top bar with breadcrumb, command-style client
    search ("/" or Ctrl+K), notifications and the staff menu; x-ui.toaster for session messages. Child views: @extends('layouts.admin', ['title' => '…'])
    and @section('admin'). Items show only for staff whose role has the permission (item[4], any of; old role names still work) (EnsureStaff guards the routes as well).
    Dropdowns use the native `popover` attribute, so they work without JS; JS adds the mobile drawer and toast dismissal.
--}}
@php
    use Illuminate\Support\Facades\Route as Router;

    $staff = auth()->user();
    $notifications = app(\App\Services\Admin\StaffNotifications::class);
    $alerts = $notifications->for($staff);
    $badges = $notifications->badges($staff);
    $groups = [
        null => [
            ['admin.dashboard', 'Overview', 'layout-dashboard', 'admin.dashboard', [], null],
            ['admin.reports.sales', 'Sales report', 'chart-column', 'admin.reports.sales*', ['reports.view'], null],
            ['admin.reports.gst', 'GST computation for CA', 'table', 'admin.reports.gst*', ['invoices.manage'], null],
            ['admin.salutehost', 'SaluteHost reports', 'building-2', 'admin.salutehost*', ['admin'], null], // Administrators only
        ],
        'Clients & billing' => [
            ['admin.clients', 'Clients', 'users', 'admin.clients*', ['clients.view'], null],
            ['admin.orders', 'Orders', 'shopping-cart', 'admin.orders*', ['orders.view'], 'orders'],
            ['admin.services', 'Services', 'server', 'admin.services*', ['services.view'], null],
            ['admin.domains', 'Domains', 'globe', ['admin.domains', 'admin.domains.show'], ['domains.view'], null],
            ['admin.domains.mapping', 'Domain mapping', 'link-2', 'admin.domains.mapping*', ['domains.view'], null],
            ['admin.dns', 'DNS manager', 'network', 'admin.dns*', ['dns.view'], null],
            ['admin.invoices', 'Invoices', 'receipt-indian-rupee', 'admin.invoices*', ['invoices.view'], 'overdue'],
            ['admin.renewals', 'Renewals', 'calendar-clock', 'admin.renewals*', ['invoices.view'], null],
            ['admin.quotes', 'Quotes', 'file-text', 'admin.quotes*', ['quotes.view'], null],
            ['admin.wallet', 'Wallet', 'wallet', 'admin.wallet*', ['wallet.view'], null],
            ['admin.transactions', 'Transactions', 'arrow-left-right', 'admin.transactions', ['invoices.view'], null],
            ['admin.transactions.proofs', 'Payment proofs', 'link', 'admin.transactions.proofs', ['invoices.view'], null],
            ['admin.transfers', 'Transfers', 'arrow-right-left', 'admin.transfers*', ['clients.view'], 'transfers'],
            ['admin.coupons', 'Coupons', 'ticket-percent', 'admin.coupons*', ['coupons.view'], null],
        ],
        'Support' => [
            ['admin.tickets', 'Tickets', 'life-buoy', 'admin.tickets*', ['tickets.view'], 'tickets'],
        ],
        'Catalogue & servers' => [
            ['admin.pricing', 'Products & pricing', 'tags', 'admin.pricing*', ['pricing.view'], null],
            ['admin.servers', 'Servers', 'hard-drive', 'admin.servers*', ['servers.view'], null],
            ['admin.registrars', 'Registrars', 'globe-lock', 'admin.registrars*', ['registrars.view'], null],
            ['admin.vps-nodes', 'VPS nodes', 'cpu', 'admin.vps-nodes*', ['vps_nodes.view'], null],
        ],
        'Settings' => [
            ['admin.gateways', 'Payment gateways', 'credit-card', 'admin.gateways*', ['gateways.manage'], null],
            ['admin.email-templates', 'Email templates', 'mail', 'admin.email-templates*', ['mail.templates'], null],
            ['admin.mass-mail', 'Mass mail', 'send', 'admin.mass-mail*', ['mail.templates'], null],
            ['admin.settings', 'Brand & admin URL', 'palette', 'admin.settings*', ['settings.brand', 'settings.admin_path', 'settings.notifications'], null],
            ['admin.themes', 'Themes', 'layout-template', 'admin.themes*', ['themes.manage'], null],
            ['admin.migrate', 'WHMCS import', 'database', 'admin.migrate*', ['import.whmcs'], null],
            ['admin.activity', 'Client log', 'history', 'admin.activity', ['audit.view'], null],
            ['admin.audit', 'Audit log', 'scroll-text', 'admin.audit*', ['audit.view'], null],
            ['admin.ui', 'UI kit', 'swatch-book', 'admin.ui', [], null],
        ],
        'Team' => [
            ['admin.staff', 'Staff', 'user-cog', 'admin.staff', ['staff.manage'], null],
            ['admin.staff.roles', 'Roles & permissions', 'shield-check', 'admin.staff.roles*', ['staff.manage'], null],
        ],
    ];
    $visible = fn (array $item) => Router::has($item[0]) && (! $item[4] || $staff->hasRole(...$item[4]));
    $groups = array_filter(array_map(fn ($items) => array_values(array_filter($items, $visible)), $groups));
    $roleLabel = $staff->staffRoleName();
    $canSearch = $staff->hasPermission('clients.view');
@endphp
<!DOCTYPE html>
<html lang="en-IN">
<head>
    @include('layouts.partials.head', ['title' => ($title ?? 'Admin').' · Admin', 'noindex' => true])
    <script>try { if (localStorage.getItem('ah_sidebar') === 'collapsed') document.documentElement.setAttribute('data-sidebar-collapsed', ''); } catch (e) {}</script>
</head>
<body class="adm min-h-screen bg-cloud font-sans text-ink-soft lg:grid lg:grid-cols-[var(--sb-w)_minmax(0,1fr)] lg:bg-[linear-gradient(90deg,var(--color-paper)_calc(var(--sb-w)-1px),var(--color-line-sky)_calc(var(--sb-w)-1px),var(--color-line-sky)_var(--sb-w),transparent_var(--sb-w))]">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[70] focus:rounded-md focus:bg-cobalt focus:px-4 focus:py-2 focus:text-paper">Skip to content</a>

    {{-- ============================== SIDEBAR (icon rail on lg, sheet below lg) ============================== --}}
    <div data-sidebar-overlay class="sb-overlay" aria-hidden="true"></div>
    {{-- lg: a sticky, full-viewport column in the page grid (nav scrolls inside it, footer stays pinned); below lg the fixed off-canvas sheet. --}}
    <aside id="admin-sidebar" data-sidebar aria-label="Admin navigation" class="sb lg:sticky lg:top-0 lg:h-dvh lg:w-auto lg:self-start">
        <div class="sb-head">
            <a href="{{ route('admin.dashboard') }}" class="flex min-w-0 flex-1 items-center gap-2.5 rounded-lg p-1 hover:bg-sidebar-accent" aria-label="Admin overview">
                <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-linear-to-br from-cobalt to-indigo text-paper"><x-lucide name="layout-dashboard" class="size-4" /></span>
                <span class="sb-text grid leading-tight">
                    <span class="truncate text-sm font-semibold text-ink">{{ config('ambition.brand') }}</span>
                    <span class="truncate text-xs text-ink-soft">Admin · {{ $roleLabel }}</span>
                </span>
            </a>
            <button type="button" data-sidebar-close class="grid size-8 place-items-center rounded-md text-ink-soft hover:bg-cloud hover:text-ink lg:hidden" aria-label="Close menu"><x-lucide name="x" class="size-4.5" /></button>
        </div>

        <nav class="sb-nav min-h-0 overscroll-contain [&_.sb-link]:h-8 [scrollbar-width:thin] [scrollbar-color:var(--color-line-strong)_transparent]" aria-label="Admin">
            @foreach ($groups as $heading => $items)
                @if ($heading)<p class="sb-group">{{ $heading }}</p>@endif
                <ul class="grid gap-0.5">
                    @foreach ($items as [$route, $label, $icon, $pattern, $roles, $badge])
                        <li>
                            <a href="{{ route($route) }}" class="sb-link" title="{{ $label }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>
                                <x-lucide :name="$icon" /><span class="sb-text">{{ $label }}</span>
                                @if ($badge && ($badges[$badge] ?? 0) > 0)
                                    <span class="sb-badge" @if ($badge === 'overdue') data-tone="warn" @endif aria-label="{{ $badges[$badge] }} need attention">{{ $badges[$badge] }}</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </nav>

        <div class="sb-foot grid shrink-0 gap-1">
            <div class="sb-hide flex items-center gap-2 px-2.5 py-1.5 text-sm">
                <span @class(['flex items-center gap-2', 'hidden' => $alerts->isNotEmpty()]) data-alerts-clear><span class="status-dot" aria-hidden="true"></span><span class="font-semibold text-ink-strong">All clear</span></span>@if ($alerts->isNotEmpty())<span class="flex items-center gap-2" data-alerts-attention><span class="size-2.5 rounded-full bg-amber" aria-hidden="true"></span><button type="button" popovertarget="admin-notifications" class="font-semibold text-amber-strong hover:underline"><span data-alerts-count>{{ $alerts->count() }}</span> <span data-alerts-noun>{{ $alerts->count() === 1 ? 'item needs' : 'items need' }}</span> attention</button></span>@endif
            </div>
            <a href="{{ route('home') }}" target="_blank" rel="noopener" class="sb-link" title="View website"><x-lucide name="external-link" /><span class="sb-text">View website</span></a>
            <button type="button" data-sidebar-toggle aria-controls="admin-sidebar" class="sb-link max-lg:hidden" title="Collapse or expand the sidebar"><x-lucide name="panel-left" /><span class="sb-text">Collapse sidebar</span></button>
        </div>
    </aside>

    <div class="sb-main min-w-0 lg:pl-0">
        {{-- ============================== TOP BAR ============================== --}}
        <header class="topbar">
            <button type="button" data-sidebar-open class="icon-btn size-9 lg:hidden" aria-controls="admin-sidebar" aria-expanded="false" aria-label="Open menu"><x-lucide name="menu" class="size-4.5" /></button>
            <x-ui.separator orientation="vertical" class="h-5 min-h-0 self-center lg:hidden" />

            @php $crumbs = request()->routeIs('admin.dashboard') ? [['Admin']] : [['Admin', route('admin.dashboard')], [$title ?? 'Admin']]; @endphp
            <x-ui.breadcrumb :items="$crumbs" class="max-md:hidden" />

            @if ($canSearch)
                <form role="search" method="GET" action="{{ route('admin.clients') }}" class="relative ml-auto min-w-0 flex-1 max-sm:hidden md:max-w-sm">
                    <label for="admin-search" class="sr-only">Search clients</label>
                    <x-lucide name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-soft" />
                    <input id="admin-search" type="search" name="q" value="{{ request()->routeIs('admin.clients') ? request('q') : '' }}" maxlength="80" autocomplete="off"
                           placeholder="Search clients: name, email, domain, client #" data-admin-search data-command-search
                           class="h-9.5 w-full rounded-lg border border-input bg-ice/60 pl-9 pr-12 text-sm text-ink shadow-xs transition-[color,box-shadow,border-color,background-color] placeholder:text-ink-soft/80 hover:bg-paper focus-visible:border-ring focus-visible:bg-paper focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/25">
                    <x-ui.kbd class="absolute right-2.5 top-1/2 -translate-y-1/2 max-lg:hidden">/</x-ui.kbd>
                </form>
            @endif

            <div @class(['flex shrink-0 items-center gap-1.5', 'ml-auto' => ! $canSearch, 'max-sm:ml-auto'])>
                @if ($staff->isAdministrator())
                    @php $onSalute = request()->routeIs('admin.salutehost*'); @endphp
                    <nav aria-label="Switch dashboard" class="mr-1 flex items-center rounded-lg border border-line-sky bg-ice p-0.5 text-sm font-semibold max-md:hidden">
                        <a href="{{ route('admin.dashboard') }}" @if (! $onSalute) aria-current="page" @endif @class(['rounded-md px-2.5 py-1.5 transition-colors', 'bg-paper text-cobalt shadow-xs' => ! $onSalute, 'text-ink-soft hover:text-ink' => $onSalute])>{{ config('ambition.brand') }}</a>
                        <a href="{{ route('admin.salutehost') }}" @if ($onSalute) aria-current="page" @endif title="SaluteHost reports (read-only)" @class(['rounded-md px-2.5 py-1.5 transition-colors', 'bg-paper text-cobalt shadow-xs' => $onSalute, 'text-ink-soft hover:text-ink' => ! $onSalute])>SaluteHost</a>
                    </nav>
                @endif
                <button type="button" popovertarget="admin-notifications" class="icon-btn size-9 border-transparent hover:border-line-sky" aria-label="Notifications, {{ $alerts->count() }}">
                    <x-lucide name="bell" class="size-4.5" />
                    @if ($alerts->isNotEmpty())<span class="count-badge animate-[badge-pop_.4s_ease-out]" aria-hidden="true" data-alerts-badge>{{ $alerts->count() }}</span>@endif
                </button>
                <button type="button" popovertarget="admin-user-menu" class="flex items-center gap-2.5 rounded-lg py-1 pl-1 pr-2 transition-colors hover:bg-cloud focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30" aria-label="Account menu">
                    <x-ui.avatar :name="$staff->name" size="sm" class="size-8" />
                    <span class="text-left max-md:hidden">
                        <span class="block max-w-40 truncate text-sm font-semibold leading-tight text-ink">{{ $staff->name }}</span>
                        <span class="block text-xs leading-tight">{{ $roleLabel }}</span>
                    </span>
                    <x-lucide name="chevrons-up-down" class="size-4 text-ink-soft max-md:hidden" />
                </button>
            </div>
        </header>

        <div id="admin-notifications" popover class="dropdown w-[min(24rem,calc(100vw-2rem))]" aria-label="Notifications" data-staff-alerts>
            <div class="flex items-center justify-between gap-2 px-2.5 pb-2 pt-1.5">
                <p class="font-display text-base font-semibold text-ink">Notifications</p>
                <div class="flex items-center gap-1">
                    @if ($alerts->isNotEmpty())
                        <span class="pill-info" data-alerts-pill>{{ $alerts->count() }} new</span>
                        <button type="button" class="rounded-md px-2 py-1 text-xs font-semibold text-cobalt transition-colors hover:bg-cobalt-tint" data-alerts-dismiss-all>Dismiss all</button>
                    @endif
                    <button type="button" popovertarget="admin-notifications" popovertargetaction="hide" class="icon-btn size-8 border-transparent hover:border-line-sky" aria-label="Close notifications"><x-lucide name="x" class="size-4" /></button>
                </div>
            </div>
            @foreach ($alerts as $alert)
                {{-- Key = the alert text, so a dismissed alert comes back when its count changes (a new ticket, invoice…). --}}
                <div class="group flex items-start gap-1 rounded-lg transition-colors hover:bg-cloud" data-alert-key="{{ substr(md5($alert['text']), 0, 12) }}">
                    <a href="{{ $alert['url'] }}" class="flex min-w-0 flex-1 items-start gap-3 px-2.5 py-2 text-sm">
                        <span @class(['mt-0.5 grid size-8 shrink-0 place-items-center rounded-full',
                            'bg-danger-tint text-danger' => $alert['tone'] === 'bad',
                            'bg-amber-tint text-amber-strong' => $alert['tone'] === 'warn',
                            'bg-cobalt-tint text-cobalt' => in_array($alert['tone'], ['info', 'good'], true)])><x-lucide :name="$alert['icon']" class="size-4" /></span>
                        <span class="min-w-0 flex-1 pt-1 text-ink-strong">{{ $alert['text'] }}</span>
                    </a>
                    <button type="button" class="mr-1.5 mt-2 grid size-7 shrink-0 place-items-center rounded-md text-ink-soft transition-colors hover:bg-paper hover:text-ink" data-staff-alert-dismiss aria-label="Dismiss: {{ $alert['text'] }}" title="Dismiss"><x-lucide name="x" class="size-4" /></button>
                </div>
            @endforeach
            <div @class(['hidden' => $alerts->isNotEmpty()]) data-alerts-empty>
                <x-ui.empty-state icon="circle-check" title="You're all caught up" description="No tickets, overdue invoices or errors need you right now." class="border-0 py-6" />
            </div>
            @if ($alerts->isNotEmpty())
                <div class="hidden border-t border-line-sky px-2.5 pt-2 text-xs" data-alerts-restore-row>
                    <button type="button" class="font-semibold text-cobalt hover:underline" data-alerts-restore>Show dismissed (<span data-alerts-hidden-count>0</span>)</button>
                </div>
            @endif
        </div>

        <div id="admin-user-menu" popover class="dropdown w-[min(18rem,calc(100vw-2rem))]" aria-label="Account menu">
            <div class="flex items-center gap-3 px-2.5 pb-2.5 pt-1.5">
                <x-ui.avatar :name="$staff->name" />
                <span class="min-w-0">
                    <span class="block truncate text-sm font-semibold text-ink">{{ $staff->name }}</span>
                    <span class="block truncate text-xs">{{ $staff->email }}</span>
                </span>
            </div>
            <div class="ui-menu-sep"></div>
            <ul>
                <li><a href="{{ route('admin.security') }}" class="menu-item"><x-lucide name="shield-check" />Password & two-factor<span class="ml-auto">@if ($staff->hasTwoFactor())<span class="pill-good">On</span>@else<span class="pill-warn">Off</span>@endif</span></a></li>
                <li><a href="{{ route('admin.profile') }}" class="menu-item"><x-lucide name="user-round" />My profile</a></li>
                <li><a href="{{ route('dashboard') }}" class="menu-item"><x-lucide name="layout-grid" />Client area</a></li>
                <li><a href="{{ route('home') }}" target="_blank" rel="noopener" class="menu-item"><x-lucide name="external-link" />View website</a></li>
            </ul>
            <div class="ui-menu-sep"></div>
            <form method="POST" action="{{ route('logout') }}">@csrf
                <button class="menu-item" data-variant="destructive"><x-lucide name="log-out" />Sign out</button>
            </form>
        </div>

        <main id="main" class="portal-glow min-h-[calc(100vh-4rem)] overflow-x-clip px-4 py-7 lg:px-6 xl:px-8">
            <div class="adm-enter mx-auto max-w-[90rem]">
                @yield('admin')
            </div>
        </main>

        <footer class="border-t border-line-sky px-4 py-5 text-sm lg:px-8">
            <div class="mx-auto flex max-w-[90rem] flex-wrap items-center justify-between gap-3">
                <p>&copy; {{ now()->year }} {{ config('ambition.brand') }} · Admin panel</p>
                <p>Signed in as {{ $roleLabel }}. Staff actions are recorded in the audit log.</p>
            </div>
        </footer>
    </div>

    <x-ui.toaster />
    @stack('scripts')
</body>
</html>
