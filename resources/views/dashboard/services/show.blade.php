@extends('layouts.client', ['title' => $service->name()])

@php
    $plan = $service->plan();
    $labels = config('ambition.spec_labels');
    $resourceLabels = config('ambition.resource_labels');
    $panelLabel = $service->hasPanel() ? ($service->server->moduleLabel() === 'DirectAdmin' ? 'DirectAdmin' : 'cPanel') : null;
    $canRenew = in_array($service->status, ['active', 'suspended'], true) && $service->isRecurring();
@endphp

@section('client')
<x-ui.page-header icon="server" tone="cobalt" :title="$service->name()" :breadcrumb="[['My services', route('dashboard.services')], [$service->name()]]">
    <p class="mt-2 flex flex-wrap items-center gap-2 text-sm"><x-status :status="$service->status" /> <span class="truncate">{{ $service->domain ?: 'No domain set' }}</span> <span aria-hidden="true">·</span> <span>Service #{{ $service->id }}</span></p>
    <x-slot:actions>
        <x-ui.button variant="outline" icon="life-buoy" :href="route('dashboard.tickets.create', ['service' => $service->id])">Get help with this</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

{{-- ============================== ONE-CLICK LOGIN ============================== --}}
@if ($panelLabel)
    <section aria-labelledby="h-panel" class="mb-6 flex flex-col gap-4 rounded-xl border border-cobalt/20 bg-paper p-5 shadow-[var(--shadow-card)] sm:p-6 lg:flex-row lg:items-center">
        <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-paper text-cobalt ring-1 ring-inset ring-line-sky"><x-lucide name="layout-panel-left" class="size-6" /></span>
        <div class="min-w-0 flex-1">
            <h2 id="h-panel" class="font-display text-lg font-semibold text-ink">{{ $panelLabel }}</h2>
            <p class="text-sm">Username <span class="font-mono font-semibold text-ink">{{ $service->username }}</span>
                @if ($service->status === 'active') · opens in a new tab with a one-time link. No password needed.@endif</p>
            @unless ($service->status === 'active')
                <p class="mt-1 text-sm font-medium text-amber-strong">Control panel login is paused while the service is suspended. Pay the open invoice to restore it.</p>
            @endunless
        </div>
        @if ($service->status === 'active')
            <div class="flex flex-col gap-2 sm:flex-row">
                <form method="POST" action="{{ route('dashboard.services.sso', $service) }}" target="_blank" data-no-busy>
                    @csrf<input type="hidden" name="target" value="panel">
                    <x-ui.button variant="primary" size="lg" icon="log-in" class="w-full">Log in to control panel</x-ui.button>
                </form>
                <form method="POST" action="{{ route('dashboard.services.sso', $service) }}" target="_blank" data-no-busy>
                    @csrf<input type="hidden" name="target" value="webmail">
                    <x-ui.button variant="outline" size="lg" icon="mail" class="w-full">Log in to Webmail</x-ui.button>
                </form>
            </div>
        @endif
    </section>
@endif

<div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
    <div class="min-w-0 space-y-6">
        {{-- ============================== BILLING ============================== --}}
        <x-ui.card as="section" aria-labelledby="h-billing">
            <x-ui.card.header>
                <x-ui.card.title id="h-billing">Billing</x-ui.card.title>
                <x-ui.card.description>Renewal price and date for this service.</x-ui.card.description>
            </x-ui.card.header>
            <x-ui.card.content class="space-y-5">
                <dl class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt class="text-sm">Billing period</dt><dd class="mt-0.5 font-semibold text-ink">Every {{ $service->cycleLabel() }}</dd></div>
                    <div class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt class="text-sm">Renewal price</dt><dd class="mt-0.5 font-semibold text-ink"><x-money :amount="$service->recurring_amount" :currency="$service->currency" /> <span class="font-normal text-ink-soft">+ tax</span></dd></div>
                    <div class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt class="text-sm">{{ $service->next_due_at ? 'Next renewal' : 'Status' }}</dt><dd class="mt-0.5 font-semibold text-ink">{{ $service->next_due_at?->format('j M Y') ?? 'Activates when paid' }}</dd></div>
                </dl>
                @if ($openInvoice)
                    <x-ui.alert variant="warning" icon="receipt-indian-rupee" title="Invoice {{ $openInvoice->displayNumber() }} is waiting for payment">
                        <x-slot:actions><x-ui.button size="sm" variant="outline" :href="route('dashboard.invoices.show', $openInvoice)">View and pay</x-ui.button></x-slot:actions>
                    </x-ui.alert>
                @endif
            </x-ui.card.content>
            @if ($canRenew)
                <x-ui.card.footer>
                    <x-ui.button type="button" icon="refresh-cw" data-dialog-open="renew-service">Renew for {{ $service->cycleLabel() }}</x-ui.button>
                    <p class="text-sm">We raise an invoice; your renewal date moves forward once it's paid.</p>
                </x-ui.card.footer>
                <x-ui.dialog.confirm id="renew-service" title="Renew for {{ $service->cycleLabel() }}?" :action="route('dashboard.services.renew', $service)" variant="primary" icon="refresh-cw" confirm="Raise renewal invoice">
                    We'll raise an invoice for <x-money :amount="$service->recurring_amount" :currency="$service->currency" class="font-semibold text-ink" /> + tax for {{ $service->name() }}. Pay it from the invoice page by UPI, card, net banking or your wallet.
                </x-ui.dialog.confirm>
            @endif
        </x-ui.card>

        <x-billing-summary :record="$service" :tax="true" heading="Billing summary" />

        {{-- ============================== SPECS ============================== --}}
        @if ($plan && ($plan['resources'] ?? []))
            <x-ui.card as="section" aria-labelledby="h-specs">
                <x-ui.card.header><x-ui.card.title id="h-specs">Plan specs</x-ui.card.title></x-ui.card.header>
                <x-ui.card.content>
                    <dl class="grid grid-cols-1 gap-x-6 sm:grid-cols-2">
                        @foreach ($plan['resources'] as $key => $value)
                            @php [$label, $icon] = $resourceLabels[$key] ?? [ucfirst($key), 'circle-dot']; @endphp
                            <div class="flex items-center gap-3 border-b border-line-sky py-3">
                                <span class="grid size-8 shrink-0 place-items-center rounded-md bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-4" /></span>
                                <dt class="min-w-0 flex-1 text-sm">{{ $label }}</dt>
                                <dd class="text-right text-sm font-semibold text-ink">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </x-ui.card.content>
            </x-ui.card>
        @elseif ($plan && $plan['specs'])
            <x-ui.card as="section" aria-labelledby="h-specs">
                <x-ui.card.header><x-ui.card.title id="h-specs">Plan specs</x-ui.card.title></x-ui.card.header>
                <x-ui.card.content>
                    <dl class="divide-y divide-line-sky">
                        @foreach ($plan['specs'] as $key => $value)
                            <div class="flex justify-between gap-4 py-2.5 text-sm"><dt>{{ $labels[$key] ?? ucfirst($key) }}</dt><dd class="font-semibold text-ink">{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                </x-ui.card.content>
            </x-ui.card>
        @endif
    </div>

    <aside class="min-w-0 space-y-6">
        @if ($service->hasVpsControl() && $service->vpsNode?->is_active)
            <x-ui.card as="section" title="Server controls" description="Power, console, OS reinstall, root password and live usage.">
                <x-ui.button icon="terminal" class="w-full" :href="route('dashboard.vps.show', $service)">Manage VPS</x-ui.button>
            </x-ui.card>
        @endif

        {{-- ============================== UPGRADE ============================== --}}
        <x-ui.card as="section" aria-labelledby="h-upgrade">
            <x-ui.card.header>
                <x-ui.card.title id="h-upgrade">Upgrade</x-ui.card.title>
                @if ($upgrades)
                    <x-ui.card.description>Pay only the difference for the rest of this term, to {{ $service->next_due_at->format('j M Y') }}. Tax added at checkout.</x-ui.card.description>
                @endif
            </x-ui.card.header>
            <x-ui.card.content>
                @if ($upgrades)
                    <ul class="space-y-2.5">
                        @foreach ($upgrades as $slug => $option)
                            <li class="flex items-center justify-between gap-3 rounded-lg border border-line-sky px-4 py-3">
                                <span class="min-w-0"><span class="block font-semibold text-ink">{{ $option['name'] }}</span><span class="text-sm">Pay now <x-money :amount="$option['charge']" :currency="$service->currency" class="font-semibold text-ink" /></span></span>
                                <x-ui.button type="button" size="sm" variant="secondary" icon="arrow-up" data-dialog-open="upgrade-{{ $slug }}">Upgrade<span class="sr-only"> to {{ $option['name'] }}</span></x-ui.button>
                                <x-ui.dialog.confirm :id="'upgrade-'.$slug" :title="'Upgrade to '.$option['name'].'?'" :action="route('dashboard.services.upgrade', $service)" variant="primary" icon="arrow-up" confirm="Upgrade and raise invoice">
                                <x-slot:fields><input type="hidden" name="plan" value="{{ $slug }}"></x-slot:fields>
                                We'll raise an invoice for the prorated difference, <x-money :amount="$option['charge']" :currency="$service->currency" class="font-semibold text-ink" /> + tax. The new plan applies once it's paid.
                            </x-ui.dialog.confirm>
                        </li>
                        @endforeach
                    </ul>
                @elseif ($service->status === 'active')
                    <p class="text-sm">You're on the largest plan in this range. For more power, <a href="{{ route('hosting.vps') }}" class="font-semibold text-cobalt hover:underline">look at VPS</a> or <a href="{{ route('dashboard.tickets.create', ['service' => $service->id]) }}" class="font-semibold text-cobalt hover:underline">ask us</a>.</p>
                @else
                    <p class="text-sm">Upgrades are available once the service is active and paid up.</p>
                @endif
            </x-ui.card.content>
        </x-ui.card>

        {{-- ============================== DOWNGRADE ============================== --}}
        @if ($downgrades || $pendingPlan)
            <x-ui.card as="section" aria-labelledby="h-downgrade">
                <x-ui.card.header>
                    <x-ui.card.title id="h-downgrade">Downgrade</x-ui.card.title>
                    @unless ($pendingPlan)
                        <x-ui.card.description>Switch to a smaller plan from your next renewal{{ $service->next_due_at ? ' on '.$service->next_due_at->format('j M Y') : '' }}. Nothing changes before then, and there's no charge now.</x-ui.card.description>
                    @endunless
                </x-ui.card.header>
                <x-ui.card.content>
                    @if ($pendingPlan)
                        <x-ui.alert variant="info" icon="calendar-clock">Moving to <span class="font-semibold text-ink">{{ $pendingPlan['name'] }}</span> at your renewal on {{ $service->next_due_at?->format('j M Y') ?? 'the next renewal' }}.</x-ui.alert>
                        <form method="POST" action="{{ route('dashboard.services.downgrade', $service) }}" class="mt-4">
                            @csrf
                            <input type="hidden" name="plan" value="">
                            <x-ui.button variant="outline" class="w-full">Keep my current plan</x-ui.button>
                        </form>
                    @else
                        <ul class="space-y-2.5">
                            @foreach ($downgrades as $slug => $option)
                                <li class="flex items-center justify-between gap-3 rounded-lg border border-line-sky px-4 py-3">
                                    <span class="min-w-0"><span class="block font-semibold text-ink">{{ $option['name'] }}</span><span class="text-sm">Renews at <x-money :amount="$option['renewal']" :currency="$service->currency" class="font-semibold text-ink" /></span></span>
                                    <x-ui.button type="button" size="sm" variant="outline" data-dialog-open="downgrade-{{ $slug }}">Schedule<span class="sr-only"> {{ $option['name'] }}</span></x-ui.button>
                                    <x-ui.dialog.confirm :id="'downgrade-'.$slug" :title="'Move to '.$option['name'].' at your next renewal?'" :action="route('dashboard.services.downgrade', $service)" variant="primary" icon="arrow-down" confirm="Schedule downgrade">
                                    <x-slot:fields><input type="hidden" name="plan" value="{{ $slug }}"></x-slot:fields>
                                    Check your site fits the smaller plan's limits. Nothing changes before the renewal, and you can cancel this any time until then.
                                </x-ui.dialog.confirm>
                            </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.card.content>
            </x-ui.card>
        @endif

        {{-- ============================== DETAILS ============================== --}}
        <x-ui.card as="section" title="Service details">
            <dl class="space-y-2.5 text-sm">
                <div class="flex justify-between gap-3"><dt>Service ID</dt><dd class="font-semibold text-ink">#{{ $service->id }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Activated</dt><dd class="font-semibold text-ink">{{ $service->activated_at?->format('j M Y') ?? 'Not yet' }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Ordered</dt><dd class="font-semibold text-ink">{{ $service->created_at->format('j M Y') }}</dd></div>
            </dl>
            @unless ($service->hasPanel())
                <p class="mt-4 text-sm">Control panel and server login details are emailed to you when the service is set up.</p>
            @endunless
        </x-ui.card>
    </aside>
</div>
@endsection
