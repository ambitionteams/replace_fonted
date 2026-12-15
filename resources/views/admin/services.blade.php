@extends('layouts.admin', ['title' => 'Services'])

@php $canManage = auth()->user()->hasPermission('services.manage'); @endphp

@section('admin')
<x-ui.page-header icon="server" tone="cobalt" title="Services" description="Hosting, VPS and email services. Actions run the same automation as billing: the panel account or VM changes first, then the status here.">
    <x-slot:actions>
        <form method="GET" action="{{ route('admin.services.export') }}" class="inline-flex">
            @foreach (request()->only(\App\Http\Controllers\Admin\ServiceController::FILTERS) as $k => $v)
                @if (filled($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <x-ui.button type="submit" variant="outline" icon="download">Export CSV</x-ui.button>
        </form>
    </x-slot:actions>
</x-ui.page-header>

@include('admin.partials.search', [
    'placeholder' => 'Domain, username, IP, plan, service ID or client',
    'selected' => ['per_page' => (string) $perPage],
    'filters' => [
        'status' => ['Status', ['' => 'All', 'active' => 'Active', 'pending' => 'Pending', 'suspended' => 'Suspended', 'terminated' => 'Terminated', 'cancelled' => 'Cancelled']],
        'renewing' => ['Renewing', ['' => 'Any time', '10' => 'In the next 10 days', '30' => 'In the next 30 days']],
        'errors' => ['Problems', ['' => 'Any', '1' => 'Provisioning errors']],
        'per_page' => ['Rows', $perPageOptions],
    ],
    'advanced' => [
        'client' => ['Client', 'text', 'Name, email or #client number'],
        'group' => ['Product group', 'select', $groups],
        'cycle' => ['Billing cycle', 'select', $cycles],
        'server' => ['Server', 'select', $servers],
        'due_from' => ['Next due from', 'date'],
        'due_to' => ['Next due to', 'date'],
        'created_from' => ['Ordered from', 'date'],
        'created_to' => ['Ordered to', 'date'],
        'amount_min' => ['Recurring amount from', 'number', '0.00'],
        'amount_max' => ['Recurring amount to', 'number', ''],
    ],
])

<p class="mb-3 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-sm" aria-label="Search summary">
    <span class="font-semibold text-ink"><span class="price">{{ number_format(array_sum($found)) }}</span> {{ str('service')->plural(array_sum($found)) }} found</span>
    @foreach ($found as $st => $n)
        <span class="inline-flex items-center gap-1.5"><x-status :status="$st" /> <span class="price text-ink-soft">{{ number_format($n) }}</span></span>
    @endforeach
</p>

@if ($canManage)
    @include('admin.partials.bulk-bar', [
        'formId' => 'services-bulk-form',
        'action' => route('admin.services.bulk'),
        'options' => [
            'suspend' => 'Suspend services',
            'unsuspend' => 'Unsuspend services',
            'provision' => 'Provision / Retry create',
        ],
        'paginator' => $services,
        'noun' => 'services',
        'selectAllId' => 'services-select-all',
        'rowClass' => 'service-row-check',
    ])
@endif

<x-ui.table label="Services" :empty="$services->isEmpty()" empty-title="No services match" empty-icon="server">
    <x-slot:head>
        @if ($canManage)
            <th scope="col" class="w-10"><input type="checkbox" id="services-select-all" aria-label="Select all services on this page" class="size-4 rounded border-line-strong text-cobalt focus:ring-cobalt"></th>
        @endif
        <th scope="col">Service</th>
        <th scope="col">Client</th>
        <th scope="col">Server / VM</th>
        <th scope="col">Next due</th>
        <th scope="col">Status</th>
        <th scope="col"><span class="sr-only">Actions</span></th>
    </x-slot:head>
    @foreach ($services as $service)
        @php
            $canProvision = ($service->isServer() ? blank($service->vm_id) : ! $service->server_id) && in_array($service->status, ['active', 'pending'], true);
            $form = 'svc-act-'.$service->id;
        @endphp
        <tr>
            @if ($canManage)
                <td>
                    <input type="checkbox" name="ids[]" value="{{ $service->id }}" form="services-bulk-form"
                           aria-label="Select service #{{ $service->id }}" class="service-row-check size-4 rounded border-line-strong text-cobalt focus:ring-cobalt">
                </td>
            @endif
            <td class="min-w-52 max-w-[19rem]">
                <a href="{{ route('admin.services.show', $service) }}" class="font-semibold text-ink hover:text-cobalt hover:underline">#{{ $service->id }} {{ $service->name() }}</a>
                @if ($service->domain)<span class="block truncate text-xs">{{ $service->domain }}</span>@endif
                @if ($service->pending_plan_slug)<span class="block text-xs">Downgrade to {{ $service->pending_plan_slug }} at renewal</span>@endif
                @if ($service->suspension_reason && $service->status === 'suspended')<span class="block text-xs">Suspended: {{ $service->suspension_reason }}</span>@endif
                @if ($service->provisioning_error)<span class="mt-1.5 flex max-w-md items-start gap-1.5 rounded-md bg-danger-tint px-2 py-1 text-xs font-medium text-danger"><x-lucide name="circle-alert" class="mt-px size-3.5 shrink-0" />{{ \Illuminate\Support\Str::limit($service->provisioning_error, 160) }}</span>@endif
            </td>
            <td class="max-w-[13rem]"><a href="{{ route('admin.clients.show', $service->user) }}" title="{{ $service->user->email }}" class="block truncate text-cobalt hover:underline">{{ $service->user->email }}</a></td>
            <td class="text-sm">@if ($service->isServer()){{ $service->vpsNode ? $service->vpsNode->name.' / VM '.$service->vm_id : 'No VM' }}@if ($service->ip_address)<span class="block font-mono text-xs">{{ $service->ip_address }}</span>@endif @else{{ $service->server ? $service->server->name.' / '.$service->username : 'No server account' }}@endif</td>
            <td class="whitespace-nowrap">{{ $service->next_due_at?->format('j M Y') ?? '—' }}</td>
            <td><x-status :status="$service->status" /></td>
            <td class="text-right">
                <div class="flex items-center justify-end gap-1">
                    <x-ui.button variant="outline" size="sm" :href="route('admin.services.show', $service)">{{ $service->hasVpsControl() ? 'Server control' : 'Manage' }}<span class="sr-only"> service {{ $service->id }}</span></x-ui.button>
                    @if ($canProvision || in_array($service->status, ['active', 'suspended'], true))
                        <form id="{{ $form }}" method="POST" action="{{ route('admin.services.action', $service) }}" class="hidden">@csrf</form>
                        <x-ui.dropdown id="svc-menu-{{ $service->id }}" :label="'More actions for service '.$service->id">
                            <x-slot:trigger><x-lucide name="ellipsis" class="size-4" /></x-slot:trigger>
                            @if ($canProvision)
                                <x-ui.dropdown.item type="submit" :form="$form" name="action" value="provision" icon="plus">{{ $service->provisioning_error ? 'Retry provisioning' : ($service->isServer() ? 'Create VM' : 'Create account') }}</x-ui.dropdown.item>
                            @endif
                            @if ($service->status === 'active')
                                <x-ui.dropdown.item icon="circle-pause" data-dialog-open="svc-suspend-{{ $service->id }}">Suspend…</x-ui.dropdown.item>
                            @endif
                            @if ($service->status === 'suspended')
                                <x-ui.dropdown.item type="submit" :form="$form" name="action" value="unsuspend" icon="circle-play">Unsuspend</x-ui.dropdown.item>
                            @endif
                            @if (in_array($service->status, ['active', 'suspended'], true))
                                <x-ui.dropdown.separator />
                                <x-ui.dropdown.item icon="trash-2" variant="destructive" data-dialog-open="svc-terminate-{{ $service->id }}">Terminate…</x-ui.dropdown.item>
                            @endif
                        </x-ui.dropdown>
                    @endif
                </div>
                @if ($service->status === 'active')
                    <x-ui.dialog.confirm id="svc-suspend-{{ $service->id }}" title="Suspend service #{{ $service->id }}?" :action="route('admin.services.action', $service)" confirm="Suspend service" icon="circle-pause">
                        The {{ $service->isServer() ? 'virtual machine' : 'hosting account' }} is suspended at the panel and the client sees the reason.
                        <x-slot:fields><input type="hidden" name="action" value="suspend"></x-slot:fields>
                        <div class="mt-3 grid gap-1.5 text-left">
                            <x-ui.label for="svc-reason-{{ $service->id }}">Suspension reason</x-ui.label>
                            <x-ui.input id="svc-reason-{{ $service->id }}" name="reason" placeholder="Overdue invoice" />
                        </div>
                    </x-ui.dialog.confirm>
                @endif
                @if (in_array($service->status, ['active', 'suspended'], true))
                    <x-ui.dialog.confirm id="svc-terminate-{{ $service->id }}" title="Terminate service #{{ $service->id }}?" :action="route('admin.services.action', $service)" confirm="Terminate service">
                        {{ $service->isServer() ? 'The virtual machine and its disks are deleted.' : 'The hosting account and its files are deleted.' }} This cannot be undone.
                        <x-slot:fields><input type="hidden" name="action" value="terminate"></x-slot:fields>
                    </x-ui.dialog.confirm>
                @endif
            </td>
        </tr>
    @endforeach
</x-ui.table>

<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-ink-soft">
        Showing <span class="font-semibold text-ink">{{ $services->firstItem() ?? 0 }}–{{ $services->lastItem() ?? 0 }}</span>
        of <span class="font-semibold text-ink">{{ number_format($services->total()) }}</span> services
    </p>
    <div>{{ $services->links('admin.partials.pager') }}</div>
</div>
@endsection
