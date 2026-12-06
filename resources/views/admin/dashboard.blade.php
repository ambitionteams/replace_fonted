@extends('layouts.admin', ['title' => 'Overview'])

@section('admin')
<h1 class="text-3xl font-bold">Overview</h1>
<p class="mt-1">Revenue is shown per currency, including tax. Rupee and dollar totals are never added together.</p>

<section class="mt-8 grid grid-cols-1 gap-4 md:grid-cols-2" aria-label="Revenue">
    @foreach ($currencies as $code)
        @php $now = $thisMonth[$code] ?? null; $before = $lastMonth[$code] ?? null; $open = $unpaid[$code] ?? null; @endphp
        <article class="card p-6">
            <h2 class="text-sm font-semibold text-ink-soft">Revenue this month · {{ $code }}</h2>
            <p class="mt-2 text-3xl font-bold text-ink"><x-money :amount="$now->total ?? 0" :currency="$code" /></p>
            <dl class="mt-4 grid grid-cols-3 gap-3 text-sm">
                <div><dt>Before tax</dt><dd class="font-semibold text-ink"><x-money :amount="$now->net ?? 0" :currency="$code" /></dd></div>
                <div><dt>Last month</dt><dd class="font-semibold text-ink"><x-money :amount="$before->total ?? 0" :currency="$code" /></dd></div>
                <div><dt>Unpaid</dt><dd class="font-semibold text-ink"><x-money :amount="$open->total ?? 0" :currency="$code" /> <span class="font-normal">({{ $open->invoices ?? 0 }})</span></dd></div>
            </dl>
        </article>
    @endforeach
</section>

<section class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-6" aria-label="Totals">
    @foreach ([
        ['Active clients', $counts['clients'], 'users', route('admin.clients')],
        ['Active services', $counts['services'], 'server', route('admin.services')],
        ['Suspended', $counts['suspended'], 'pause-circle', route('admin.services', ['status' => 'suspended'])],
        ['Active domains', $counts['domains'], 'globe', route('admin.domains')],
        ['Tickets waiting', $counts['tickets'], 'life-buoy', route('admin.tickets')],
        ['Overdue invoices', $overdue, 'alarm-clock', route('admin.invoices', ['status' => 'overdue'])],
    ] as [$label, $value, $icon, $href])
        <a href="{{ $href }}" class="card block p-5 hover:border-cobalt">
            <span class="grid size-9 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-5" /></span>
            <p class="mt-3 text-2xl font-bold text-ink">{{ number_format($value) }}</p>
            <p class="text-sm">{{ $label }}</p>
        </a>
    @endforeach
</section>

<div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
    <section class="card p-6" aria-labelledby="h-health">
        <h2 id="h-health" class="text-xl font-bold">Automation health</h2>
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
            <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                <span class="text-sm">Hosting accounts that failed to provision or change</span>
                <a href="{{ route('admin.services', ['errors' => 1]) }}" class="{{ $provisioningErrors ? 'pill-bad' : 'pill-good' }}"><span class="pill-dot" aria-hidden="true"></span>{{ $provisioningErrors }}</a>
            </li>
            <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                <span class="text-sm">Domains with a registrar error</span>
                <a href="{{ route('admin.domains', ['errors' => 1]) }}" class="{{ $domainErrors ? 'pill-bad' : 'pill-good' }}"><span class="pill-dot" aria-hidden="true"></span>{{ $domainErrors }}</a>
            </li>
        </ul>
    </section>

    <section class="card p-6" aria-labelledby="h-waiting">
        <div class="flex items-center justify-between gap-3">
            <h2 id="h-waiting" class="text-xl font-bold">Tickets waiting longest</h2>
            <a href="{{ route('admin.tickets') }}" class="text-sm font-semibold text-cobalt hover:underline">All tickets</a>
        </div>
        @forelse ($waitingTickets as $ticket)
            <a href="{{ route('admin.tickets.show', $ticket) }}" class="mt-3 flex items-center justify-between gap-3 rounded-lg border border-line-sky px-4 py-3 hover:bg-ice">
                <span class="min-w-0"><span class="block truncate font-semibold text-ink">#{{ $ticket->number }} {{ $ticket->subject }}</span><span class="block truncate text-sm">{{ $ticket->user->name }} · {{ $ticket->last_reply_at?->diffForHumans() }}</span></span>
                <x-status :status="$ticket->status" />
            </a>
        @empty
            <p class="mt-4 text-sm">Nothing waiting. Nice.</p>
        @endforelse
    </section>
</div>

@if (auth()->user()->hasRole('admin'))
    <section class="card mt-6 p-6" aria-labelledby="h-recent">
        <div class="flex items-center justify-between gap-3">
            <h2 id="h-recent" class="text-xl font-bold">Recent activity</h2>
            <a href="{{ route('admin.audit') }}" class="text-sm font-semibold text-cobalt hover:underline">Audit log</a>
        </div>
        @include('admin.partials.audit-table', ['logs' => $recent])
    </section>
@endif
@endsection
