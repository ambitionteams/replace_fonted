@extends('layouts.admin', ['title' => 'Domains'])

@section('admin')
<h1 class="text-3xl font-bold">Domains</h1>
<p class="mt-1 max-w-3xl">Buying a domain is done by hand: register, transfer or renew it at the registrar, then press <strong>Mark active</strong> or <strong>Mark renewed</strong> here.
    Nameservers, DNS and lock changes go through the registrar API; for a registrar without an API (BigRock) they appear here as tasks.</p>
@include('admin.partials.search', ['placeholder' => 'Domain name', 'filters' => [
    'status' => ['Status', ['' => 'All', 'active' => 'Active', 'pending' => 'Pending', 'pending_transfer' => 'Transferring', 'expired' => 'Expired', 'cancelled' => 'Cancelled']],
    'tasks' => ['Work', ['' => 'Any', '1' => 'Waiting for staff']],
    'epp' => ['EPP', ['' => 'Any', '1' => 'Code requested']],
    'errors' => ['Problems', ['' => 'Any', '1' => 'Registrar errors']],
]])

@if ($waiting || $tasks)
    <p class="mt-4 rounded-[var(--radius-control)] border border-line-sky bg-amber-tint px-4 py-3 text-sm font-medium text-amber-strong">
        <a href="{{ route('admin.domains', ['tasks' => 1]) }}" class="hover:underline">
            Waiting for staff: {{ $waiting }} paid {{ str('domain')->plural($waiting) }} to register, transfer or renew at the registrar
            · {{ $tasks }} {{ str('domain')->plural($tasks) }} with registrar changes to apply by hand.</a>
    </p>
@endif
@if ($eppRequests)
    <p class="mt-3 rounded-[var(--radius-control)] border border-line-sky bg-cobalt-tint px-4 py-3 text-sm font-medium text-cobalt">
        <a href="{{ route('admin.domains', ['epp' => 1]) }}" class="hover:underline">
            {{ $eppRequests }} {{ str('client')->plural($eppRequests) }} waiting for an EPP code: get it from the registrar, reply in the client's ticket, then press Mark sent (closes the ticket).</a>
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
                    {{-- WHMCS-style billing summary (AppSupportBillingSummary has the full block on the client's domain page). --}}
                    <p class="text-sm">Registered {{ ($domain->registered_at ?? $domain->created_at)?->format('j M Y') ?? '—' }}
                        · first payment @if ($domain->first_payment_amount !== null)<x-money :amount="$domain->first_payment_amount" :currency="$domain->currency" />@else — @endif
                        · recurring <x-money :amount="$domain->recurring_amount" :currency="$domain->currency" /> / yr
                        @if ($domain->order_id && auth()->user()->hasPermission('orders.view'))· <a href="{{ route('admin.orders.show', $domain->order_id) }}" class="text-cobalt hover:underline">order</a>@endif</p>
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
                    @if ($domain->hasOpenEppRequest() || ($shownEpp['id'] ?? null) === $domain->id)
                        <div class="mt-2 rounded-lg bg-cobalt-tint px-3 py-2 text-sm text-ink-strong">
                            @if ($domain->hasOpenEppRequest())
                                <p class="font-semibold">EPP code requested {{ $domain->epp_requested_at->format('j M Y, H:i') }} ({{ $domain->epp_requested_at->diffForHumans() }}).
                                    Reply with it in @if ($domain->epp_ticket_id && auth()->user()->hasPermission('tickets.view'))<a href="{{ route('admin.tickets.show', $domain->epp_ticket_id) }}" class="text-cobalt underline">the client's ticket</a>@else the client's ticket @endif, then press Mark sent.</p>
                            @endif
                            @if (($shownEpp['id'] ?? null) === $domain->id)
                                <p class="mt-2">EPP code for {{ $domain->name }}, shown once (not saved or logged):</p>
                                <p class="mt-1 select-all break-all rounded-lg border border-line-sky bg-paper px-3 py-2 font-mono text-base font-semibold text-ink">{{ $shownEpp['code'] }}</p>
                            @endif
                            <div class="mt-2 flex flex-wrap gap-2">
                                <form method="POST" action="{{ route('admin.domains.epp', $domain) }}">@csrf
                                    <button class="btn-soft px-3 py-1.5 text-sm"><x-lucide name="key-round" class="size-4" />Get EPP code from registrar</button>
                                </form>
                                @if ($domain->hasOpenEppRequest())
                                    <form method="POST" action="{{ route('admin.domains.action', $domain) }}">@csrf
                                        <button name="action" value="epp_sent" class="btn-primary px-3 py-1.5 text-sm"><x-lucide name="mail-check" class="size-4" />Mark sent</button>
                                    </form>
                                @endif
                            </div>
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
                @if ($domain->status === 'active' && ! $domain->hasOpenEppRequest() && ($shownEpp['id'] ?? null) !== $domain->id)
                    <button formaction="{{ route('admin.domains.epp', $domain) }}" class="btn-outline px-3 py-1.5 text-sm">Get EPP code</button>
                @endif
            </form>
            @if ($domain->status === 'active')
                <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="mt-2 flex flex-wrap items-end gap-2">
                    @csrf
                    <input name="ns" value="{{ implode(', ', (array) ($domain->nameservers ?: $domain->expectedNameservers())) }}" class="field w-auto min-w-0 flex-1 py-1.5 font-mono text-sm" aria-label="Nameservers for {{ $domain->name }}, comma separated" autocomplete="off" spellcheck="false">
                    <button name="action" value="nameservers" class="btn-outline px-3 py-1.5 text-sm">Set nameservers</button>
                </form>
            @endif
        </article>
    @empty
        <p class="card p-6">No domains match.</p>
    @endforelse
</div>
{{ $domains->links('admin.partials.pager') }}
@endsection
