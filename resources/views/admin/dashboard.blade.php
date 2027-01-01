@extends('layouts.admin', ['title' => 'Overview'])

@php
    $staff = auth()->user();
    $ist = now('Asia/Kolkata'); // greeting + date in IST (the app clock is UTC)
    $hour = (int) $ist->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $firstName = \Illuminate\Support\Str::before(trim($staff->name), ' ') ?: $staff->name;
    $reports = $staff->hasPermission('reports.view');
    $canServices = $staff->hasPermission('services.view');

    // One KPI row (no second tile row): each tile links to its list, so it shows only to staff whose role can open that list.
    // With reports.view the renewal tile comes from the status report; without it, suspended services take its place.
    $kpis = array_values(array_filter([
        $staff->hasPermission('clients.view') ? ['Active clients', $counts['clients'], 'users', 'cobalt', route('admin.clients'), $newClients ? '+'.$newClients.' this month' : 'No new sign-ups this month'] : null,
        $canServices ? ['Active services', $counts['services'], 'server', 'indigo', route('admin.services', ['status' => 'active']), 'Hosting, VPS and email'] : null,
        $staff->hasPermission('domains.view') ? ['Active domains', $counts['domains'], 'globe', 'cobalt', route('admin.domains'), 'Registered and transferred'] : null,
        $reports && $salesStatus
            ? ['Renewing in 30 days', $salesStatus['renewing_30'], 'history', 'amber', $canServices ? route('admin.services', ['renewing' => 30]) : null,
                number_format($salesStatus['renewing_10']).' within 10 days · '.number_format($salesStatus['domains_expiring_30']).' '.\Illuminate\Support\Str::plural('domain', $salesStatus['domains_expiring_30'])]
            : ($canServices ? ['Suspended', $counts['suspended'], 'circle-pause', $counts['suspended'] ? 'danger' : 'emerald', route('admin.services', ['status' => 'suspended']), 'Waiting for payment or review'] : null),
        $staff->hasPermission('tickets.view') ? ['Tickets waiting', $counts['tickets'], 'life-buoy', 'indigo', route('admin.tickets'), 'Open or customer replied'] : null,
        $staff->hasPermission('invoices.view') ? ['Overdue invoices', $overdue, 'alarm-clock', $overdue ? 'danger' : 'emerald', route('admin.invoices', ['status' => 'overdue']), $overdue ? 'Past their due date' : 'Nothing overdue'] : null,
    ]));
    $kpiCols = [1 => '', 2 => '', 3 => '', 4 => 'xl:grid-cols-4', 5 => '2xl:grid-cols-5', 6 => '2xl:grid-cols-6'][count($kpis)] ?? '2xl:grid-cols-6';
    $revCols = [1 => 'lg:grid-cols-1', 2 => 'lg:grid-cols-2'][count($currencies)] ?? 'lg:grid-cols-3';

    $healthy = collect($cron)->filter(fn ($i) => $i['healthy'])->count();
    $neverRun = collect($cron)->contains(fn ($i) => ! $i['last']);
@endphp

@section('admin')
<x-ui.page-header :title="$greeting.', '.$firstName" description="Here is how the business is doing and what needs you today.">
    <p class="mt-2 text-sm font-semibold text-cobalt">{{ $ist->format('l, j F Y') }}</p>
    <x-slot:actions>
        @if ($staff->hasPermission('tickets.view'))<x-ui.button variant="outline" icon="life-buoy" :href="route('admin.tickets')">Open tickets</x-ui.button>@endif
        @if ($staff->hasPermission('invoices.view'))<x-ui.button variant="outline" icon="receipt-indian-rupee" :href="route('admin.invoices')">Invoices</x-ui.button>@endif
        @if ($staff->hasPermission('coupons.manage') && Route::has('admin.coupons.create'))<x-ui.button variant="outline" icon="ticket-percent" :href="route('admin.coupons.create')">New coupon</x-ui.button>@endif
        @if ($staff->hasAnyPermission('orders.create', 'orders.manage') && Route::has('admin.orders.create'))<x-ui.button variant="primary" icon="shopping-bag" :href="route('admin.orders.create')">New order</x-ui.button>@endif
    </x-slot:actions>
</x-ui.page-header>

{{-- Workload: one row of KPI tiles --}}
@if ($kpis)
<section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 {{ $kpiCols }}" aria-label="Totals">
    @foreach ($kpis as [$label, $value, $icon, $tone, $href, $hint])
        <x-ui.stat :label="$label" :value="number_format($value)" :icon="$icon" :tone="$tone" :href="$href" :hint="$hint" />
    @endforeach
</section>
@endif

@if ($reports)
{{-- Revenue per currency (never summed across currencies), with the last six months --}}
<section class="mt-6 grid grid-cols-1 gap-4 {{ $revCols }}" aria-label="Revenue">
    @foreach ($currencies as $code)
        @php
            // All sales converted into this card's currency (owner 2026-12-19); what was billed in it is shown below.
            $all = $combined[$code];
            $now = $all['now'];
            $before = $all['before'];
            $billed = (float) ($thisMonth[$code]->total ?? 0);
            $change = $before > 0 ? round(($now - $before) / $before * 100) : null;
            $points = $all['series'];
            $max = max(array_column($points, 'total')) ?: 0;
        @endphp
        <x-ui.card as="article" class="min-w-0" aria-labelledby="rev-{{ $code }}">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    <h2 id="rev-{{ $code }}" class="text-sm font-semibold text-ink-soft">Revenue this month · in {{ $code }}</h2>
                    <p class="price mt-1.5 font-display text-3xl font-bold leading-none text-ink"><x-money :amount="$now" :currency="$code" /></p>
                </div>
                @if ($change !== null)
                    <x-ui.badge :variant="$change >= 0 ? 'success' : 'danger'" :icon="$change >= 0 ? 'trending-up' : 'trending-down'">{{ $change >= 0 ? '+' : '' }}{{ $change }}%</x-ui.badge>
                @else
                    <x-ui.badge variant="muted">No sales last month</x-ui.badge>
                @endif
            </div>

            <dl class="mt-4 grid grid-cols-2 gap-x-2 gap-y-3 border-y border-line-sky py-3 text-xs">
                <div class="min-w-0"><dt>Before tax</dt><dd class="price mt-0.5 truncate text-sm font-semibold text-ink"><x-money :amount="$all['net']" :currency="$code" /></dd></div>
                <div class="min-w-0"><dt>Total refund this month</dt><dd class="price mt-0.5 truncate text-sm font-semibold text-ink"><x-money :amount="$all['refunds']" :currency="$code" /></dd></div>
                <div class="min-w-0"><dt>Last month</dt><dd class="price mt-0.5 truncate text-sm font-semibold text-ink"><x-money :amount="$before" :currency="$code" /></dd></div>
                <div class="min-w-0"><dt>Unpaid ({{ $all['unpaid_count'] }})</dt><dd class="price mt-0.5 truncate text-sm font-semibold text-ink"><x-money :amount="$all['unpaid']" :currency="$code" /></dd></div>
            </dl>
            <p class="mt-2 text-xs" data-rev-billed>
                @if (count($currencies) > 1)All currencies converted at today's rates. @endif
                Billed in {{ $code }} this month: <span class="price font-semibold text-ink"><x-money :amount="$billed" :currency="$code" /></span> ({{ (int) ($thisMonth[$code]->invoices ?? 0) }} {{ \Illuminate\Support\Str::plural('invoice', (int) ($thisMonth[$code]->invoices ?? 0)) }})
            </p>

            {{-- Single-series bar chart: paid revenue per month, current month highlighted; hover or focus a bar for the figure. --}}
            <figure class="mt-4">
                <figcaption class="flex items-center justify-between text-xs font-semibold text-ink-soft"><span>Paid revenue, last 6 months</span><span>incl. tax</span></figcaption>
                <div class="relative mt-3 flex h-24 items-end gap-2 border-b border-line-strong" aria-hidden="true">
                    @unless ($max)<p class="absolute inset-0 grid place-items-center text-center text-xs">No paid invoices in the last six months yet.</p>@endunless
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
                    <caption>Paid revenue, all currencies in {{ $code }}, per month</caption>
                    <thead><tr><th scope="col">Month</th><th scope="col">Revenue</th><th scope="col">Invoices</th></tr></thead>
                    <tbody>@foreach ($points as $point)<tr><th scope="row">{{ $point['month'] }}</th><td><x-money :amount="$point['total']" :currency="$code" /></td><td>{{ $point['invoices'] }}</td></tr>@endforeach</tbody>
                </table>
            </figure>
        </x-ui.card>
    @endforeach
</section>

{{-- Plan-wise sales for the chosen period, per currency (paid tax invoices, before GST); the full table is on the report page. --}}
@php $withSales = array_filter($sales, fn ($data) => $data['rows'] || $data['totals']['discounts'] != 0); @endphp
<x-ui.card as="section" id="sales" class="mt-6 scroll-mt-24" aria-labelledby="h-sales" :padding="false">
    <x-ui.card.header border>
        <x-ui.card.title as="h2" id="h-sales">Plan-wise sales</x-ui.card.title>
        <x-ui.card.description>{{ \App\Services\Reports\SalesReport::PERIODS[$period][0] }}: paid invoices, before tax, top 5 per currency.</x-ui.card.description>
        <x-ui.card.action><x-ui.button variant="secondary" size="sm" icon-right="arrow-right" :href="route('admin.reports.sales', ['period' => $period])">Full report</x-ui.button></x-ui.card.action>
    </x-ui.card.header>
    <x-ui.card.content class="pt-5">
        <div class="mb-4">@include('admin.partials.period-switch', ['route' => 'admin.dashboard', 'anchor' => 'sales'])</div>
        @forelse ($withSales as $code => $data)
            <h3 @class(['mb-2 text-sm font-semibold text-ink-soft', 'mt-5' => ! $loop->first])>{{ $code }}</h3>
            @include('admin.partials.sales-table', ['code' => $code, 'data' => $data, 'limit' => 5, 'periodLabel' => \App\Services\Reports\SalesReport::PERIODS[$period][0]])
        @empty
            <x-ui.empty-state icon="chart-column" title="No paid sales in this period yet" description="Paid invoices show up here per plan and domain extension." class="py-8" />
        @endforelse
    </x-ui.card.content>
</x-ui.card>

@include('admin.partials.status-report', ['status' => $salesStatus, 'tiles' => false])
@endif

@if (($awaiting ?? collect())->isNotEmpty() && $staff->hasAnyPermission('orders.view', 'services.manage', 'domains.manage'))
    @include('admin.partials.awaiting-activation', ['orders' => $awaiting])
@endif

<div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
    <x-ui.card as="section" id="automation" class="min-w-0 scroll-mt-24" aria-labelledby="h-health" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title as="h2" id="h-health">Automation health</x-ui.card.title>
            <x-ui.card.description>Renewals, overdue processing and domain sync run from the server cron.</x-ui.card.description>
            <x-ui.card.action>
                <x-ui.badge :variant="$healthy === count($cron) ? 'success' : 'warning'" dot>{{ $healthy }} of {{ count($cron) }} healthy</x-ui.badge>
            </x-ui.card.action>
        </x-ui.card.header>
        <ul class="divide-y divide-line-sky px-6 py-2">
            @foreach ($cron as $command => $info)
                @php $state = $info['healthy'] ? 'ok' : ($info['last']?->status === 'failed' ? 'failed' : 'overdue'); @endphp
                <li class="flex items-center gap-3 py-2.5">
                    <span class="min-w-0 flex-1 truncate font-mono text-sm font-semibold text-ink" @if ($info['last']?->output) title="{{ \Illuminate\Support\Str::limit($info['last']->output, 200) }}" @endif>{{ $command }}</span>
                    <span class="shrink-0 text-xs text-ink-soft">{{ $info['last'] ? $info['last']->started_at->diffForHumans(['short' => true]) : 'Never run' }}</span>
                    <x-ui.badge :variant="['ok' => 'success', 'failed' => 'danger', 'overdue' => 'warning'][$state]" dot class="w-20 justify-center">{{ ['ok' => 'OK', 'failed' => 'Failed', 'overdue' => 'Overdue'][$state] }}</x-ui.badge>
                </li>
            @endforeach
            @if ($canServices)
            <li class="flex items-center gap-3 py-2.5">
                <span class="min-w-0 flex-1 text-sm">Hosting accounts that failed to provision or change</span>
                <a href="{{ route('admin.services', ['errors' => 1]) }}" class="rounded-full focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30"><x-ui.badge :variant="$provisioningErrors ? 'danger' : 'success'" dot class="w-20 justify-center">{{ $provisioningErrors }}</x-ui.badge></a>
            </li>
            @endif
            @if ($staff->hasPermission('domains.view'))
            <li class="flex items-center gap-3 py-2.5">
                <span class="min-w-0 flex-1 text-sm">Domains with a registrar error</span>
                <a href="{{ route('admin.domains', ['errors' => 1]) }}" class="rounded-full focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30"><x-ui.badge :variant="$domainErrors ? 'danger' : 'success'" dot class="w-20 justify-center">{{ $domainErrors }}</x-ui.badge></a>
            </li>
            @endif
        </ul>
        @if ($neverRun)
            <p class="border-t border-line-sky px-6 py-3 text-xs">Never run? Check the server cron runs <code class="font-mono text-ink">php artisan schedule:run</code> every minute.</p>
        @endif
    </x-ui.card>

    @if ($staff->hasPermission('tickets.view'))
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-waiting" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title as="h2" id="h-waiting">Tickets waiting longest</x-ui.card.title>
            <x-ui.card.description>Oldest first, so nobody waits too long.</x-ui.card.description>
            <x-ui.card.action><x-ui.button variant="secondary" size="sm" :href="route('admin.tickets')">All tickets</x-ui.button></x-ui.card.action>
        </x-ui.card.header>
        <div class="p-4">
            @forelse ($waitingTickets as $ticket)
                <a href="{{ route('admin.tickets.show', $ticket) }}" class="flex items-center justify-between gap-3 rounded-lg px-3 py-2.5 transition-colors hover:bg-ice">
                    <span class="flex min-w-0 items-center gap-3">
                        <x-ui.avatar :name="$ticket->requesterName()" size="sm" variant="soft" />
                        <span class="min-w-0"><span class="block truncate text-sm font-semibold text-ink">#{{ $ticket->number }} {{ $ticket->subject }}</span><span class="block truncate text-xs">{{ $ticket->requesterName() }} · {{ $ticket->last_reply_at?->diffForHumans() }}</span></span>
                    </span>
                    <x-status :status="$ticket->status" />
                </a>
            @empty
                <x-ui.empty-state icon="circle-check" title="Inbox zero" description="No ticket is waiting for a reply." class="border-0 py-8" />
            @endforelse
        </div>
    </x-ui.card>
    @endif
</div>

@if ($staff->hasPermission('audit.view'))
    <x-ui.card as="section" class="mt-6" aria-labelledby="h-recent" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title as="h2" id="h-recent">Recent activity</x-ui.card.title>
            <x-ui.card.description>The last staff, client and system actions.</x-ui.card.description>
            <x-ui.card.action><x-ui.button variant="secondary" size="sm" :href="route('admin.audit')">Audit log</x-ui.button></x-ui.card.action>
        </x-ui.card.header>
        @include('admin.partials.audit-table', ['logs' => $recent, 'flush' => true])
    </x-ui.card>
@endif
@endsection
