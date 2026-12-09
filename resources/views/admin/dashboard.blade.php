@extends('layouts.admin', ['title' => 'Overview'])

@php
    $staff = auth()->user();
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $firstName = \Illuminate\Support\Str::before(trim($staff->name), ' ') ?: $staff->name;
    $actions = array_filter([
        $staff->hasPermission('tickets.view') ? ['admin.tickets', 'Open tickets', 'life-buoy', 'btn-outline'] : null,
        $staff->hasPermission('invoices.view') ? ['admin.invoices', 'Invoices', 'receipt-indian-rupee', 'btn-outline'] : null,
        $staff->hasPermission('coupons.manage') ? ['admin.coupons.create', 'New coupon', 'plus', 'btn-primary'] : null,
    ]);
    $kpis = [
        ['Active clients', $counts['clients'], 'users', 'bg-cobalt-tint text-cobalt', route('admin.clients'), $newClients ? '+'.$newClients.' this month' : 'No new sign-ups this month', 'clients.view'],
        ['Active services', $counts['services'], 'server', 'bg-indigo-tint text-indigo', route('admin.services'), 'Hosting, VPS and email', 'services.view'],
        ['Suspended', $counts['suspended'], 'pause-circle', 'bg-amber-tint text-amber-strong', route('admin.services', ['status' => 'suspended']), 'Waiting for payment or review', 'services.view'],
        ['Active domains', $counts['domains'], 'globe', 'bg-cobalt-tint text-cobalt', route('admin.domains'), 'Registered and transferred', 'domains.view'],
        ['Tickets waiting', $counts['tickets'], 'life-buoy', 'bg-indigo-tint text-indigo', route('admin.tickets'), 'Open or customer replied', 'tickets.view'],
        ['Overdue invoices', $overdue, 'alarm-clock', $overdue ? 'bg-danger-tint text-danger' : 'bg-emerald-tint text-emerald-strong', route('admin.invoices', ['status' => 'overdue']), $overdue ? 'Past their due date' : 'Nothing overdue', 'invoices.view'],
    ];
    // Each tile links to its list, so it shows only to staff whose role can open that list.
    $kpis = array_filter($kpis, fn (array $kpi) => $staff->hasPermission($kpi[6]));
@endphp

@section('admin')
{{-- Greeting + quick actions --}}
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="text-sm font-semibold text-cobalt">{{ now()->format('l, j F Y') }}</p>
        <h1 class="mt-1 text-3xl font-bold md:text-4xl">{{ $greeting }}, {{ $firstName }}</h1>
        <p class="mt-1.5">Here is how the business is doing and what needs you today.</p>
    </div>
    @if ($actions)
        <div class="flex flex-wrap gap-2">
            @foreach ($actions as [$route, $label, $icon, $style])
                @if (Route::has($route))<a href="{{ route($route) }}" class="{{ $style }} px-4 py-2.5 text-sm"><x-lucide :name="$icon" class="size-4" />{{ $label }}</a>@endif
            @endforeach
        </div>
    @endif
</div>

@if ($staff->hasPermission('reports.view'))
{{-- Revenue per currency (never summed across currencies), with the last six months --}}
<section class="mt-8 grid grid-cols-1 gap-5 xl:grid-cols-2" aria-label="Revenue">
    @foreach ($currencies as $code)
        @php
            $now = (float) ($thisMonth[$code]->total ?? 0);
            $before = (float) ($lastMonth[$code]->total ?? 0);
            $open = $unpaid[$code] ?? null;
            $change = $before > 0 ? round(($now - $before) / $before * 100) : null;
            $points = $series[$code];
            $max = max(array_column($points, 'total')) ?: 0;
        @endphp
        <article class="card p-6" aria-labelledby="rev-{{ $code }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 id="rev-{{ $code }}" class="text-sm font-semibold text-ink-soft">Revenue this month · {{ $code }}</h2>
                    <p class="mt-1.5 font-display text-3xl font-bold text-ink md:text-4xl"><x-money :amount="$now" :currency="$code" /></p>
                </div>
                @if ($change !== null)
                    <span class="{{ $change >= 0 ? 'pill-good' : 'pill-bad' }}"><x-lucide :name="$change >= 0 ? 'trending-up' : 'trending-down'" class="size-3.5" />{{ $change >= 0 ? '+' : '' }}{{ $change }}% vs last month</span>
                @else
                    <span class="pill-muted">No sales last month</span>
                @endif
            </div>

            <dl class="mt-5 grid grid-cols-3 gap-3 border-y border-line-sky py-4 text-sm">
                <div><dt>Before tax</dt><dd class="mt-0.5 font-semibold text-ink"><x-money :amount="$thisMonth[$code]->net ?? 0" :currency="$code" /></dd></div>
                <div><dt>Last month</dt><dd class="mt-0.5 font-semibold text-ink"><x-money :amount="$before" :currency="$code" /></dd></div>
                <div><dt>Unpaid</dt><dd class="mt-0.5 font-semibold text-ink"><x-money :amount="$open->total ?? 0" :currency="$code" /> <span class="font-normal">({{ $open->invoices ?? 0 }})</span></dd></div>
            </dl>

            {{-- Single-series bar chart: paid revenue per month, current month highlighted; hover or focus a bar for the figure. --}}
            <figure class="mt-5">
                <figcaption class="flex items-center justify-between text-xs font-semibold text-ink-soft"><span>Paid revenue, last 6 months</span><span>incl. tax</span></figcaption>
                <div class="relative mt-3 flex h-32 items-end gap-2 border-b border-line-strong" aria-hidden="true">
                    @unless ($max)<p class="absolute inset-0 grid place-items-center text-sm">No paid invoices in the last six months yet.</p>@endunless
                    @foreach ($points as $i => $point)
                        <div class="rev-col relative flex h-full flex-1 items-end">
                            <div class="rev-bar" @if ($loop->last) data-current @endif style="height: {{ $max ? max(2, round($point['total'] / $max * 100, 1)) : 2 }}%; animation-delay: {{ $i * 60 }}ms">
                                <span class="rev-tip">{{ $point['month'] }}: <x-money :amount="$point['total']" :currency="$code" /> · {{ $point['invoices'] }} {{ \Illuminate\Support\Str::plural('invoice', $point['invoices']) }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-2 flex gap-2 text-center text-xs" aria-hidden="true">
                    @foreach ($points as $point)<span @class(['flex-1', 'font-bold text-ink' => $loop->last])>{{ $point['label'] }}</span>@endforeach
                </div>
                <table class="sr-only">
                    <caption>Paid revenue in {{ $code }} per month</caption>
                    <thead><tr><th scope="col">Month</th><th scope="col">Revenue</th><th scope="col">Invoices</th></tr></thead>
                    <tbody>@foreach ($points as $point)<tr><th scope="row">{{ $point['month'] }}</th><td><x-money :amount="$point['total']" :currency="$code" /></td><td>{{ $point['invoices'] }}</td></tr>@endforeach</tbody>
                </table>
            </figure>
        </article>
    @endforeach
</section>

{{-- Plan-wise sales for the chosen period, per currency (paid tax invoices, before GST); the full table is on the report page. --}}
@php $withSales = array_filter($sales, fn ($data) => $data['rows'] || $data['totals']['discounts'] != 0); @endphp
<section id="sales" class="card mt-5 scroll-mt-24 p-6" aria-labelledby="h-sales">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <span class="grid size-10 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="chart-column" class="size-5" /></span>
            <div>
                <h2 id="h-sales" class="text-xl font-bold">Plan-wise sales</h2>
                <p class="text-sm">{{ \App\Services\Reports\SalesReport::PERIODS[$period][0] }}: paid invoices, before tax, top 5 per currency.</p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @include('admin.partials.period-switch', ['route' => 'admin.dashboard', 'anchor' => 'sales'])
            <a href="{{ route('admin.reports.sales', ['period' => $period]) }}" class="btn-soft px-3 py-2 text-sm">Full report</a>
        </div>
    </div>
    @forelse ($withSales as $code => $data)
        <h3 class="mt-5 text-sm font-semibold text-ink-soft">{{ $code }}</h3>
        <div class="mt-2">@include('admin.partials.sales-table', ['code' => $code, 'data' => $data, 'limit' => 5, 'periodLabel' => \App\Services\Reports\SalesReport::PERIODS[$period][0]])</div>
    @empty
        <p class="mt-5 rounded-[var(--radius-control)] border border-dashed border-line-strong px-4 py-6 text-center text-sm">No paid sales in this period yet.</p>
    @endforelse
</section>

@include('admin.partials.status-report', ['status' => $salesStatus])
@endif

{{-- Workload --}}
<section class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6" aria-label="Totals">
    @foreach ($kpis as [$label, $value, $icon, $tint, $href, $hint])
        <a href="{{ $href }}" class="kpi group">
            <div class="flex items-center justify-between">
                <span class="grid size-10 place-items-center rounded-xl {{ $tint }}"><x-lucide :name="$icon" class="size-5" /></span>
                <x-lucide name="arrow-up-right" class="size-4 text-line-strong transition-colors group-hover:text-cobalt" />
            </div>
            <p class="mt-4 font-display text-3xl font-bold text-ink">{{ number_format($value) }}</p>
            <p class="font-semibold text-ink-strong">{{ $label }}</p>
            <p class="mt-0.5 text-sm">{{ $hint }}</p>
        </a>
    @endforeach
</section>

@if (($awaiting ?? collect())->isNotEmpty() && $staff->hasAnyPermission('orders.view', 'services.manage', 'domains.manage'))
    @include('admin.partials.awaiting-activation', ['orders' => $awaiting])
@endif

<div class="mt-5 grid grid-cols-1 gap-5 xl:grid-cols-2">
    <section id="automation" class="card scroll-mt-24 p-6" aria-labelledby="h-health">
        <div class="flex items-center gap-3">
            <span class="grid size-10 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="activity" class="size-5" /></span>
            <div>
                <h2 id="h-health" class="text-xl font-bold">Automation health</h2>
                <p class="text-sm">Renewals, overdue processing and domain sync run from the server cron.</p>
            </div>
        </div>
        <ul class="mt-4 divide-y divide-line-sky">
            @foreach ($cron as $command => $info)
                <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <span class="min-w-0">
                        <span class="block font-mono text-sm font-semibold text-ink">{{ $command }}</span>
                        <span class="block text-sm">{{ $info['last'] ? 'Last run '.$info['last']->started_at->diffForHumans().': '.\Illuminate\Support\Str::limit($info['last']->output, 90) : 'Never run. Check the server cron runs php artisan schedule:run every minute.' }}</span>
                    </span>
                    <x-status :status="$info['healthy'] ? 'ok' : ($info['last']?->status === 'failed' ? 'failed' : 'overdue')" />
                </li>
            @endforeach
            @if ($staff->hasPermission('services.view'))
            <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                <span class="text-sm">Hosting accounts that failed to provision or change</span>
                <a href="{{ route('admin.services', ['errors' => 1]) }}" class="{{ $provisioningErrors ? 'pill-bad' : 'pill-good' }}"><span class="pill-dot" aria-hidden="true"></span>{{ $provisioningErrors }}</a>
            </li>
            @endif
            @if ($staff->hasPermission('domains.view'))
            <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                <span class="text-sm">Domains with a registrar error</span>
                <a href="{{ route('admin.domains', ['errors' => 1]) }}" class="{{ $domainErrors ? 'pill-bad' : 'pill-good' }}"><span class="pill-dot" aria-hidden="true"></span>{{ $domainErrors }}</a>
            </li>
            @endif
        </ul>
    </section>

    @if ($staff->hasPermission('tickets.view'))
    <section class="card p-6" aria-labelledby="h-waiting">
        <div class="flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <span class="grid size-10 place-items-center rounded-xl bg-indigo-tint text-indigo"><x-lucide name="life-buoy" class="size-5" /></span>
                <div>
                    <h2 id="h-waiting" class="text-xl font-bold">Tickets waiting longest</h2>
                    <p class="text-sm">Oldest first, so nobody waits too long.</p>
                </div>
            </div>
            <a href="{{ route('admin.tickets') }}" class="btn-soft px-3 py-2 text-sm">All tickets</a>
        </div>
        <div class="mt-4 space-y-2">
            @forelse ($waitingTickets as $ticket)
                <a href="{{ route('admin.tickets.show', $ticket) }}" class="flex items-center justify-between gap-3 rounded-[var(--radius-control)] border border-line-sky px-4 py-3 transition-colors hover:border-cobalt/40 hover:bg-ice">
                    <span class="min-w-0"><span class="block truncate font-semibold text-ink">#{{ $ticket->number }} {{ $ticket->subject }}</span><span class="block truncate text-sm">{{ $ticket->user->name }} · {{ $ticket->last_reply_at?->diffForHumans() }}</span></span>
                    <x-status :status="$ticket->status" />
                </a>
            @empty
                <div class="rounded-[var(--radius-control)] border border-dashed border-line-strong px-4 py-8 text-center">
                    <span class="mx-auto grid size-11 place-items-center rounded-full bg-emerald-tint text-emerald-strong"><x-lucide name="circle-check" class="size-5" /></span>
                    <p class="mt-3 font-semibold text-ink">Inbox zero</p>
                    <p class="text-sm">No ticket is waiting for a reply.</p>
                </div>
            @endforelse
        </div>
    </section>
    @endif
</div>

@if ($staff->hasPermission('audit.view'))
    <section class="card mt-5 p-6" aria-labelledby="h-recent">
        <div class="flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <span class="grid size-10 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="scroll-text" class="size-5" /></span>
                <h2 id="h-recent" class="text-xl font-bold">Recent activity</h2>
            </div>
            <a href="{{ route('admin.audit') }}" class="btn-soft px-3 py-2 text-sm">Audit log</a>
        </div>
        @include('admin.partials.audit-table', ['logs' => $recent])
    </section>
@endif
@endsection
