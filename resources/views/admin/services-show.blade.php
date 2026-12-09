@extends('layouts.admin', ['title' => 'Service #'.$service->id])

@php
    $staff = auth()->user();
    $billing = $staff->hasPermission('services.manage');
    $isVps = $service->isServer() || ($automation['module'] ?? null) === \App\Services\Provisioning\Provisioner::VPS_MODULE;
    $built = $isVps ? filled($service->vm_id) : (bool) $service->server_id;
    $canProvision = $automation && ! $built && in_array($service->status, ['active', 'pending'], true);
    if ($panel) {
        $pills = ['running' => ['Running', 'pill-good'], 'stopped' => ['Stopped', 'pill-muted'], 'suspended' => ['Suspended', 'pill-bad'], 'unknown' => ['Status unknown', 'pill-warn']];
        [$stateText, $stateClass] = $pills[$status->state] ?? $pills['unknown'];
    }
@endphp

@section('admin')
<nav aria-label="Breadcrumb" class="text-sm">
    @if ($staff->hasPermission('services.view'))<a href="{{ route('admin.services') }}" class="font-semibold text-cobalt hover:underline">Services</a>@else<a href="{{ route('admin.clients.show', $service->user) }}" class="font-semibold text-cobalt hover:underline">{{ $service->user->name }}</a>@endif
    <span aria-hidden="true">/</span> #{{ $service->id }}
</nav>
<div class="mt-3 flex flex-wrap items-center gap-3">
    <h1 class="break-all text-3xl font-bold">#{{ $service->id }} {{ $service->name() }}</h1>
    <x-status :status="$service->status" />
    @if ($panel)
        <span class="{{ $stateClass }}" data-vps-state><span class="pill-dot"></span>{{ $stateText }}</span>
        @if ($node->driver === 'simulator')<span class="pill-info">Simulated server (test mode)</span>@endif
    @endif
</div>
<p class="mt-1"><a href="{{ route('admin.clients.show', $service->user) }}" class="font-semibold text-cobalt hover:underline">{{ $service->user->name }}</a>{{ $service->user->clientLabel() ? ' · '.$service->user->clientLabel() : '' }} · {{ $service->user->email }}</p>

@if ($service->provisioning_error)
    <p class="mt-5 rounded-[var(--radius-control)] border border-danger/30 bg-danger-tint px-4 py-3 text-sm font-medium text-danger" role="alert">{{ $service->provisioning_error }}</p>
@endif

<div class="mt-8 grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
    <section class="card min-w-0 p-6" aria-labelledby="h-service">
        <h2 id="h-service" class="text-xl font-bold">Service</h2>
        <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
            <div class="min-w-0"><dt class="text-sm">Plan</dt><dd class="mt-0.5 font-semibold text-ink">{{ $service->plan_slug }} · {{ $service->cycleLabel() }}</dd></div>
            <div class="min-w-0"><dt class="text-sm">{{ $isVps ? 'Hostname' : 'Domain' }}</dt><dd class="mt-0.5 break-all font-semibold text-ink">{{ $service->domain ?: '–' }}</dd></div>
            <div class="min-w-0"><dt class="text-sm">First payment</dt><dd class="mt-0.5"><x-money :amount="$service->first_payment_amount ?? $service->recurring_amount" :currency="$service->currency" /></dd></div>
            <div class="min-w-0"><dt class="text-sm">Recurring</dt><dd class="mt-0.5"><x-money :amount="$service->recurring_amount" :currency="$service->currency" /></dd></div>
            @if ($service->legacy_whmcs_service_id)<div class="min-w-0"><dt class="text-sm">Imported</dt><dd class="mt-0.5 font-semibold text-ink">WHMCS #{{ $service->legacy_whmcs_service_id }}</dd></div>@endif
            <div class="min-w-0"><dt class="text-sm">Next due</dt><dd class="mt-0.5 font-semibold text-ink">{{ $service->next_due_at?->format('j M Y') ?? '–' }}</dd></div>
            <div class="min-w-0"><dt class="text-sm">Automation</dt><dd class="mt-0.5 font-semibold text-ink">{{ $automation ? $automation['module'].' · '.$automation['package'] : 'Manual (no module on the plan)' }}</dd></div>
            @if ($isVps)
                <div class="min-w-0"><dt class="text-sm">VPS node / VM</dt><dd class="mt-0.5 break-all font-semibold text-ink">{{ $node ? $node->name.' ('.$node->driverLabel().')' : 'Not linked' }}{{ $service->vm_id ? ' / '.$service->vm_id : '' }}</dd></div>
                <div class="min-w-0"><dt class="text-sm">IP address</dt><dd class="mt-0.5">@if ($service->ip_address)<x-copy :value="$service->ip_address" />@else<span class="text-ink">–</span>@endif</dd></div>
            @else
                <div class="min-w-0"><dt class="text-sm">Server account</dt><dd class="mt-0.5 break-all font-semibold text-ink">{{ $service->server ? $service->server->name.' / '.$service->username : 'No server account' }}</dd></div>
            @endif
            @if ($service->status === 'suspended' && $service->suspension_reason)
                <div class="min-w-0 sm:col-span-2"><dt class="text-sm">Suspended</dt><dd class="mt-0.5 font-semibold text-ink">{{ $service->suspension_reason }}</dd></div>
            @endif
        </dl>
    </section>

    <section class="card min-w-0 p-6" aria-labelledby="h-lifecycle">
        <h2 id="h-lifecycle" class="text-xl font-bold">Lifecycle</h2>
        @if ($billing)
            <p class="mt-1 text-sm">Runs the same automation as billing: the {{ $isVps ? 'virtual machine' : 'control panel account' }} changes first, then the status here.</p>
            <form method="POST" action="{{ route('admin.services.action', $service) }}" class="mt-4 flex flex-wrap items-end gap-2">
                @csrf
                @if ($canProvision)
                    <button name="action" value="provision" class="btn-primary px-4 py-2 text-sm"><x-lucide name="{{ $service->provisioning_error ? 'rotate-cw' : 'plus' }}" class="size-4" />{{ $service->provisioning_error ? 'Retry provisioning' : ($isVps ? 'Create VM now' : 'Create account') }}</button>
                @endif
                @if ($service->status === 'active')
                    <input name="reason" class="field w-56 py-1.5 text-sm" placeholder="Suspension reason" aria-label="Suspension reason">
                    <button name="action" value="suspend" class="btn-outline px-3 py-1.5 text-sm">Suspend</button>
                @endif
                @if ($service->status === 'suspended')<button name="action" value="unsuspend" class="btn-soft px-3 py-1.5 text-sm">Unsuspend</button>@endif
                @if (in_array($service->status, ['active', 'suspended'], true))
                    <button name="action" value="terminate" class="btn-outline px-3 py-1.5 text-sm text-danger" data-confirm-click="Terminate service #{{ $service->id }}? {{ $isVps ? 'The virtual machine and its disks are deleted.' : 'The hosting account and its files are deleted.' }}">Terminate</button>
                @endif
            </form>
            @if (! $automation && ! $built)
                <p class="mt-3 text-sm">This plan has no provisioning module. Set one at Pricing, or build it by hand{{ $isVps ? ' and link the VM below' : '' }}.</p>
            @endif
        @else
            <p class="mt-1 text-sm">Suspend, unsuspend, terminate and OS reinstall need the billing role.</p>
        @endif

        @if ($isVps && $nodes->isNotEmpty())
            <form method="POST" action="{{ route('admin.vps-nodes.link', $service) }}" class="mt-6 grid grid-cols-1 gap-3 border-t border-line-sky pt-5 sm:grid-cols-[minmax(0,1fr)_10rem_auto] sm:items-end">
                @csrf @method('PUT')
                <div>
                    <label for="link-node" class="field-label">Link to VPS node</label>
                    <select id="link-node" name="vps_node_id" class="field py-2.5">
                        <option value="">Not linked (unlink)</option>
                        @foreach ($nodes as $n)<option value="{{ $n->id }}" @selected((int) $service->vps_node_id === $n->id)>{{ $n->name }} · {{ $n->driver }}{{ $n->location ? ' · '.$n->location : '' }}</option>@endforeach
                    </select>
                </div>
                <x-form.field name="vm_id" id="link-vm" label="VM id" :value="$service->vm_id" placeholder="101" />
                <button class="btn-outline">Save link</button>
            </form>
        @endif
    </section>
</div>

<x-billing-summary :record="$service" class="mt-6">
    @if ($service->order_id && $staff->hasPermission('orders.view'))
        <p class="mt-4 text-sm"><a href="{{ route('admin.orders.show', $service->order_id) }}" class="font-semibold text-cobalt hover:underline">Open the order</a></p>
    @endif
    @if ($billing)
        <form method="POST" action="{{ route('admin.services.billing', $service) }}" class="mt-6 grid grid-cols-1 gap-3 border-t border-line-sky pt-5 sm:grid-cols-2 xl:grid-cols-[repeat(4,minmax(0,1fr))_auto] xl:items-end" novalidate>
            @csrf @method('PUT')
            <x-form.field name="first_payment_amount" id="b-first" label="First payment ({{ $service->currency }})" type="number" step="0.01" min="0" :value="$service->first_payment_amount" />
            <x-form.field name="recurring_amount" id="b-recurring" label="Recurring amount ({{ $service->currency }})" type="number" step="0.01" min="0" :value="$service->recurring_amount" required />
            <div>
                <label for="b-cycle" class="field-label">Billing cycle</label>
                <select id="b-cycle" name="cycle" class="field py-2.5">
                    @foreach (\App\Enums\BillingCycle::cases() as $c)<option value="{{ $c->value }}" @selected(old('cycle', $service->cycle) === $c->value)>{{ $c->label() }}</option>@endforeach
                </select>
            </div>
            <x-form.field name="next_due_at" id="b-due" label="Next due date" type="date" :value="$service->next_due_at?->toDateString()" />
            <button class="btn-outline">Save billing</button>
        </form>
        <p class="mt-2 text-sm">Changes are recorded in the audit log with the old values. Renewal invoices bill this recurring amount (like WHMCS); a scheduled downgrade moves to the smaller plan's catalogue price.</p>
    @endif
</x-billing-summary>

@if ($panel)
    <h2 class="mt-10 text-2xl font-bold">Server control</h2>
    <p class="mt-1 text-sm">The client's control panel, live from {{ $node->driverLabel() }}. Every action is recorded in the audit log under your name.</p>
    <x-vps.panel :service="$service" :node="$node" :status="$status" :features="$features" :systems="$staff->hasPermission('vps.reinstall') ? $systems : []" :keys="$keys" :active="$service->status === 'active'"
                 :secret="$secret" :secret-label="$secretLabel" :console="$console"
                 :routes="['status' => 'admin.services.vps.status', 'power' => 'admin.services.vps.power', 'console' => 'admin.services.vps.console', 'password' => 'admin.services.vps.password', 'reinstall' => 'admin.services.vps.reinstall']" />
@elseif ($isVps && $built && ! $node?->is_active)
    <p class="card mt-8 p-6">The VPS node for this service is inactive, so its control panel is hidden. Activate it at VPS nodes.</p>
@elseif ($isVps && ! $built)
    <p class="card mt-8 p-6">No virtual machine yet. {{ $automation ? 'Use "Create VM now" to build it on a node in the plan\'s location.' : 'Link it to the VM it runs on.' }}</p>
@endif
@endsection
