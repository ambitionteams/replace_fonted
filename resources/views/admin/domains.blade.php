@extends('layouts.admin', ['title' => 'Domains'])

@section('admin')
<h1 class="text-3xl font-bold">Domains</h1>
<p class="mt-1 max-w-3xl">Buying a domain is done by hand: register, transfer or renew it at the registrar, then press <strong>Mark active</strong> or <strong>Mark renewed</strong> here.
    Nameservers, DNS and lock changes go through the registrar API; for a registrar without an API (BigRock) they appear here as tasks.</p>
@include('admin.partials.search', ['placeholder' => 'Domain name', 'filters' => [
    'status' => ['Status', ['' => 'All', 'active' => 'Active', 'pending' => 'Pending', 'pending_transfer' => 'Transferring', 'expired' => 'Expired', 'cancelled' => 'Cancelled']],
    'tasks' => ['Work', ['' => 'Any', '1' => 'Waiting for staff']],
    'errors' => ['Problems', ['' => 'Any', '1' => 'Registrar errors']],
]])

@if ($waiting || $tasks)
    <p class="mt-4 rounded-[var(--radius-control)] border border-line-sky bg-amber-tint px-4 py-3 text-sm font-medium text-amber-strong">
        <a href="{{ route('admin.domains', ['tasks' => 1]) }}" class="hover:underline">
            Waiting for staff: {{ $waiting }} paid {{ str('domain')->plural($waiting) }} to register, transfer or renew at the registrar
            · {{ $tasks }} {{ str('domain')->plural($tasks) }} with registrar changes to apply by hand.</a>
    </p>
@endif

<div class="mt-6 space-y-3">
    @forelse ($domains as $domain)
        @php $manualRegistrar = $domain->registrar?->isManual(); @endphp
        <article class="card p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="break-all font-semibold text-ink">{{ $domain->name }}</h2>
                    <p class="text-sm"><a href="{{ route('admin.clients.show', $domain->user) }}" class="text-cobalt hover:underline">{{ $domain->user->email }}</a>
                        · {{ $domain->registrar?->label() ?? 'No registrar (manual)' }} · expires {{ $domain->expires_at?->format('j M Y') ?? '—' }}
                        · lock {{ $domain->registrar_lock ? 'on' : 'off' }} · auto-renew {{ $domain->auto_renew ? 'on' : 'off' }}</p>
                    @if ($domain->pending_action)
                        <p class="mt-2 rounded-lg bg-amber-tint px-3 py-2 text-sm font-medium text-amber-strong">
                            Paid {{ $domain->pending_since?->diffForHumans() }}:
                            {{ ['register' => 'register', 'transfer' => 'transfer in', 'renew' => 'renew'][$domain->pending_action] ?? $domain->pending_action }}
                            for {{ $domain->pending_years ?? 1 }} {{ str('year')->plural($domain->pending_years ?? 1) }} at the registrar, then mark it below.
                        </p>
                    @endif
                    @if ($domain->manual_task)
                        <div class="mt-2 rounded-lg bg-cobalt-tint px-3 py-2 text-sm text-ink-strong">
                            <p class="font-semibold">Apply by hand at the registrar:</p>
                            <ul class="mt-1 list-disc pl-5">@foreach (explode("\n", $domain->manual_task) as $line)<li class="break-words">{{ $line }}</li>@endforeach</ul>
                            <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="mt-2">@csrf
                                <button name="action" value="task_done" class="btn-soft px-3 py-1.5 text-sm">Done</button>
                            </form>
                        </div>
                    @endif
                    @if ($domain->sync_error)<p class="mt-2 rounded-lg bg-danger-tint px-3 py-2 text-sm font-medium text-danger">{{ $domain->sync_error }}</p>@endif
                </div>
                <x-status :status="$domain->status" />
            </div>

            @if (in_array($domain->pending_action, ['register', 'transfer'], true) || ($domain->status === 'pending' && ! $domain->pending_action))
                <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="mt-4 flex flex-wrap items-end gap-2 rounded-[var(--radius-control)] border border-line-sky p-3">
                    @csrf
                    <label class="text-sm">Placed with
                        <select name="registrar_id" class="field mt-1 w-auto py-1.5 text-sm">
                            <option value="">Not listed</option>
                            @foreach ($registrars as $registrar)
                                <option value="{{ $registrar->id }}" @selected($registrar->id === $domain->registrar_id || (! $domain->registrar_id && $registrar->is_default))>{{ $registrar->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm">Expires
                        <input type="date" name="expires_at" required value="{{ ($domain->expires_at ?? now()->addYears($domain->pending_years ?? 1))->toDateString() }}" class="field mt-1 w-auto py-1.5 text-sm">
                    </label>
                    <button name="action" value="mark_active" class="btn-primary px-3 py-1.5 text-sm">Mark active</button>
                </form>
            @endif

            @if ($domain->pending_action === 'renew')
                <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="mt-4 flex flex-wrap items-end gap-2 rounded-[var(--radius-control)] border border-line-sky p-3">
                    @csrf
                    <label class="text-sm">New expiry (check it at the registrar)
                        <input type="date" name="expires_at" value="{{ ($domain->expires_at ?? now())->copy()->addYears($domain->pending_years ?? 1)->toDateString() }}" class="field mt-1 w-auto py-1.5 text-sm">
                    </label>
                    <button name="action" value="mark_renewed" class="btn-primary px-3 py-1.5 text-sm">Mark renewed</button>
                </form>
            @endif

            <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="mt-4 flex flex-wrap items-end gap-2">
                @csrf
                @if ($domain->registrar_id && ! $manualRegistrar)<button name="action" value="sync" class="btn-soft px-3 py-1.5 text-sm">Sync from registrar</button>@endif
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
