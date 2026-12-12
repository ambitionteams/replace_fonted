@extends('layouts.admin', ['title' => 'Service #'.$service->id])

@php
    $staff = auth()->user();
    $billing = $staff->hasPermission('services.manage');
    $isVps = $service->isServer() || ($automation['module'] ?? null) === \App\Services\Provisioning\Provisioner::VPS_MODULE;
    $built = $isVps ? filled($service->vm_id) : (bool) $service->server_id;
    $canProvision = $automation && ! $built && in_array($service->status, ['active', 'pending'], true);
    if ($panel) {
        $pills = ['running' => ['Running', 'pill-good'], 'stopped' => ['Stopped', 'pill-muted'], 'suspended' => ['Suspended', 'pill-bad'], 'unknown' => ['Status unknown', 'pill-warn']]; // same classes ui.js writes on refresh
        [$stateText, $stateClass] = $pills[$status->state] ?? $pills['unknown'];
    }
    $crumb = $staff->hasPermission('services.view') ? ['Services', route('admin.services')] : [$service->user->name, route('admin.clients.show', $service->user)];
    $row = 'grid grid-cols-[8.5rem_minmax(0,1fr)] gap-3 px-6 py-2.5';
@endphp

@section('admin')
<x-ui.page-header icon="server" tone="cobalt" :title="'#'.$service->id.' '.$service->name()" :breadcrumb="[$crumb, ['#'.$service->id]]">
    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
        <x-status :status="$service->status" />
        @if ($panel)
            <span class="{{ $stateClass }}" data-vps-state><span class="pill-dot"></span>{{ $stateText }}</span>
            @if ($node->driver === 'simulator')<x-ui.badge variant="info">Simulated server (test mode)</x-ui.badge>@endif
        @endif
        <span><a href="{{ route('admin.clients.show', $service->user) }}" class="font-semibold text-cobalt hover:underline">{{ $service->user->name }}</a>{{ $service->user->clientLabel() ? ' · '.$service->user->clientLabel() : '' }} · {{ $service->user->email }}</span>
    </div>
    @if ($billing && ($canProvision || in_array($service->status, ['active', 'suspended'], true)))
        <x-slot:actions>
            <form id="svc-actions" method="POST" action="{{ route('admin.services.action', $service) }}" class="flex flex-wrap gap-2">
                @csrf
                @if ($canProvision)
                    <x-ui.button variant="primary" name="action" value="provision" :icon="$service->provisioning_error ? 'rotate-cw' : 'plus'">{{ $service->provisioning_error ? 'Retry provisioning' : ($isVps ? 'Create VM now' : 'Create account') }}</x-ui.button>
                @endif
                @if ($service->status === 'suspended')<x-ui.button variant="outline" name="action" value="unsuspend" icon="circle-play">Unsuspend</x-ui.button>@endif
            </form>
            @if ($service->status === 'active')<x-ui.button type="button" variant="outline" icon="circle-pause" data-dialog-open="svc-suspend">Suspend</x-ui.button>@endif
            @if (in_array($service->status, ['active', 'suspended'], true))<x-ui.button type="button" variant="destructive-outline" icon="trash-2" data-dialog-open="svc-terminate">Terminate</x-ui.button>@endif
        </x-slot:actions>
    @endif
</x-ui.page-header>

@if ($billing)
    @if ($service->status === 'active')
        <x-ui.dialog.confirm id="svc-suspend" :title="'Suspend service #'.$service->id.'?'" :action="route('admin.services.action', $service)" confirm="Suspend service" icon="circle-pause">
            The {{ $isVps ? 'virtual machine' : 'control panel account' }} is suspended first, then the status here. The client sees the reason.
            <x-slot:fields><input type="hidden" name="action" value="suspend"></x-slot:fields>
            <div class="mt-3 grid gap-1.5">
                <x-ui.label for="svc-reason">Suspension reason</x-ui.label>
                <x-ui.input id="svc-reason" name="reason" placeholder="Overdue invoice" />
            </div>
        </x-ui.dialog.confirm>
    @endif
    @if (in_array($service->status, ['active', 'suspended'], true))
        <x-ui.dialog.confirm id="svc-terminate" :title="'Terminate service #'.$service->id.'?'" :action="route('admin.services.action', $service)" confirm="Terminate service">
            {{ $isVps ? 'The virtual machine and its disks are deleted.' : 'The hosting account and its files are deleted.' }} This cannot be undone.
            <x-slot:fields><input type="hidden" name="action" value="terminate"></x-slot:fields>
        </x-ui.dialog.confirm>
    @endif
@endif

@if ($service->provisioning_error)
    <x-ui.alert variant="destructive" title="Provisioning failed" class="mb-6"><span class="break-words">{{ $service->provisioning_error }}</span></x-ui.alert>
@endif

<div class="grid grid-cols-[minmax(0,1fr)] gap-6 xl:grid-cols-2">
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-service" :padding="false">
        <x-ui.card.header border><x-ui.card.title id="h-service">Service</x-ui.card.title></x-ui.card.header>
        <dl class="divide-y divide-line-sky text-sm">
            <div class="{{ $row }}"><dt>Plan</dt><dd class="font-semibold text-ink"><span class="font-mono text-xs">{{ $service->plan_slug }}</span> · {{ $service->cycleLabel() }}</dd></div>
            <div class="{{ $row }}"><dt>{{ $isVps ? 'Hostname' : 'Domain' }}</dt><dd class="break-all font-semibold text-ink">{{ $service->domain ?: '–' }}</dd></div>
            <div class="{{ $row }}"><dt>First payment</dt><dd class="price font-semibold text-ink"><x-money :amount="$service->first_payment_amount ?? $service->recurring_amount" :currency="$service->currency" /></dd></div>
            <div class="{{ $row }}"><dt>Recurring</dt><dd class="price font-semibold text-ink"><x-money :amount="$service->recurring_amount" :currency="$service->currency" /></dd></div>
            @if ($service->legacy_whmcs_service_id)<div class="{{ $row }}"><dt>Imported</dt><dd class="font-semibold text-ink">WHMCS #{{ $service->legacy_whmcs_service_id }}</dd></div>@endif
            <div class="{{ $row }}"><dt>Next due</dt><dd class="font-semibold text-ink">{{ $service->next_due_at?->format('j M Y') ?? '–' }}</dd></div>
            <div class="{{ $row }}"><dt>Automation</dt><dd class="font-semibold text-ink">{{ $automation ? $automation['module'].' · '.$automation['package'] : 'Manual (no module on the plan)' }}</dd></div>
            @if ($isVps)
                <div class="{{ $row }}"><dt>VPS node / VM</dt><dd class="break-all font-semibold text-ink">{{ $node ? $node->name.' ('.$node->driverLabel().')' : 'Not linked' }}{{ $service->vm_id ? ' / '.$service->vm_id : '' }}</dd></div>
                <div class="{{ $row }}"><dt>IP address</dt><dd>@if ($service->ip_address)<x-copy :value="$service->ip_address" />@else<span class="text-ink">–</span>@endif</dd></div>
            @else
                <div class="{{ $row }}"><dt>Server account</dt><dd class="break-all font-semibold text-ink">{{ $service->server ? $service->server->name.' / '.$service->username : 'No server account' }}</dd></div>
            @endif
            @if ($service->status === 'suspended' && $service->suspension_reason)
                <div class="{{ $row }}"><dt>Suspended</dt><dd class="font-semibold text-ink">{{ $service->suspension_reason }}</dd></div>
            @endif
        </dl>
    </x-ui.card>

    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-lifecycle" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-lifecycle">Lifecycle</x-ui.card.title>
            <x-ui.card.description>
                @if ($billing)
                    Provision, suspend, unsuspend and terminate are in the page header. They run the same automation as billing: the {{ $isVps ? 'virtual machine' : 'control panel account' }} changes first, then the status here.
                @else
                    Suspend, unsuspend, terminate and OS reinstall need the billing role.
                @endif
            </x-ui.card.description>
        </x-ui.card.header>
        <div class="grid gap-4 p-6">
            <ol class="grid gap-3 text-sm">
                @foreach ([['Ordered', $service->created_at?->format('j M Y'), true], ['Built', $built ? ($isVps ? 'VM '.$service->vm_id : ($service->server?->name ?? 'yes')) : 'Not yet', $built], ['Next due', $service->next_due_at?->format('j M Y') ?? '–', $service->status === 'active'], ['Status', ucfirst($service->status), in_array($service->status, ['active'], true)]] as [$step, $value, $done])
                    <li class="flex items-center gap-3">
                        <span @class(['grid size-6 shrink-0 place-items-center rounded-full', 'bg-emerald-tint text-emerald-strong' => $done, 'bg-ice text-ink-soft ring-1 ring-inset ring-line' => ! $done])><x-lucide :name="$done ? 'check' : 'minus'" class="size-3.5" /></span>
                        <span class="w-24 shrink-0">{{ $step }}</span><span class="min-w-0 truncate font-semibold text-ink">{{ $value }}</span>
                    </li>
                @endforeach
            </ol>
            @if ($billing && ! $automation && ! $built)
                <x-ui.alert variant="info">This plan has no provisioning module. Set one at Pricing, or build it by hand{{ $isVps ? ' and link the VM below' : '' }}.</x-ui.alert>
            @endif

            @if ($isVps && $nodes->isNotEmpty())
                <form method="POST" action="{{ route('admin.vps-nodes.link', $service) }}" class="grid grid-cols-1 gap-3 border-t border-line-sky pt-5 sm:grid-cols-[minmax(0,1fr)_8rem_auto] sm:items-end">
                    @csrf @method('PUT')
                    <x-ui.field name="vps_node_id" id="link-node" label="Link to VPS node">
                        <x-ui.select id="link-node" name="vps_node_id">
                            <option value="">Not linked (unlink)</option>
                            @foreach ($nodes as $n)<option value="{{ $n->id }}" @selected((int) $service->vps_node_id === $n->id)>{{ $n->name }} · {{ $n->driver }}{{ $n->location ? ' · '.$n->location : '' }}</option>@endforeach
                        </x-ui.select>
                    </x-ui.field>
                    <x-form.field name="vm_id" id="link-vm" label="VM id" :value="$service->vm_id" placeholder="101" />
                    <x-ui.button variant="outline" icon="link">Save link</x-ui.button>
                </form>
            @endif
        </div>
    </x-ui.card>
</div>

<x-billing-summary :record="$service" class="mt-6">
    @if ($service->order_id && $staff->hasPermission('orders.view'))
        <p class="mt-4 text-sm"><a href="{{ route('admin.orders.show', $service->order_id) }}" class="inline-flex items-center gap-1 font-semibold text-cobalt hover:underline">Open the order<x-lucide name="arrow-right" class="size-4" /></a></p>
    @endif
    @if ($billing)
        <form method="POST" action="{{ route('admin.services.billing', $service) }}" class="mt-6 grid grid-cols-1 gap-4 border-t border-line-sky pt-5 sm:grid-cols-2 xl:grid-cols-[repeat(4,minmax(0,1fr))_auto] xl:items-end" novalidate>
            @csrf @method('PUT')
            <x-form.field name="first_payment_amount" id="b-first" label="First payment ({{ $service->currency }})" type="number" step="0.01" min="0" :value="$service->first_payment_amount" />
            <x-form.field name="recurring_amount" id="b-recurring" label="Recurring amount ({{ $service->currency }})" type="number" step="0.01" min="0" :value="$service->recurring_amount" required />
            <x-ui.field name="cycle" id="b-cycle" label="Billing cycle" type="select" :options="collect(\App\Enums\BillingCycle::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()" :value="$service->cycle instanceof \BackedEnum ? $service->cycle->value : $service->cycle" />
            <x-form.field name="next_due_at" id="b-due" label="Next due date" type="date" :value="$service->next_due_at?->toDateString()" />
            <x-ui.button variant="outline" icon="check">Save billing</x-ui.button>
        </form>
        <p class="mt-3 text-xs">Changes are recorded in the audit log with the old values. Renewal invoices bill this recurring amount (like WHMCS); a scheduled downgrade moves to the smaller plan's catalogue price.</p>
    @endif
</x-billing-summary>

@if ($panel)
    <div class="mt-10 mb-4">
        <h2 class="font-display text-xl font-semibold text-ink">Server control</h2>
        <p class="mt-1 text-sm">The client's control panel, live from {{ $node->driverLabel() }}. Every action is recorded in the audit log under your name.</p>
    </div>
    <x-vps.panel :service="$service" :node="$node" :status="$status" :features="$features" :systems="$staff->hasPermission('vps.reinstall') ? $systems : []" :keys="$keys" :active="$service->status === 'active'"
                 :secret="$secret" :secret-label="$secretLabel" :console="$console"
                 :routes="['status' => 'admin.services.vps.status', 'power' => 'admin.services.vps.power', 'console' => 'admin.services.vps.console', 'password' => 'admin.services.vps.password', 'reinstall' => 'admin.services.vps.reinstall']" />
@elseif ($isVps && $built && ! $node?->is_active)
    <x-ui.alert variant="warning" class="mt-8">The VPS node for this service is inactive, so its control panel is hidden. Activate it at VPS nodes.</x-ui.alert>
@elseif ($isVps && ! $built)
    <x-ui.empty-state icon="server" title="No virtual machine yet" :description="$automation ? 'Use Create VM now to build it on a node in the plan\'s location.' : 'Link it to the VM it runs on.'" class="mt-8" />
@endif
@endsection
