@extends('layouts.admin', ['title' => 'Services'])

@section('admin')
<h1 class="text-3xl font-bold">Services</h1>
@include('admin.partials.search', ['placeholder' => 'Domain, username or client email', 'filters' => [
    'status' => ['Status', ['' => 'All', 'active' => 'Active', 'pending' => 'Pending', 'suspended' => 'Suspended', 'terminated' => 'Terminated', 'cancelled' => 'Cancelled']],
    'renewing' => ['Renewing', ['' => 'Any time', '10' => 'In the next 10 days', '30' => 'In the next 30 days']],
    'errors' => ['Problems', ['' => 'Any', '1' => 'Provisioning errors']],
]])

<div class="mt-6 space-y-3">
    @forelse ($services as $service)
        <article class="card p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="font-semibold text-ink"><a href="{{ route('admin.services.show', $service) }}" class="hover:text-cobalt hover:underline">#{{ $service->id }} {{ $service->name() }}</a> <span class="font-normal text-ink-soft">{{ $service->domain }}</span></h2>
                    <p class="text-sm"><a href="{{ route('admin.clients.show', $service->user) }}" class="text-cobalt hover:underline">{{ $service->user->email }}</a>
                        · @if ($service->isServer()){{ $service->vpsNode ? $service->vpsNode->name.' / VM '.$service->vm_id : 'No VM' }}{{ $service->ip_address ? ' · '.$service->ip_address : '' }}@else{{ $service->server ? $service->server->name.' / '.$service->username : 'No server account' }}@endif
                        · next due {{ $service->next_due_at?->format('j M Y') ?? '—' }}
                        @if ($service->pending_plan_slug) · downgrade to {{ $service->pending_plan_slug }} at renewal @endif</p>
                    @if ($service->suspension_reason && $service->status === 'suspended')<p class="text-sm">Suspended: {{ $service->suspension_reason }}</p>@endif
                    @if ($service->provisioning_error)<p class="mt-2 rounded-lg bg-danger-tint px-3 py-2 text-sm font-medium text-danger">{{ $service->provisioning_error }}</p>@endif
                </div>
                <x-status :status="$service->status" />
            </div>
            <form method="POST" action="{{ route('admin.services.action', $service) }}" class="mt-4 flex flex-wrap items-end gap-2">
                @csrf
                @if (($service->isServer() ? blank($service->vm_id) : ! $service->server_id) && in_array($service->status, ['active', 'pending'], true))<button name="action" value="provision" class="btn-soft px-3 py-1.5 text-sm">{{ $service->provisioning_error ? 'Retry provisioning' : ($service->isServer() ? 'Create VM' : 'Create account') }}</button>@endif
                <a href="{{ route('admin.services.show', $service) }}" class="btn-outline px-3 py-1.5 text-sm">{{ $service->hasVpsControl() ? 'Server control' : 'Manage' }}</a>
                @if ($service->status === 'active')
                    <input name="reason" class="field w-56 py-1.5 text-sm" placeholder="Suspension reason" aria-label="Suspension reason for service {{ $service->id }}">
                    <button name="action" value="suspend" class="btn-outline px-3 py-1.5 text-sm">Suspend</button>
                @endif
                @if ($service->status === 'suspended')<button name="action" value="unsuspend" class="btn-soft px-3 py-1.5 text-sm">Unsuspend</button>@endif
                @if (in_array($service->status, ['active', 'suspended'], true))<button name="action" value="terminate" class="btn-outline px-3 py-1.5 text-sm text-danger" data-confirm-click="Terminate service #{{ $service->id }}? The hosting account and its files are deleted.">Terminate</button>@endif
            </form>
        </article>
    @empty
        <p class="card p-6">No services match.</p>
    @endforelse
</div>
{{ $services->links('admin.partials.pager') }}
@endsection
