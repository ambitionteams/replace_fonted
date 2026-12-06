@extends('layouts.client', ['title' => 'Dashboard overview'])

@php
    $groupIcon = ['vps' => 'cpu', 'cloud' => 'cloud', 'email' => 'mail', 'ssl' => 'lock', 'wordpress' => 'layout-template', 'reseller' => 'users', 'ai' => 'sparkles'];
    $panelName = ['cpanel' => 'cPanel', 'directadmin' => 'DirectAdmin'];
@endphp

@section('client')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="text-sm">{{ now()->format('l, j F Y') }}</p>
        <h1 class="mt-1 text-3xl font-bold sm:text-4xl">Hello, {{ \Illuminate\Support\Str::before($user->name.' ', ' ') }}</h1>
        <p class="mt-1">Here's what's happening across your hosting, domains and billing.</p>
    </div>
    <a href="{{ route('dashboard.tickets.create') }}" class="btn-outline"><x-lucide name="message-square-plus" class="size-4" />Open a ticket</a>
</div>

@if (! $user->hasBillingAddress())
    <div class="mt-6 flex flex-wrap items-center gap-3 rounded-[var(--radius-panel)] border border-amber/40 bg-amber-tint px-5 py-4 text-amber-strong">
        <x-lucide name="triangle-alert" class="size-5 shrink-0" />
        <p class="flex-1 font-medium">Add your billing address so we can issue GST invoices.</p>
        <a href="{{ route('dashboard.account') }}" class="font-semibold underline underline-offset-2">Add address</a>
    </div>
@endif

{{-- ============================== KPI CARDS ============================== --}}
<section aria-label="Account summary" class="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <article class="card flex flex-col p-5">
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-sans text-sm font-semibold text-ink-soft">Active services</h2>
            <span class="grid size-9 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide name="server" class="size-4.5" /></span>
        </div>
        <p class="mt-2 font-display text-3xl font-bold text-ink">{{ $kpi['services'] }}</p>
        <p class="mt-2">
            @if ($kpi['suspended'])<span class="pill-bad"><span class="pill-dot"></span>{{ $kpi['suspended'] }} suspended</span>
            @elseif ($kpi['services'])<span class="pill-good"><span class="pill-dot"></span>All running</span>
            @else<span class="text-sm">Nothing hosted yet.</span>@endif
        </p>
        <a href="{{ route('dashboard.services') }}" class="mt-auto pt-4 text-sm font-semibold text-cobalt hover:underline">View services</a>
    </article>

    <article class="card flex flex-col p-5">
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-sans text-sm font-semibold text-ink-soft">Active domains</h2>
            <span class="grid size-9 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide name="globe" class="size-4.5" /></span>
        </div>
        <p class="mt-2 font-display text-3xl font-bold text-ink">{{ $kpi['domains'] }}</p>
        <p class="mt-2">
            @if ($kpi['expiring'])<a href="#h-renew-domains" class="pill-warn hover:underline"><span class="pill-dot"></span>{{ $kpi['expiring'] }} expiring soon</a>
            @else<span class="text-sm">None expiring in 30 days.</span>@endif
        </p>
        <a href="{{ route('dashboard.domains') }}" class="mt-auto pt-4 text-sm font-semibold text-cobalt hover:underline">Manage domains</a>
    </article>

    <article class="card flex flex-col p-5">
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-sans text-sm font-semibold text-ink-soft">Unpaid invoices</h2>
            <span class="grid size-9 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide name="receipt-indian-rupee" class="size-4.5" /></span>
        </div>
        <p class="mt-2 font-display text-3xl font-bold text-ink">{{ $kpi['unpaid'] }}</p>
        <p class="mt-2 flex flex-wrap items-center gap-2">
            @forelse ($unpaidTotals as $code => $sum)
                <x-money :amount="$sum" :currency="$code" class="font-semibold text-ink" />
            @empty
                <span class="pill-good"><span class="pill-dot"></span>All paid up</span>
            @endforelse
            @if ($kpi['overdue'])<span class="pill-bad"><span class="pill-dot"></span>{{ $kpi['overdue'] }} overdue</span>@endif
        </p>
        <div class="mt-auto pt-4">
            @if ($kpi['unpaid'])
                <form method="POST" action="{{ route('dashboard.invoices.pay-all') }}">
                    @csrf
                    <input type="hidden" name="currency" value="{{ $unpaidTotals->has($billingCurrency) ? $billingCurrency : $unpaidTotals->keys()->first() }}">
                    <button class="btn-primary w-full py-2.5 text-sm"><x-lucide name="zap" class="size-4" />{{ $kpi['unpaid'] > 1 ? 'Pay all' : 'Pay now' }}</button>
                </form>
            @else
                <a href="{{ route('dashboard.invoices') }}" class="text-sm font-semibold text-cobalt hover:underline">Billing history</a>
            @endif
        </div>
    </article>

    <article class="card flex flex-col p-5">
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-sans text-sm font-semibold text-ink-soft">Open tickets</h2>
            <span class="grid size-9 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide name="life-buoy" class="size-4.5" /></span>
        </div>
        <p class="mt-2 font-display text-3xl font-bold text-ink">{{ $kpi['tickets'] }}</p>
        <p class="mt-2">
            @if ($kpi['awaiting'])<span class="pill-info"><span class="pill-dot"></span>{{ $kpi['awaiting'] }} new {{ \Illuminate\Support\Str::plural('reply', $kpi['awaiting']) }}</span>
            @else<span class="text-sm">Support replies 24/7.</span>@endif
        </p>
        <a href="{{ route('dashboard.tickets') }}" class="mt-auto pt-4 text-sm font-semibold text-cobalt hover:underline">View tickets</a>
    </article>
</section>

{{-- ============================== SERVICES QUICK ACTIONS ============================== --}}
<section class="mt-10" aria-labelledby="h-services">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="h-services" class="text-xl font-bold">Your services</h2>
        <a href="{{ route('dashboard.services') }}" class="text-sm font-semibold text-cobalt hover:underline">All services</a>
    </div>
    @if ($services->isEmpty())
        <div class="card mt-4 flex flex-wrap items-center justify-between gap-4 p-6">
            <p>You have no hosting yet. Pick a plan and we'll set it up in minutes.</p>
            <a href="{{ route('dashboard.order') }}" class="btn-primary"><x-lucide name="plus" class="size-4" />Order a service</a>
        </div>
    @else
        <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($services as $service)
                @php $panel = $panelName[$service->server?->module] ?? 'control panel'; @endphp
                <article class="card flex min-w-0 flex-col p-5">
                    <div class="flex items-start gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$groupIcon[$service->group] ?? 'server'" class="size-5" /></span>
                        <div class="min-w-0 flex-1">
                            <h3 class="truncate font-sans text-base font-semibold text-ink">{{ $service->name() }}</h3>
                            <p class="truncate text-sm">{{ $service->domain ?: 'No domain set' }}</p>
                        </div>
                        <x-status :status="$service->status" />
                    </div>
                    <p class="mt-3 text-sm">
                        @if ($service->next_due_at)Renews {{ $service->next_due_at->format('j M Y') }} · {{ $service->cycleLabel() }}@else{{ $service->cycleLabel() }}@endif
                    </p>
                    <div class="mt-auto flex flex-wrap gap-2 pt-4">
                        @if ($service->hasVpsControl())
                            <a href="{{ route('dashboard.vps.show', $service) }}" class="btn-primary px-3 py-2 text-sm"><x-lucide name="terminal" class="size-4" />Manage VPS</a>
                        @endif
                        @if ($service->status === 'active' && $service->hasPanel())
                            <form method="POST" action="{{ route('dashboard.services.sso', $service) }}" target="_blank">
                                @csrf<input type="hidden" name="target" value="panel">
                                <button class="btn-primary px-3 py-2 text-sm"><x-lucide name="log-in" class="size-4" />Login to {{ $panel }}</button>
                            </form>
                            <form method="POST" action="{{ route('dashboard.services.sso', $service) }}" target="_blank">
                                @csrf<input type="hidden" name="target" value="webmail">
                                <button class="btn-outline px-3 py-2 text-sm"><x-lucide name="mail" class="size-4" />Login to Webmail</button>
                            </form>
                        @endif
                        <a href="{{ route('dashboard.services.show', $service) }}" class="btn-soft px-3 py-2 text-sm">Manage</a>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>

<div class="mt-10 grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
    {{-- ============================== DOMAIN QUICK-RENEW ============================== --}}
    <section class="card min-w-0 p-6 xl:col-span-2" aria-labelledby="h-renew-domains">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="h-renew-domains" class="text-xl font-bold">Domain quick renew</h2>
            <a href="{{ route('domains.index') }}" class="text-sm font-semibold text-cobalt hover:underline">Register a new domain</a>
        </div>
        @forelse ($renewable as $domain)
            @php $open = $domain->openInvoice(); @endphp
            <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-3 rounded-[var(--radius-control)] border border-line-sky px-4 py-3">
                <div class="min-w-0 flex-1">
                    <a href="{{ route('dashboard.domains.show', $domain) }}" class="block truncate font-semibold text-ink hover:text-cobalt">{{ $domain->name }}</a>
                    <p class="text-sm">
                        @if ($domain->status === 'expired')<span class="font-semibold text-danger">Expired {{ $domain->expires_at->format('j M Y') }}</span>
                        @else Expires {{ $domain->expires_at->format('j M Y') }} ({{ $domain->expires_at->diffForHumans() }})@endif
                        · auto-renew {{ $domain->auto_renew ? 'on' : 'off' }}
                    </p>
                </div>
                <p class="text-sm"><x-money :amount="$domain->recurring_amount" :currency="$domain->currency" class="font-semibold text-ink" />/yr <span class="text-ink-soft">+ tax</span></p>
                @if ($open)
                    <a href="{{ route('dashboard.invoices.show', $open) }}" class="btn-outline px-3 py-2 text-sm">Pay renewal</a>
                @else
                    <form method="POST" action="{{ route('dashboard.domains.renew', $domain) }}">
                        @csrf<input type="hidden" name="years" value="1">
                        <button class="btn-soft px-3 py-2 text-sm"><x-lucide name="refresh-cw" class="size-4" />Renew 1 year<span class="sr-only"> {{ $domain->name }}</span></button>
                    </form>
                @endif
            </div>
        @empty
            <p class="mt-3 flex items-center gap-2"><x-lucide name="circle-check" class="size-5 text-emerald" />No domains expire in the next 60 days.</p>
        @endforelse
    </section>

    {{-- ============================== RECENT INVOICES ============================== --}}
    <section class="card min-w-0 p-6" aria-labelledby="h-invoices">
        <div class="flex items-center justify-between gap-3">
            <h2 id="h-invoices" class="text-xl font-bold">Recent invoices</h2>
            <a href="{{ route('dashboard.invoices') }}" class="text-sm font-semibold text-cobalt hover:underline">All invoices</a>
        </div>
        <ul class="mt-3 divide-y divide-line-sky">
            @forelse ($invoices as $invoice)
                <li>
                    <a href="{{ route('dashboard.invoices.show', $invoice) }}" class="flex items-center justify-between gap-4 py-3 hover:text-cobalt">
                        <span class="min-w-0"><span class="block truncate font-semibold text-ink">{{ $invoice->displayNumber() }}</span><span class="text-sm">{{ $invoice->isPaid() ? 'Paid '.$invoice->paid_at?->format('j M Y') : 'Due '.$invoice->due_at->format('j M Y') }}</span></span>
                        <span class="shrink-0 text-right"><x-money :amount="$invoice->total" :currency="$invoice->currency" class="block font-semibold text-ink" /><x-status :status="$invoice->status" /></span>
                    </a>
                </li>
            @empty
                <li class="py-3">No invoices yet.</li>
            @endforelse
        </ul>
    </section>

    {{-- ============================== RECENT TICKETS ============================== --}}
    <section class="card min-w-0 p-6" aria-labelledby="h-tickets">
        <div class="flex items-center justify-between gap-3">
            <h2 id="h-tickets" class="text-xl font-bold">Recent tickets</h2>
            <a href="{{ route('dashboard.tickets') }}" class="text-sm font-semibold text-cobalt hover:underline">All tickets</a>
        </div>
        <ul class="mt-3 divide-y divide-line-sky">
            @forelse ($tickets as $ticket)
                <li>
                    <a href="{{ route('dashboard.tickets.show', $ticket) }}" class="flex items-center justify-between gap-4 py-3 hover:text-cobalt">
                        <span class="min-w-0"><span class="block truncate font-semibold text-ink">#{{ $ticket->number }} {{ $ticket->subject }}</span><span class="text-sm">{{ $ticket->departmentName() }} · {{ $ticket->last_reply_at?->diffForHumans() }}</span></span>
                        <x-status :status="$ticket->status" />
                    </a>
                </li>
            @empty
                <li class="py-3">No tickets. Need a hand? <a href="{{ route('dashboard.tickets.create') }}" class="font-semibold text-cobalt hover:underline">Open a ticket</a>.</li>
            @endforelse
        </ul>
    </section>
</div>
@endsection
