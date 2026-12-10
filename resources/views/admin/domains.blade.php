@extends('layouts.admin', ['title' => 'Domains'])

@section('admin')
<x-ui.page-header title="Domains" description="Register, transfer or renew at the registrar by hand, then press Mark active or Mark renewed here. Nameservers, DNS and lock changes go through the registrar API; a registrar without an API (BigRock) raises a task here instead." />

@include('admin.partials.search', ['placeholder' => 'Domain name', 'filters' => [
    'status' => ['Status', ['' => 'All', 'active' => 'Active', 'pending' => 'Pending', 'pending_transfer' => 'Transferring', 'expired' => 'Expired', 'cancelled' => 'Cancelled']],
    'tasks' => ['Work', ['' => 'Any', '1' => 'Waiting for staff']],
    'epp' => ['EPP', ['' => 'Any', '1' => 'Code requested']],
    'errors' => ['Problems', ['' => 'Any', '1' => 'Registrar errors']],
]])

@if ($waiting || $tasks || $eppRequests)
    <div class="mb-4 grid gap-3">
        @if ($waiting || $tasks)
            <x-ui.alert variant="warning" title="Waiting for staff">
                {{ $waiting }} paid {{ str('domain')->plural($waiting) }} to register, transfer or renew at the registrar · {{ $tasks }} {{ str('domain')->plural($tasks) }} with registrar changes to apply by hand.
                <x-slot:actions><x-ui.button variant="outline" size="sm" :href="route('admin.domains', ['tasks' => 1])">Show</x-ui.button></x-slot:actions>
            </x-ui.alert>
        @endif
        @if ($eppRequests)
            <x-ui.alert variant="info" icon="key-round" title="EPP codes requested">
                {{ $eppRequests }} {{ str('client')->plural($eppRequests) }} waiting for an EPP code: get it from the registrar, reply in the client's ticket, then press Mark sent (closes the ticket).
                <x-slot:actions><x-ui.button variant="outline" size="sm" :href="route('admin.domains', ['epp' => 1])">Show</x-ui.button></x-slot:actions>
            </x-ui.alert>
        @endif
    </div>
@endif

<div class="grid grid-cols-[minmax(0,1fr)] gap-4">
    @forelse ($domains as $domain)
        @php $manualRegistrar = $domain->registrar?->isManual(); @endphp
        <x-ui.card as="article" class="min-w-0" aria-labelledby="dom-{{ $domain->id }}" :padding="false">
            <div class="flex flex-wrap items-start justify-between gap-3 px-5 pt-5">
                <div class="flex min-w-0 items-start gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide name="globe" class="size-5" /></span>
                    <div class="min-w-0">
                        <h2 id="dom-{{ $domain->id }}" class="break-all font-display text-lg font-semibold leading-tight text-ink">{{ $domain->name }}</h2>
                        <p class="mt-0.5 text-sm"><a href="{{ route('admin.clients.show', $domain->user) }}" class="break-all text-cobalt hover:underline">{{ $domain->user->email }}</a>
                            @if ($domain->order_id && auth()->user()->hasPermission('orders.view'))· <a href="{{ route('admin.orders.show', $domain->order_id) }}" class="text-cobalt hover:underline">order</a>@endif</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <x-ui.badge variant="outline" :icon="$domain->registrar_lock ? 'lock' : 'lock-open'">Lock {{ $domain->registrar_lock ? 'on' : 'off' }}</x-ui.badge>
                    <x-ui.badge variant="outline" icon="refresh-cw">Auto-renew {{ $domain->auto_renew ? 'on' : 'off' }}</x-ui.badge>
                    <x-status :status="$domain->status" />
                </div>
            </div>

            {{-- WHMCS-style billing summary (AppSupportBillingSummary has the full block on the client's domain page). --}}
            <dl class="mx-5 mt-4 grid grid-cols-2 gap-x-6 gap-y-3 rounded-lg bg-ice/70 px-4 py-3 text-sm sm:grid-cols-3 xl:grid-cols-5">
                <div class="min-w-0"><dt class="text-xs">Registrar</dt><dd class="truncate font-semibold text-ink">{{ $domain->registrar?->label() ?? 'No registrar (manual)' }}</dd></div>
                <div><dt class="text-xs">Registered</dt><dd class="font-semibold text-ink">{{ ($domain->registered_at ?? $domain->created_at)?->format('j M Y') ?? '—' }}</dd></div>
                <div><dt class="text-xs">Expires</dt><dd class="font-semibold text-ink">{{ $domain->expires_at?->format('j M Y') ?? '—' }}</dd></div>
                <div><dt class="text-xs">First payment</dt><dd class="price font-semibold text-ink">@if ($domain->first_payment_amount !== null)<x-money :amount="$domain->first_payment_amount" :currency="$domain->currency" />@else — @endif</dd></div>
                <div><dt class="text-xs">Recurring</dt><dd class="price font-semibold text-ink"><x-money :amount="$domain->recurring_amount" :currency="$domain->currency" /> / yr</dd></div>
            </dl>

            <div class="grid gap-3 px-5 pt-4">
                @if ($domain->pending_action)
                    <x-ui.alert variant="warning" icon="timer">
                        Paid {{ $domain->pending_since?->diffForHumans() }}:
                        {{ ['register' => 'register', 'transfer' => 'transfer in', 'renew' => 'renew'][$domain->pending_action] ?? $domain->pending_action }}
                        for {{ $domain->pending_years ?? 1 }} {{ str('year')->plural($domain->pending_years ?? 1) }} at the registrar, then mark it below.
                    </x-ui.alert>
                @endif
                @if ($domain->manual_task)
                    <x-ui.alert variant="info" icon="clipboard-list" title="Apply by hand at the registrar">
                        <ul class="list-disc pl-5">@foreach (explode("\n", $domain->manual_task) as $line)<li class="break-words">{{ $line }}</li>@endforeach</ul>
                        <x-slot:actions>
                            <form method="POST" action="{{ route('admin.domains.action', $domain) }}">@csrf
                                <x-ui.button variant="outline" size="sm" name="action" value="task_done" icon="check">Done</x-ui.button>
                            </form>
                        </x-slot:actions>
                    </x-ui.alert>
                @endif
                @if ($domain->hasOpenEppRequest() || ($shownEpp['id'] ?? null) === $domain->id)
                    <x-ui.alert variant="info" icon="key-round" :title="$domain->hasOpenEppRequest() ? 'EPP code requested '.$domain->epp_requested_at->format('j M Y, H:i').' ('.$domain->epp_requested_at->diffForHumans().')' : null">
                        @if ($domain->hasOpenEppRequest())
                            <p>Reply with it in @if ($domain->epp_ticket_id && auth()->user()->hasPermission('tickets.view'))<a href="{{ route('admin.tickets.show', $domain->epp_ticket_id) }}">the client's ticket</a>@else the client's ticket @endif, then press Mark sent.</p>
                        @endif
                        @if (($shownEpp['id'] ?? null) === $domain->id)
                            <p class="mt-2">EPP code for {{ $domain->name }}, shown once (not saved or logged):</p>
                            <p class="mt-1 select-all break-all rounded-lg border border-line-sky bg-paper px-3 py-2 font-mono text-base font-semibold text-ink">{{ $shownEpp['code'] }}</p>
                        @endif
                        <div class="mt-3 flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('admin.domains.epp', $domain) }}">@csrf
                                <x-ui.button variant="outline" size="sm" icon="key-round">Get EPP code from registrar</x-ui.button>
                            </form>
                            @if ($domain->hasOpenEppRequest())
                                <form method="POST" action="{{ route('admin.domains.action', $domain) }}">@csrf
                                    <x-ui.button variant="primary" size="sm" name="action" value="epp_sent" icon="mail-check">Mark sent</x-ui.button>
                                </form>
                            @endif
                        </div>
                    </x-ui.alert>
                @endif
                @if ($domain->sync_error)<x-ui.alert variant="destructive" title="Registrar error"><span class="break-words">{{ $domain->sync_error }}</span></x-ui.alert>@endif

                @if (in_array($domain->pending_action, ['register', 'transfer'], true) || ($domain->status === 'pending' && ! $domain->pending_action))
                    <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="flex flex-wrap items-end gap-3 rounded-lg border border-cobalt/25 bg-cobalt-tint/40 p-3">
                        @csrf
                        <div class="grid gap-1.5">
                            <x-ui.label for="reg-{{ $domain->id }}">Placed with</x-ui.label>
                            <x-ui.select id="reg-{{ $domain->id }}" name="registrar_id" size="sm">
                                <option value="">Not listed</option>
                                @foreach ($registrars as $registrar)
                                    <option value="{{ $registrar->id }}" @selected($registrar->id === $domain->registrar_id || (! $domain->registrar_id && $registrar->is_default))>{{ $registrar->label() }}</option>
                                @endforeach
                            </x-ui.select>
                        </div>
                        <div class="grid gap-1.5">
                            <x-ui.label for="exp-a-{{ $domain->id }}">Expires</x-ui.label>
                            <x-ui.input type="date" id="exp-a-{{ $domain->id }}" name="expires_at" required class="h-8!" :value="($domain->expires_at ?? now()->addYears($domain->pending_years ?? 1))->toDateString()" />
                        </div>
                        <x-ui.button variant="primary" size="sm" name="action" value="mark_active" icon="check">Mark active</x-ui.button>
                    </form>
                @endif

                @if ($domain->pending_action === 'renew')
                    <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="flex flex-wrap items-end gap-3 rounded-lg border border-cobalt/25 bg-cobalt-tint/40 p-3">
                        @csrf
                        <div class="grid gap-1.5">
                            <x-ui.label for="exp-r-{{ $domain->id }}">New expiry (check it at the registrar)</x-ui.label>
                            <x-ui.input type="date" id="exp-r-{{ $domain->id }}" name="expires_at" class="h-8!" :value="($domain->expires_at ?? now())->copy()->addYears($domain->pending_years ?? 1)->toDateString()" />
                        </div>
                        <x-ui.button variant="primary" size="sm" name="action" value="mark_renewed" icon="check">Mark renewed</x-ui.button>
                    </form>
                @endif
            </div>

            <div class="mt-4 flex flex-wrap items-end gap-x-6 gap-y-3 border-t border-line-sky bg-ice/40 px-5 py-3">
                <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="flex flex-wrap items-center gap-2">
                    @csrf
                    @if ($domain->registrar_id && ! $manualRegistrar)<x-ui.button variant="secondary" size="sm" name="action" value="sync" icon="refresh-cw">Sync from registrar</x-ui.button>@endif
                    <x-ui.input type="date" name="expires_at" class="h-8! w-auto!" :value="$domain->expires_at?->toDateString()" aria-label="Expiry date for {{ $domain->name }}" />
                    <x-ui.button variant="outline" size="sm" name="action" value="expiry">Set expiry</x-ui.button>
                    @if ($domain->status === 'active' && ! $domain->hasOpenEppRequest() && ($shownEpp['id'] ?? null) !== $domain->id)
                        <x-ui.button variant="outline" size="sm" :formaction="route('admin.domains.epp', $domain)" icon="key-round">Get EPP code</x-ui.button>
                    @endif
                </form>
                @if ($domain->status === 'active')
                    <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="flex min-w-0 flex-1 basis-72 items-center gap-2">
                        @csrf
                        <x-ui.input name="ns" class="h-8! font-mono text-xs" :value="implode(', ', (array) ($domain->nameservers ?: $domain->expectedNameservers()))" aria-label="Nameservers for {{ $domain->name }}, comma separated" autocomplete="off" spellcheck="false" />
                        <x-ui.button variant="outline" size="sm" name="action" value="nameservers">Set nameservers</x-ui.button>
                    </form>
                @endif
            </div>
        </x-ui.card>
    @empty
        <x-ui.empty-state icon="globe" title="No domains match" description="Try another name or clear the filters." />
    @endforelse
</div>
<div class="mt-4">{{ $domains->links('admin.partials.pager') }}</div>
@endsection
