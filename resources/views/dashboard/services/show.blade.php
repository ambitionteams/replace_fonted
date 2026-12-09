@extends('layouts.client', ['title' => $service->name()])

@php
    $plan = $service->plan();
    $labels = config('ambition.spec_labels');
    $resourceLabels = config('ambition.resource_labels');
@endphp

@section('client')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('dashboard.services') }}" class="font-semibold text-cobalt hover:underline">My services</a> <span aria-hidden="true">/</span> {{ $service->name() }}</nav>

<div class="mt-3 flex flex-wrap items-start justify-between gap-4">
    <div class="min-w-0">
        <h1 class="text-3xl font-bold">{{ $service->name() }}</h1>
        <p class="mt-1 flex flex-wrap items-center gap-2"><x-status :status="$service->status" /> <span class="truncate">{{ $service->domain ?: 'No domain set' }}</span></p>
    </div>
    <a href="{{ route('dashboard.tickets.create', ['service' => $service->id]) }}" class="btn-outline"><x-lucide name="life-buoy" class="size-4" />Get help with this</a>
</div>

<div class="mt-8 grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
    <div class="space-y-6">
        <section class="card p-6" aria-labelledby="h-billing">
            <h2 id="h-billing" class="text-xl font-bold">Billing</h2>
            <dl class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div><dt class="text-sm">Billing period</dt><dd class="font-semibold text-ink">Every {{ $service->cycleLabel() }}</dd></div>
                <div><dt class="text-sm">Renewal price</dt><dd class="font-semibold text-ink"><x-money :amount="$service->recurring_amount" :currency="$service->currency" /> <span class="font-normal text-ink-soft">+ tax</span></dd></div>
                <div><dt class="text-sm">{{ $service->next_due_at ? 'Next renewal' : 'Status' }}</dt><dd class="font-semibold text-ink">{{ $service->next_due_at?->format('j M Y') ?? 'Activates when paid' }}</dd></div>
            </dl>
            @if ($openInvoice)
                <p class="mt-5 flex flex-wrap items-center gap-3 rounded-[var(--radius-control)] bg-amber-tint px-4 py-3 text-sm font-medium text-amber-strong">
                    <x-lucide name="receipt-indian-rupee" class="size-4" /> Invoice {{ $openInvoice->displayNumber() }} is waiting for payment.
                    <a href="{{ route('dashboard.invoices.show', $openInvoice) }}" class="font-semibold underline underline-offset-2">View and pay</a>
                </p>
            @endif
            @if (in_array($service->status, ['active', 'suspended'], true) && $service->isRecurring())
                <form method="POST" action="{{ route('dashboard.services.renew', $service) }}" class="mt-5">
                    @csrf
                    <button class="btn-primary"><x-lucide name="refresh-cw" class="size-4" />Renew for {{ $service->cycleLabel() }}</button>
                </form>
            @endif
        </section>

        <x-billing-summary :record="$service" :tax="true" heading="Billing summary" />

        @if ($plan && ($plan['resources'] ?? []))
            <section class="card p-6" aria-labelledby="h-specs">
                <h2 id="h-specs" class="text-xl font-bold">Plan specs</h2>
                <dl class="mt-4 grid grid-cols-1 gap-x-6 sm:grid-cols-2">
                    @foreach ($plan['resources'] as $key => $value)
                        @php [$label, $icon] = $resourceLabels[$key] ?? [ucfirst($key), 'circle-dot']; @endphp
                        <div class="flex items-center gap-3 border-b border-line-sky py-3">
                            <span class="grid size-8 shrink-0 place-items-center rounded-md bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-4" /></span>
                            <dt class="min-w-0 flex-1 text-sm">{{ $label }}</dt>
                            <dd class="text-right text-sm font-semibold text-ink">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @elseif ($plan && $plan['specs'])
            <section class="card p-6" aria-labelledby="h-specs">
                <h2 id="h-specs" class="text-xl font-bold">Plan specs</h2>
                <dl class="mt-4 divide-y divide-line-sky">
                    @foreach ($plan['specs'] as $key => $value)
                        <div class="flex justify-between gap-4 py-2.5 text-sm"><dt>{{ $labels[$key] ?? ucfirst($key) }}</dt><dd class="font-semibold text-ink">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @endif
    </div>

    <aside class="space-y-6">
        @if ($service->hasVpsControl() && $service->vpsNode?->is_active)
            <section class="card p-6" aria-labelledby="h-vps">
                <h2 id="h-vps" class="text-xl font-bold">Server controls</h2>
                <p class="mt-1 text-sm">Power, console, OS reinstall, root password and live usage.</p>
                <a href="{{ route('dashboard.vps.show', $service) }}" class="btn-primary mt-4 w-full"><x-lucide name="terminal" class="size-4" />Manage VPS</a>
            </section>
        @endif
        @if ($service->hasPanel())
            <section class="card p-6" aria-labelledby="h-panel">
                <h2 id="h-panel" class="text-xl font-bold">{{ $service->server->moduleLabel() === 'DirectAdmin' ? 'DirectAdmin' : 'cPanel' }}</h2>
                <p class="mt-1 text-sm">Username <span class="font-semibold text-ink">{{ $service->username }}</span></p>
                @if ($service->status === 'active')
                    <form method="POST" action="{{ route('dashboard.services.sso', $service) }}" target="_blank" class="mt-4">
                        @csrf<input type="hidden" name="target" value="panel">
                        <button class="btn-primary w-full"><x-lucide name="log-in" class="size-4" />Log in to control panel</button>
                    </form>
                    <form method="POST" action="{{ route('dashboard.services.sso', $service) }}" target="_blank" class="mt-3">
                        @csrf<input type="hidden" name="target" value="webmail">
                        <button class="btn-outline w-full"><x-lucide name="mail" class="size-4" />Log in to Webmail</button>
                    </form>
                    <p class="mt-3 text-sm">Opens in a new tab with a one-time link. No password needed.</p>
                @else
                    <p class="mt-3 text-sm">Control panel login is paused while the service is suspended. Pay the open invoice to restore it.</p>
                @endif
            </section>
        @endif

        <section class="card p-6" aria-labelledby="h-upgrade">
            <h2 id="h-upgrade" class="text-xl font-bold">Upgrade</h2>
            @if ($upgrades)
                <p class="mt-1 text-sm">Pay only the difference for the rest of this term, to {{ $service->next_due_at->format('j M Y') }}. Tax added at checkout.</p>
                <ul class="mt-4 space-y-3">
                    @foreach ($upgrades as $slug => $option)
                        <li>
                            <form method="POST" action="{{ route('dashboard.services.upgrade', $service) }}" data-confirm="Upgrade to {{ $option['name'] }}? We'll raise an invoice for the prorated difference."
                                  class="flex items-center justify-between gap-3 rounded-[var(--radius-control)] border border-line-sky px-4 py-3">
                                @csrf
                                <input type="hidden" name="plan" value="{{ $slug }}">
                                <span><span class="block font-semibold text-ink">{{ $option['name'] }}</span><span class="text-sm">Pay now <x-money :amount="$option['charge']" :currency="$service->currency" class="font-semibold text-ink" /></span></span>
                                <button class="btn-soft shrink-0 px-3 py-2 text-sm">Upgrade</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @elseif ($service->status === 'active')
                <p class="mt-2 text-sm">You're on the largest plan in this range. For more power, <a href="{{ route('hosting.vps') }}" class="font-semibold text-cobalt hover:underline">look at VPS</a> or <a href="{{ route('dashboard.tickets.create', ['service' => $service->id]) }}" class="font-semibold text-cobalt hover:underline">ask us</a>.</p>
            @else
                <p class="mt-2 text-sm">Upgrades are available once the service is active and paid up.</p>
            @endif
        </section>
        @if ($downgrades || $pendingPlan)
            <section class="card p-6" aria-labelledby="h-downgrade">
                <h2 id="h-downgrade" class="text-xl font-bold">Downgrade</h2>
                @if ($pendingPlan)
                    <p class="mt-2 text-sm">Moving to <span class="font-semibold text-ink">{{ $pendingPlan['name'] }}</span> at your renewal on {{ $service->next_due_at?->format('j M Y') ?? 'the next renewal' }}.</p>
                    <form method="POST" action="{{ route('dashboard.services.downgrade', $service) }}" class="mt-4">
                        @csrf
                        <input type="hidden" name="plan" value="">
                        <button class="btn-outline w-full">Keep my current plan</button>
                    </form>
                @else
                    <p class="mt-1 text-sm">Switch to a smaller plan from your next renewal{{ $service->next_due_at ? ' on '.$service->next_due_at->format('j M Y') : '' }}. Nothing changes before then, and there's no charge now.</p>
                    <ul class="mt-4 space-y-3">
                        @foreach ($downgrades as $slug => $option)
                            <li>
                                <form method="POST" action="{{ route('dashboard.services.downgrade', $service) }}" data-confirm="Move to {{ $option['name'] }} at your next renewal? Check your site fits the smaller plan's limits."
                                      class="flex items-center justify-between gap-3 rounded-[var(--radius-control)] border border-line-sky px-4 py-3">
                                    @csrf
                                    <input type="hidden" name="plan" value="{{ $slug }}">
                                    <span><span class="block font-semibold text-ink">{{ $option['name'] }}</span><span class="text-sm">Renews at <x-money :amount="$option['renewal']" :currency="$service->currency" class="font-semibold text-ink" /></span></span>
                                    <button class="btn-outline shrink-0 px-3 py-2 text-sm">Schedule</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        <section class="rounded-[var(--radius-panel)] border border-line-sky bg-paper p-6 text-sm">
            <h2 class="font-bold text-ink">Service details</h2>
            <dl class="mt-3 space-y-2">
                <div class="flex justify-between gap-3"><dt>Service ID</dt><dd class="font-semibold text-ink">#{{ $service->id }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Activated</dt><dd class="font-semibold text-ink">{{ $service->activated_at?->format('j M Y') ?? 'Not yet' }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Ordered</dt><dd class="font-semibold text-ink">{{ $service->created_at->format('j M Y') }}</dd></div>
            </dl>
            @unless ($service->hasPanel())
                <p class="mt-4">Control panel and server login details are emailed to you when the service is set up.</p>
            @endunless
        </section>
    </aside>
</div>
@endsection
