@extends('layouts.admin', ['title' => 'Domains'])

@section('admin')
<h1 class="text-3xl font-bold">Domains</h1>
@include('admin.partials.search', ['placeholder' => 'Domain name', 'filters' => [
    'status' => ['Status', ['' => 'All', 'active' => 'Active', 'pending' => 'Pending', 'pending_transfer' => 'Transferring', 'expired' => 'Expired', 'cancelled' => 'Cancelled']],
    'errors' => ['Problems', ['' => 'Any', '1' => 'Registrar errors']],
]])

<div class="mt-6 space-y-3">
    @forelse ($domains as $domain)
        <article class="card p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="break-all font-semibold text-ink">{{ $domain->name }}</h2>
                    <p class="text-sm"><a href="{{ route('admin.clients.show', $domain->user) }}" class="text-cobalt hover:underline">{{ $domain->user->email }}</a>
                        · {{ $domain->registrar?->label() ?? 'No registrar (manual)' }} · expires {{ $domain->expires_at?->format('j M Y') ?? '—' }}
                        · lock {{ $domain->registrar_lock ? 'on' : 'off' }} · auto-renew {{ $domain->auto_renew ? 'on' : 'off' }}</p>
                    @if ($domain->sync_error)<p class="mt-2 rounded-lg bg-danger-tint px-3 py-2 text-sm font-medium text-danger">{{ $domain->sync_error }}</p>@endif
                </div>
                <x-status :status="$domain->status" />
            </div>
            <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="mt-4 flex flex-wrap items-end gap-2">
                @csrf
                @if ($domain->registrar_id)<button name="action" value="sync" class="btn-soft px-3 py-1.5 text-sm">Sync from registrar</button>@endif
                @if ($domain->status === 'pending')
                    <button name="action" value="register" class="btn-soft px-3 py-1.5 text-sm">Retry registration</button>
                    <button name="action" value="activate" class="btn-outline px-3 py-1.5 text-sm">Mark registered (done by hand)</button>
                @endif
                <input type="date" name="expires_at" value="{{ $domain->expires_at?->toDateString() }}" class="field w-auto py-1.5 text-sm" aria-label="Expiry date for {{ $domain->name }}">
                <button name="action" value="expiry" class="btn-outline px-3 py-1.5 text-sm">Set expiry</button>
            </form>
        </article>
    @empty
        <p class="card p-6">No domains match.</p>
    @endforelse
</div>
{{ $domains->links('admin.partials.pager') }}
@endsection
