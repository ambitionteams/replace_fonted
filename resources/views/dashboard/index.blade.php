@extends('layouts.dashboard', ['title' => 'Client area'])

@section('dashboard')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold sm:text-4xl">Hello, {{ \Illuminate\Support\Str::before($user->name, ' ') }}</h1>
        <p class="mt-1">Everything you host with us, in one place.</p>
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

<dl class="mt-8 grid grid-cols-2 gap-4 xl:grid-cols-4">
    @foreach ([
        ['services', 'Active services', 'server', 'dashboard.services'],
        ['domains', 'Domains', 'globe', 'dashboard.domains'],
        ['unpaid', 'Unpaid invoices', 'receipt-indian-rupee', 'dashboard.invoices'],
        ['tickets', 'Open tickets', 'life-buoy', 'dashboard.tickets'],
    ] as [$key, $label, $icon, $route])
        <a href="{{ route($route) }}" class="card flex items-center gap-4 p-5 transition hover:border-cobalt">
            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-5" /></span>
            <span><dt class="text-sm text-ink-soft">{{ $label }}</dt><dd class="font-display text-2xl font-bold text-ink">{{ $counts[$key] }}</dd></span>
        </a>
    @endforeach
</dl>

<div class="mt-8 grid grid-cols-1 gap-6 xl:grid-cols-2">
    <section class="card p-6" aria-labelledby="h-unpaid">
        <h2 id="h-unpaid" class="text-xl font-bold">Invoices to pay</h2>
        @forelse ($unpaid as $invoice)
            <a href="{{ route('dashboard.invoices.show', $invoice) }}" class="mt-4 flex items-center justify-between gap-4 rounded-[var(--radius-control)] border border-line-sky px-4 py-3 hover:border-cobalt">
                <span><span class="block font-semibold text-ink">{{ $invoice->displayNumber() }}</span><span class="text-sm">Due {{ $invoice->due_at->format('j M Y') }}</span></span>
                <span class="text-right"><x-money :amount="$invoice->total" :currency="$invoice->currency" class="font-bold text-ink" /><br><x-status :status="$invoice->status" /></span>
            </a>
        @empty
            <p class="mt-3 flex items-center gap-2"><x-lucide name="circle-check" class="size-5 text-emerald" />You're all paid up.</p>
        @endforelse
    </section>

    <section class="card p-6" aria-labelledby="h-renew">
        <h2 id="h-renew" class="text-xl font-bold">Renewing in the next 30 days</h2>
        @forelse ($renewals as $service)
            <a href="{{ route('dashboard.services.show', $service) }}" class="mt-4 flex items-center justify-between gap-4 rounded-[var(--radius-control)] border border-line-sky px-4 py-3 hover:border-cobalt">
                <span class="min-w-0"><span class="block truncate font-semibold text-ink">{{ $service->name() }}</span><span class="text-sm">{{ $service->domain ?: 'No domain set' }}</span></span>
                <span class="shrink-0 text-sm font-semibold text-ink">{{ $service->next_due_at->format('j M Y') }}</span>
            </a>
        @empty
            @if ($expiring->isEmpty())<p class="mt-3">Nothing renews in the next 30 days.</p>@endif
        @endforelse
        @foreach ($expiring as $domain)
            <a href="{{ route('dashboard.domains.show', $domain) }}" class="mt-4 flex items-center justify-between gap-4 rounded-[var(--radius-control)] border border-line-sky px-4 py-3 hover:border-cobalt">
                <span class="min-w-0"><span class="block truncate font-semibold text-ink">{{ $domain->name }}</span><span class="text-sm">Domain{{ $domain->auto_renew ? ', auto-renew on' : ', auto-renew off' }}</span></span>
                <span class="shrink-0 text-sm font-semibold text-ink">{{ $domain->expires_at->format('j M Y') }}</span>
            </a>
        @endforeach
    </section>

    <section class="card p-6 xl:col-span-2" aria-labelledby="h-tickets">
        <div class="flex items-center justify-between gap-4">
            <h2 id="h-tickets" class="text-xl font-bold">Open support tickets</h2>
            <a href="{{ route('dashboard.tickets') }}" class="text-sm font-semibold text-cobalt hover:underline">All tickets</a>
        </div>
        @forelse ($tickets as $ticket)
            <a href="{{ route('dashboard.tickets.show', $ticket) }}" class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius-control)] border border-line-sky px-4 py-3 hover:border-cobalt">
                <span class="min-w-0"><span class="block truncate font-semibold text-ink">#{{ $ticket->number }} {{ $ticket->subject }}</span><span class="text-sm">{{ $ticket->departmentName() }}, updated {{ $ticket->last_reply_at?->diffForHumans() }}</span></span>
                <x-status :status="$ticket->status" />
            </a>
        @empty
            <p class="mt-3">No open tickets. Need a hand? <a href="{{ route('dashboard.tickets.create') }}" class="font-semibold text-cobalt hover:underline">Open a ticket</a>.</p>
        @endforelse
    </section>
</div>

@if ($counts['services'] === 0)
    <div class="mt-8 flex flex-wrap items-center justify-between gap-4 rounded-[var(--radius-panel)] border border-line-sky bg-paper px-6 py-5">
        <p class="font-semibold text-ink">Ready to launch something new?</p>
        <div class="flex flex-wrap gap-3"><a href="{{ route('hosting.shared') }}" class="btn-primary">Browse hosting plans</a><a href="{{ route('domains.index') }}" class="btn-outline">Find a domain</a></div>
    </div>
@endif
@endsection
