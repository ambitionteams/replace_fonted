{{--
    Admin panel shell (standalone, no marketing header): grouped sidebar (drawer below lg), top bar with client search,
    notifications and the staff menu, toasts for session messages. Child views: @extends('layouts.admin', ['title' => '…'])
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
            ['admin.reports.sales', 'Sales report', 'chart-column', 'admin.reports*', ['reports.view'], null],
        ],
        'Clients & billing' => [
            ['admin.clients', 'Clients', 'users', 'admin.clients*', ['clients.view'], null],
            ['admin.orders', 'Orders', 'shopping-cart', 'admin.orders*', ['orders.view'], 'orders'],
            ['admin.services', 'Services', 'server', 'admin.services*', ['services.view'], null],
            ['admin.domains', 'Domains', 'globe', 'admin.domains*', ['domains.view'], null],
            ['admin.dns', 'DNS manager', 'network', 'admin.dns*', ['dns.view'], null],
            ['admin.invoices', 'Invoices', 'receipt-indian-rupee', 'admin.invoices*', ['invoices.view'], 'overdue'],
            ['admin.wallet', 'Wallet', 'wallet', 'admin.wallet*', ['wallet.view'], null],
            ['admin.coupons', 'Coupons', 'ticket-percent', 'admin.coupons*', ['coupons.view'], null],
        ],
        'Support' => [
            ['admin.tickets', 'Tickets', 'life-buoy', 'admin.tickets*', ['tickets.view'], 'tickets'],
        ],
        'Catalogue & servers' => [
            ['admin.pricing', 'Pricing & TLDs', 'tags', 'admin.pricing*', ['pricing.view'], null],
            ['admin.servers', 'Servers', 'hard-drive', 'admin.servers*', ['servers.view'], null],
            ['admin.registrars', 'Registrars', 'globe-lock', 'admin.registrars*', ['registrars.view'], null],
            ['admin.vps-nodes', 'VPS nodes', 'cpu', 'admin.vps-nodes*', ['vps_nodes.view'], null],
        ],
        'Settings' => [
            ['admin.settings', 'Brand & admin URL', 'palette', 'admin.settings*', ['settings.brand', 'settings.admin_path', 'settings.notifications'], null],
            ['admin.themes', 'Themes', 'layout-template', 'admin.themes*', ['themes.manage'], null],
            ['admin.migrate', 'WHMCS import', 'database', 'admin.migrate*', ['import.whmcs'], null],
            ['admin.audit', 'Audit log', 'scroll-text', 'admin.audit*', ['audit.view'], null],
        ],
        'Team' => [
            ['admin.staff', 'Staff', 'user-cog', 'admin.staff', ['staff.manage'], null],
            ['admin.staff.roles', 'Roles & permissions', 'shield-check', 'admin.staff.roles*', ['staff.manage'], null],
        ],
    ];
    $visible = fn (array $item) => Router::has($item[0]) && (! $item[4] || $staff->hasRole(...$item[4]));
    $groups = array_filter(array_map(fn ($items) => array_values(array_filter($items, $visible)), $groups));
    $initials = collect(preg_split('/\s+/', trim($staff->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $roleLabel = $staff->staffRoleName();
    $canSearch = $staff->hasPermission('clients.view');
@endphp
<!DOCTYPE html>
<html lang="en-IN">
<head>
    @include('layouts.partials.head', ['title' => ($title ?? 'Admin').' · Admin', 'noindex' => true])
</head>
<body class="min-h-screen bg-cloud font-sans text-ink-soft">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[70] focus:rounded-md focus:bg-cobalt focus:px-4 focus:py-2 focus:text-paper">Skip to content</a>

    {{-- ============================== SIDEBAR (drawer below lg) ============================== --}}
    <div data-admin-overlay class="fixed inset-0 z-40 bg-cloud/70 opacity-0 backdrop-blur-sm transition-opacity duration-300 pointer-events-none lg:hidden" aria-hidden="true"></div>
    <aside id="admin-sidebar" data-admin-sidebar aria-label="Admin navigation"
           class="fixed inset-y-0 left-0 z-50 flex w-68 -translate-x-full flex-col border-r border-line-sky bg-paper transition-[translate,visibility] duration-300 ease-out max-lg:invisible max-lg:data-open:visible data-open:translate-x-0 data-open:shadow-[var(--shadow-mock)] lg:translate-x-0">
        <div class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line-sky px-5">
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5" aria-label="Admin overview">
                <x-logo />
            </a>
            <span class="rounded-md bg-indigo-tint px-2 py-0.5 text-xs font-bold text-indigo">Admin</span>
            <button type="button" data-admin-close class="icon-btn size-9 border-transparent lg:hidden" aria-label="Close menu"><x-lucide name="x" class="size-4.5" /></button>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 py-4" aria-label="Admin">
            @foreach ($groups as $heading => $items)
                @if ($heading)<p class="adm-group">{{ $heading }}</p>@endif
                <ul class="space-y-0.5">
                    @foreach ($items as [$route, $label, $icon, $pattern, $roles, $badge])
                        <li>
                            <a href="{{ route($route) }}" class="adm-link" @if (request()->routeIs($pattern)) aria-current="page" @endif>
                                <x-lucide :name="$icon" class="size-4.5 shrink-0" /><span class="truncate">{{ $label }}</span>
                                @if ($badge && ($badges[$badge] ?? 0) > 0)
                                    <span @class(['count-badge', 'bg-amber-strong' => $badge === 'overdue']) aria-label="{{ $badges[$badge] }} need attention">{{ $badges[$badge] }}</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </nav>

        <div class="flex items-center gap-2 border-t border-line-sky px-5 py-3 text-sm">
            @if ($alerts->isEmpty())<span class="status-dot" aria-hidden="true"></span><span class="font-semibold text-ink-strong">All clear</span>@else<span class="size-2.5 rounded-full bg-amber" aria-hidden="true"></span><button type="button" popovertarget="admin-notifications" class="font-semibold text-amber-strong hover:underline">{{ $alerts->count() }} {{ $alerts->count() === 1 ? 'item needs' : 'items need' }} attention</button>@endif
            <a href="{{ route('home') }}" target="_blank" rel="noopener" class="ml-auto grid size-8 place-items-center rounded-lg text-ink-soft hover:bg-cloud hover:text-cobalt" aria-label="View website" title="View website"><x-lucide name="external-link" class="size-4" /></a>
        </div>
    </aside>

    <div class="lg:pl-68">
        {{-- ============================== TOP BAR ============================== --}}
        <header class="glass sticky top-0 z-30 border-b border-line-sky">
            <div class="flex h-16 items-center gap-3 px-4 lg:px-8">
                <button type="button" data-admin-open class="icon-btn lg:hidden" aria-controls="admin-sidebar" aria-expanded="false" aria-label="Open menu"><x-lucide name="menu" class="size-4.5" /></button>

                <nav aria-label="Breadcrumb" class="min-w-0 max-md:hidden">
                    <ol class="flex items-center gap-1.5 text-sm">
                        <li><a href="{{ route('admin.dashboard') }}" class="font-semibold text-ink-soft hover:text-cobalt">Admin</a></li>
                        @unless (request()->routeIs('admin.dashboard'))
                            <li aria-hidden="true"><x-lucide name="chevron-right" class="size-4 text-line-strong" /></li>
                            <li class="truncate font-semibold text-ink" aria-current="page">{{ $title ?? 'Admin' }}</li>
                        @endunless
                    </ol>
                </nav>

                @if ($canSearch)
                    <form role="search" method="GET" action="{{ route('admin.clients') }}" class="relative ml-auto min-w-0 flex-1 max-sm:hidden md:max-w-sm">
                        <label for="admin-search" class="sr-only">Search clients</label>
                        <x-lucide name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4.5 -translate-y-1/2 text-ink-soft" />
                        <input id="admin-search" type="search" name="q" value="{{ request()->routeIs('admin.clients') ? request('q') : '' }}" maxlength="80" autocomplete="off"
                               placeholder="Search clients: name, email, domain, client #" data-admin-search
                               class="w-full rounded-[var(--radius-control)] border border-line-strong bg-paper py-2.5 pl-10 pr-12 text-sm text-ink transition-colors placeholder:text-ink-soft/70 focus:border-indigo focus:outline-none">
                        <kbd class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 rounded border border-line bg-ice px-1.5 text-xs font-semibold text-ink-soft max-lg:hidden">/</kbd>
                    </form>
                @endif

                <div @class(['flex shrink-0 items-center gap-2', 'ml-auto' => ! $canSearch, 'max-sm:ml-auto'])>
                    <button type="button" popovertarget="admin-notifications" class="icon-btn" aria-label="Notifications, {{ $alerts->count() }}">
                        <x-lucide name="bell" class="size-4.5" />
                        @if ($alerts->isNotEmpty())<span class="count-badge animate-[badge-pop_.4s_ease-out]" aria-hidden="true">{{ $alerts->count() }}</span>@endif
                    </button>
                    <button type="button" popovertarget="admin-user-menu" class="flex items-center gap-2.5 rounded-[var(--radius-control)] border border-transparent py-1 pl-1 pr-2 transition-colors hover:border-line-sky hover:bg-paper" aria-label="Account menu">
                        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-linear-to-br from-cobalt to-indigo text-sm font-bold text-paper" aria-hidden="true">{{ $initials }}</span>
                        <span class="text-left max-md:hidden">
                            <span class="block max-w-40 truncate text-sm font-semibold text-ink">{{ $staff->name }}</span>
                            <span class="block text-xs">{{ $roleLabel }}</span>
                        </span>
                        <x-lucide name="chevron-down" class="size-4 max-md:hidden" />
                    </button>
                </div>
            </div>
        </header>

        <div id="admin-notifications" popover class="dropdown" aria-label="Notifications">
            <div class="flex items-center justify-between px-3 pb-2 pt-2">
                <p class="font-display text-base font-semibold text-ink">Notifications</p>
                @if ($alerts->isNotEmpty())<span class="pill-info">{{ $alerts->count() }} new</span>@endif
            </div>
            @forelse ($alerts as $alert)
                <a href="{{ $alert['url'] }}" class="flex items-start gap-3 rounded-[var(--radius-control)] px-3 py-2.5 text-sm transition-colors hover:bg-cloud">
                    <span @class(['mt-0.5 grid size-8 shrink-0 place-items-center rounded-full',
                        'bg-danger-tint text-danger' => $alert['tone'] === 'bad',
                        'bg-amber-tint text-amber-strong' => $alert['tone'] === 'warn',
                        'bg-cobalt-tint text-cobalt' => in_array($alert['tone'], ['info', 'good'], true)])><x-lucide :name="$alert['icon']" class="size-4" /></span>
                    <span class="min-w-0 flex-1 pt-1 text-ink-strong">{{ $alert['text'] }}</span>
                    <x-lucide name="chevron-right" class="mt-1.5 size-4 shrink-0" />
                </a>
            @empty
                <div class="px-3 py-6 text-center">
                    <span class="mx-auto grid size-11 place-items-center rounded-full bg-emerald-tint text-emerald-strong"><x-lucide name="circle-check" class="size-5" /></span>
                    <p class="mt-3 font-semibold text-ink">You're all caught up</p>
                    <p class="text-sm">No tickets, overdue invoices or errors need you right now.</p>
                </div>
            @endforelse
        </div>

        <div id="admin-user-menu" popover class="dropdown w-[min(18rem,calc(100vw-2rem))]" aria-label="Account menu">
            <div class="flex items-center gap-3 border-b border-line-sky px-3 pb-3 pt-2">
                <span class="grid size-10 shrink-0 place-items-center rounded-full bg-linear-to-br from-cobalt to-indigo text-sm font-bold text-paper" aria-hidden="true">{{ $initials }}</span>
                <span class="min-w-0">
                    <span class="block truncate font-semibold text-ink">{{ $staff->name }}</span>
                    <span class="block truncate text-xs">{{ $staff->email }}</span>
                </span>
            </div>
            <ul class="py-1.5 text-sm">
                <li><a href="{{ route('dashboard.security') }}" class="menu-item"><x-lucide name="shield-check" class="size-4.5" />Password & two-factor<span class="ml-auto">@if ($staff->hasTwoFactor())<span class="pill-good">On</span>@else<span class="pill-warn">Off</span>@endif</span></a></li>
                <li><a href="{{ route('dashboard.account') }}" class="menu-item"><x-lucide name="user-round" class="size-4.5" />My profile</a></li>
                <li><a href="{{ route('dashboard') }}" class="menu-item"><x-lucide name="layout-grid" class="size-4.5" />Client area</a></li>
                <li><a href="{{ route('home') }}" target="_blank" rel="noopener" class="menu-item"><x-lucide name="external-link" class="size-4.5" />View website</a></li>
            </ul>
            <form method="POST" action="{{ route('logout') }}" class="border-t border-line-sky pt-1.5">@csrf
                <button class="menu-item w-full text-danger hover:bg-danger-tint hover:text-danger"><x-lucide name="log-out" class="size-4.5" />Sign out</button>
            </form>
        </div>

        <main id="main" class="px-4 py-8 lg:px-8">
            <div class="adm-enter mx-auto max-w-[90rem]">
                @yield('admin')
            </div>
        </main>

        <footer class="border-t border-line-sky px-4 py-5 text-sm lg:px-8">
            <div class="mx-auto flex max-w-[90rem] flex-wrap items-center justify-between gap-3">
                <p>&copy; {{ now()->year }} {{ config('ambition.legal_name') ?: config('ambition.brand') }} · Admin panel</p>
                <p>Signed in as {{ $roleLabel }}. Staff actions are recorded in the audit log.</p>
            </div>
        </footer>
    </div>

    {{-- Session messages as toasts (also readable without JS; JS auto-dismisses them). --}}
    <div class="pointer-events-none fixed bottom-4 right-4 z-[60] flex w-[min(24rem,calc(100vw-2rem))] flex-col gap-3" aria-live="polite">
        @foreach (['status' => ['good', 'circle-check', 'Done'], 'error' => ['bad', 'circle-alert', 'Something went wrong']] as $key => [$tone, $icon, $heading])
            @if (session($key))
                <div data-toast @if ($key === 'error') role="alert" @else role="status" @endif class="toast pointer-events-auto">
                    <span @class(['grid size-8 shrink-0 place-items-center rounded-full', 'bg-emerald-tint text-emerald-strong' => $tone === 'good', 'bg-danger-tint text-danger' => $tone === 'bad'])><x-lucide :name="$icon" class="size-4.5" /></span>
                    <span class="min-w-0 flex-1 pt-0.5"><span class="block font-semibold text-ink">{{ $heading }}</span><span class="block text-sm">{{ session($key) }}</span></span>
                    <button type="button" data-toast-close class="-mr-1 -mt-1 grid size-8 shrink-0 place-items-center rounded-lg hover:bg-ice hover:text-ink" aria-label="Dismiss"><x-lucide name="x" class="size-4" /></button>
                    @if ($key === 'status')<span class="toast-timer" aria-hidden="true"></span>@endif
                </div>
            @endif
        @endforeach
    </div>

    <script>
        (() => {
            const sidebar = document.querySelector('[data-admin-sidebar]');
            const overlay = document.querySelector('[data-admin-overlay]');
            const opener = document.querySelector('[data-admin-open]');
            const setOpen = (open) => {
                sidebar.toggleAttribute('data-open', open);
                overlay.classList.toggle('opacity-0', !open);
                overlay.classList.toggle('pointer-events-none', !open);
                opener?.setAttribute('aria-expanded', String(open));
                if (open) sidebar.querySelector('a')?.focus();
            };
            opener?.addEventListener('click', () => setOpen(true));
            overlay.addEventListener('click', () => setOpen(false));
            document.querySelector('[data-admin-close]')?.addEventListener('click', () => { setOpen(false); opener?.focus(); });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && sidebar.hasAttribute('data-open')) { setOpen(false); opener?.focus(); }
                const search = document.querySelector('[data-admin-search]');
                if (e.key === '/' && search && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName) && !document.activeElement.isContentEditable) {
                    e.preventDefault(); search.focus();
                }
            });

            const dismiss = (toast) => { toast.dataset.leaving = ''; setTimeout(() => toast.remove(), 250); };
            document.querySelectorAll('[data-toast]').forEach((toast) => {
                toast.querySelector('[data-toast-close]')?.addEventListener('click', () => dismiss(toast));
                if (toast.getAttribute('role') === 'status') {
                    let timer = setTimeout(() => dismiss(toast), 6000);
                    toast.addEventListener('mouseenter', () => clearTimeout(timer));
                    toast.addEventListener('mouseleave', () => { timer = setTimeout(() => dismiss(toast), 2500); });
                }
            });
        })();
    </script>
    @stack('scripts')
</body>
</html>
