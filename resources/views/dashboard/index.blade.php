@extends('layouts.client', ['title' => 'Dashboard overview'])

@php
    $groupIcon = ['vps' => 'cpu', 'cloud' => 'cloud', 'email' => 'mail', 'ssl' => 'lock', 'wordpress' => 'layout-template', 'reseller' => 'users', 'ai' => 'sparkles'];
    $panelName = ['cpanel' => 'cPanel', 'directadmin' => 'DirectAdmin'];
    $payCurrency = $unpaidTotals->has($billingCurrency) ? $billingCurrency : $unpaidTotals->keys()->first();
    $quick = [
        [route('dashboard.order'), 'Order a service', 'Hosting, VPS, email', 'plus'],
        [route('domains.index'), 'Register a domain', 'Search 50+ extensions', 'globe'],
        [route('dashboard.vps'), 'KVM VPS', 'Power, console & OS', 'cpu'],
        [route('dashboard.invoices'), 'Billing', 'GST invoices and payments', 'receipt-indian-rupee'],
        [route('dashboard.wallet'), 'Wallet', 'Balance and top-ups', 'wallet'],
        [route('dashboard.tickets.create'), 'Get support', 'Open a ticket, 24/7', 'life-buoy'],
    ];
@endphp

@section('client')
<x-ui.page-header :title="'Hello, '.\Illuminate\Support\Str::before($user->name.' ', ' ')"
                  :description="now()->format('l, j F Y').'. Here\'s what\'s happening across your hosting, domains and billing.'">
    <x-slot:actions>
        <x-ui.button variant="outline" icon="message-square-plus" :href="route('dashboard.tickets.create')">Open a ticket</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@if (! $user->hasBillingAddress())
    <x-ui.alert variant="warning" title="Add your billing address" class="mb-6">
        We need it to issue GST invoices.
        <x-slot:actions><x-ui.button size="sm" variant="outline" :href="route('dashboard.account')">Add address</x-ui.button></x-slot:actions>
    </x-ui.alert>
@endif

{{-- ============================== KPI TILES ============================== --}}
<section aria-label="Account summary" class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4 max-sm:[&_[data-slot=stat]]:p-4 max-sm:[&_[data-slot=stat]_.text-3xl]:text-2xl max-sm:[&_[data-slot=stat]>svg]:hidden">
    <x-ui.stat label="Active services" :value="$kpi['services']" icon="server" :href="route('dashboard.services')"
               :tone="$kpi['suspended'] ? 'danger' : 'cobalt'"
               :hint="$kpi['suspended'] ? $kpi['suspended'].' suspended' : ($kpi['services'] ? 'All running' : 'Nothing hosted yet')" />
    <x-ui.stat label="Active domains" :value="$kpi['domains']" icon="globe" tone="indigo" :href="route('dashboard.domains')"
               :hint="$kpi['expiring'] ? $kpi['expiring'].' expiring soon' : 'None expiring in 30 days'" />
    <x-ui.stat label="Unpaid invoices" :value="$kpi['unpaid']" icon="receipt-indian-rupee" :href="route('dashboard.invoices')"
               :tone="$kpi['overdue'] ? 'danger' : ($kpi['unpaid'] ? 'amber' : 'emerald')"
               :hint="$kpi['overdue'] ? $kpi['overdue'].' overdue' : ($kpi['unpaid'] ? 'Awaiting payment' : 'All paid up')" />
    <x-ui.stat label="Open tickets" :value="$kpi['tickets']" icon="life-buoy" :href="route('dashboard.tickets')"
               :hint="$kpi['awaiting'] ? $kpi['awaiting'].' new '.\Illuminate\Support\Str::plural('reply', $kpi['awaiting']) : 'Support replies 24/7'" />
</section>

{{-- ============================== PAY ALL ============================== --}}
@if ($kpi['unpaid'])
    <section aria-labelledby="h-pay-all" class="mt-4 flex flex-col gap-4 rounded-xl border border-cobalt/20 bg-paper p-5 shadow-[var(--shadow-card)] sm:flex-row sm:items-center">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="zap" class="size-5" /></span>
        <div class="min-w-0 flex-1">
            <h2 id="h-pay-all" class="font-display text-base font-semibold text-ink">
                {{ $kpi['unpaid'] }} unpaid {{ \Illuminate\Support\Str::plural('invoice', $kpi['unpaid']) }}
                @if ($kpi['overdue'])<x-ui.badge variant="danger" dot class="ml-1 align-middle">{{ $kpi['overdue'] }} overdue</x-ui.badge>@endif
            </h2>
            <p class="mt-0.5 flex flex-wrap items-center gap-x-2 text-sm">
                Total due
                @foreach ($unpaidTotals as $code => $sum)
                    <x-money :amount="$sum" :currency="$code" class="font-semibold text-ink" />@unless ($loop->last)<span aria-hidden="true">+</span>@endunless
                @endforeach
                <span>· services keep running when you pay on time.</span>
            </p>
        </div>
        <form method="POST" action="{{ route('dashboard.invoices.pay-all') }}" class="shrink-0">
            @csrf
            <input type="hidden" name="currency" value="{{ $payCurrency }}">
            <x-ui.button variant="primary" icon="zap" class="w-full sm:w-auto">{{ $kpi['unpaid'] > 1 ? 'Pay all' : 'Pay now' }}</x-ui.button>
        </form>
    </section>
@endif

{{-- ============================== QUICK ACTIONS ============================== --}}
<section aria-labelledby="h-quick" class="mt-8">
    <h2 id="h-quick" class="font-display text-lg font-semibold text-ink">Quick actions</h2>
    <ul class="mt-3 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
        @foreach ($quick as [$url, $label, $help, $icon])
            <li class="min-w-0">
                <a href="{{ $url }}" class="group flex h-full flex-col gap-2 rounded-xl border border-line-sky bg-paper p-4 shadow-xs transition-[border-color,box-shadow] hover:border-cobalt/40 hover:shadow-[var(--shadow-card)]">
                    <span class="grid size-8 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-4" /></span>
                    <span class="text-sm font-semibold text-ink group-hover:text-cobalt">{{ $label }}</span>
                    <span class="text-xs text-ink-soft">{{ $help }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</section>

{{-- ============================== SERVICES ============================== --}}
<x-ui.card as="section" class="mt-8" aria-labelledby="h-services">
    <x-ui.card.header border>
        <x-ui.card.title id="h-services">Your services</x-ui.card.title>
        <x-ui.card.description>One-click control panel and webmail login, renewals and VPS controls.</x-ui.card.description>
        <x-ui.card.action><x-ui.button variant="ghost" size="sm" icon-right="arrow-right" :href="route('dashboard.services')"><span class="max-sm:sr-only">All services</span></x-ui.button></x-ui.card.action>
    </x-ui.card.header>
    @if ($services->isEmpty())
        <x-ui.empty-state icon="server" title="No hosting yet" description="Pick a plan and we'll set it up in minutes." class="m-6 border-line-sky">
            <x-ui.button variant="primary" icon="plus" :href="route('dashboard.order')">Order a service</x-ui.button>
        </x-ui.empty-state>
    @else
        <ul class="divide-y divide-line-sky">
            @foreach ($services as $service)
                @php $panel = $panelName[$service->server?->module] ?? 'control panel'; @endphp
                <li class="flex flex-col gap-4 px-6 py-4 lg:flex-row lg:items-center">
                    <div class="flex min-w-0 flex-1 items-start gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$groupIcon[$service->group] ?? 'server'" class="size-5" /></span>
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('dashboard.services.show', $service) }}" class="truncate font-semibold text-ink hover:text-cobalt">{{ $service->name() }}</a>
                                <x-status :status="$service->status" />
                            </p>
                            <p class="truncate text-sm">
                                {{ $service->domain ?: 'No domain set' }} ·
                                @if ($service->next_due_at)Renews {{ $service->next_due_at->format('j M Y') }} · {{ $service->cycleLabel() }}@else{{ $service->cycleLabel() }}@endif
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2 lg:justify-end">
                        @if ($service->hasVpsControl())
                            <x-ui.button size="sm" icon="terminal" :href="route('dashboard.vps.show', $service)">Manage VPS</x-ui.button>
                        @endif
                        @if ($service->status === 'active' && $service->hasPanel())
                            <form method="POST" action="{{ route('dashboard.services.sso', $service) }}" target="_blank" data-no-busy>
                                @csrf<input type="hidden" name="target" value="panel">
                                <x-ui.button size="sm" icon="log-in">Login to {{ $panel }}</x-ui.button>
                            </form>
                            <form method="POST" action="{{ route('dashboard.services.sso', $service) }}" target="_blank" data-no-busy>
                                @csrf<input type="hidden" name="target" value="webmail">
                                <x-ui.button size="sm" variant="outline" icon="mail">Login to Webmail</x-ui.button>
                            </form>
                        @endif
                        <x-ui.button size="sm" variant="secondary" :href="route('dashboard.services.show', $service)">Manage<span class="sr-only"> {{ $service->name() }}</span></x-ui.button>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-ui.card>

<div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
    {{-- ============================== DOMAIN QUICK RENEW ============================== --}}
    <x-ui.card as="section" class="min-w-0 xl:col-span-2" aria-labelledby="h-renew-domains">
        <x-ui.card.header border>
            <x-ui.card.title id="h-renew-domains">Domain quick renew</x-ui.card.title>
            <x-ui.card.description>Domains expiring in the next 60 days.</x-ui.card.description>
            <x-ui.card.action><x-ui.button variant="ghost" size="sm" icon="search" :href="route('domains.index')"><span class="max-sm:sr-only">Register a new domain</span></x-ui.button></x-ui.card.action>
        </x-ui.card.header>
        <ul class="divide-y divide-line-sky">
            @forelse ($renewable as $domain)
                @php $open = $domain->openInvoice(); @endphp
                <li class="flex flex-wrap items-center gap-x-4 gap-y-3 px-6 py-4">
                    <div class="min-w-0 flex-1 basis-56">
                        <a href="{{ route('dashboard.domains.show', $domain) }}" class="block truncate font-semibold text-ink hover:text-cobalt">{{ $domain->name }}</a>
                        <p class="text-sm">
                            @if ($domain->status === 'expired')<span class="font-semibold text-danger">Expired {{ $domain->expires_at->format('j M Y') }}</span>
                            @else Expires {{ $domain->expires_at->format('j M Y') }} ({{ $domain->expires_at->diffForHumans() }})@endif
                            · auto-renew {{ $domain->auto_renew ? 'on' : 'off' }}
                        </p>
                    </div>
                    <p class="text-sm"><x-money :amount="$domain->recurring_amount" :currency="$domain->currency" class="font-semibold text-ink" />/yr <span class="text-ink-soft">+ tax</span></p>
                    @if ($open)
                        <x-ui.button size="sm" variant="outline" :href="route('dashboard.invoices.show', $open)">Pay renewal<span class="sr-only"> {{ $domain->name }}</span></x-ui.button>
                    @else
                        <form method="POST" action="{{ route('dashboard.domains.renew', $domain) }}">
                            @csrf<input type="hidden" name="years" value="1">
                            <x-ui.button size="sm" variant="secondary" icon="refresh-cw">Renew 1 year<span class="sr-only"> {{ $domain->name }}</span></x-ui.button>
                        </form>
                    @endif
                </li>
            @empty
                <li class="flex items-center gap-2 px-6 py-5 text-sm"><x-lucide name="circle-check" class="size-5 text-emerald" />No domains expire in the next 60 days.</li>
            @endforelse
        </ul>
    </x-ui.card>

    {{-- ============================== RECENT INVOICES ============================== --}}
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-invoices">
        <x-ui.card.header border>
            <x-ui.card.title id="h-invoices">Recent invoices</x-ui.card.title>
            <x-ui.card.action><x-ui.button variant="ghost" size="sm" icon-right="arrow-right" :href="route('dashboard.invoices')"><span class="max-sm:sr-only">All invoices</span></x-ui.button></x-ui.card.action>
        </x-ui.card.header>
        <x-ui.table flush :empty="$invoices->isEmpty()" empty-title="No invoices yet" empty-text="Your first invoice appears when you place an order." empty-icon="receipt-indian-rupee" label="Recent invoices">
            <x-slot:head><th scope="col">Invoice</th><th scope="col">Status</th><th scope="col" class="num">Total</th></x-slot:head>
            @foreach ($invoices as $invoice)
                <tr>
                    <td>
                        <a href="{{ route('dashboard.invoices.show', $invoice) }}" class="font-semibold text-ink hover:text-cobalt">{{ $invoice->displayNumber() }}</a>
                        <span class="block text-xs">{{ $invoice->isPaid() ? 'Paid '.$invoice->paid_at?->format('j M Y') : 'Due '.$invoice->due_at->format('j M Y') }}</span>
                    </td>
                    <td><x-status :status="$invoice->status" /></td>
                    <td class="num font-semibold text-ink"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td>
                </tr>
            @endforeach
        </x-ui.table>
    </x-ui.card>

    {{-- ============================== RECENT TICKETS ============================== --}}
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-tickets">
        <x-ui.card.header border>
            <x-ui.card.title id="h-tickets">Recent tickets</x-ui.card.title>
            <x-ui.card.action><x-ui.button variant="ghost" size="sm" icon-right="arrow-right" :href="route('dashboard.tickets')"><span class="max-sm:sr-only">All tickets</span></x-ui.button></x-ui.card.action>
        </x-ui.card.header>
        @if ($tickets->isEmpty())
            <x-ui.empty-state icon="life-buoy" title="No tickets" description="Need a hand? Our team replies 24/7." class="m-6 border-line-sky">
                <x-ui.button variant="outline" icon="message-square-plus" :href="route('dashboard.tickets.create')">Open a ticket</x-ui.button>
            </x-ui.empty-state>
        @else
            <ul class="divide-y divide-line-sky">
                @foreach ($tickets as $ticket)
                    <li>
                        <a href="{{ route('dashboard.tickets.show', $ticket) }}" class="flex items-center justify-between gap-4 px-6 py-3.5 hover:bg-ice/60">
                            <span class="min-w-0"><span class="block truncate font-semibold text-ink">#{{ $ticket->number }} {{ $ticket->subject }}</span><span class="text-sm">{{ $ticket->departmentName() }} · {{ $ticket->last_reply_at?->diffForHumans() }}</span></span>
                            <x-status :status="$ticket->status" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
</div>
@endsection
