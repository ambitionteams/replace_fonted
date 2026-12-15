@extends('layouts.admin', ['title' => 'Domains'])

@section('admin')
<x-ui.page-header icon="globe" tone="emerald-strong" title="Domains" description="Manage 10,000+ client domains in one compact table: registrar assignments, auto-renew, lock, expiry, nameservers, EPP requests, bulk updates and Excel/CSV export.">
    <x-slot:actions>
        @if (auth()->user()->hasPermission('registrars.view'))
            <x-ui.button variant="outline" icon="globe-lock" :href="route('admin.registrars')">Registrars API</x-ui.button>
        @endif
        @if (auth()->user()->hasPermission('dns.view'))
            <x-ui.button variant="outline" icon="network" :href="route('admin.dns')">DNS Manager</x-ui.button>
        @endif
        <form method="GET" action="{{ route('admin.domains.export') }}" class="inline-flex">
            @foreach (request()->only(['q', 'status', 'registrar', 'auto_renew', 'expiring', 'from', 'to', 'tasks', 'epp', 'errors', 'ns', 'whmcs_pending', 'registered_from', 'registered_to', 'tld']) as $k => $v)
                @if (filled($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <x-ui.button type="submit" variant="primary" icon="download">Export CSV</x-ui.button>
        </form>
    </x-slot:actions>
</x-ui.page-header>

{{-- Compact KPI strip --}}
<section aria-label="Domain summary" class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
    <a href="{{ route('admin.domains') }}" class="rounded-xl border border-line-sky bg-paper px-4 py-3 shadow-xs transition hover:border-cobalt/50">
        <span class="block text-xs font-medium text-ink-soft">Total domains</span>
        <span class="price mt-1 block font-display text-2xl font-bold text-ink">{{ number_format($totalCount) }}</span>
    </a>
    <a href="{{ route('admin.domains', ['status' => 'active']) }}" class="rounded-xl border border-line-sky bg-paper px-4 py-3 shadow-xs transition hover:border-cobalt/50">
        <span class="block text-xs font-medium text-ink-soft">Active</span>
        <span class="price mt-1 block font-display text-2xl font-bold text-emerald-strong">{{ number_format($activeCount) }}</span>
    </a>
    <a href="{{ route('admin.domains', ['expiring' => '30']) }}" class="rounded-xl border border-line-sky bg-paper px-4 py-3 shadow-xs transition hover:border-cobalt/50">
        <span class="block text-xs font-medium text-ink-soft">Expiring in 30 days</span>
        <span class="price mt-1 block font-display text-2xl font-bold {{ $expiring30 ? 'text-amber-strong' : 'text-ink' }}">{{ number_format($expiring30) }}</span>
    </a>
    <a href="{{ route('admin.domains', ['auto_renew' => '1']) }}" class="rounded-xl border border-line-sky bg-paper px-4 py-3 shadow-xs transition hover:border-cobalt/50">
        <span class="block text-xs font-medium text-ink-soft">Auto-renew on</span>
        <span class="price mt-1 block font-display text-2xl font-bold text-cobalt">{{ number_format($autoRenewCount) }}</span>
    </a>
    <a href="{{ route('admin.domains', ['tasks' => '1']) }}" class="col-span-2 rounded-xl border border-line-sky bg-paper px-4 py-3 shadow-xs transition hover:border-cobalt/50 sm:col-span-1">
        <span class="block text-xs font-medium text-ink-soft">Needs staff action</span>
        <span class="price mt-1 block font-display text-2xl font-bold {{ ($waiting + $tasks + $eppRequests) ? 'text-danger' : 'text-ink' }}">{{ number_format($waiting + $tasks + $eppRequests) }}</span>
    </a>
</section>

{{-- Live nameserver check (domains:check-ns, every 30 minutes) + domains still pending in WHMCS --}}
@php
    $nsLabels = \App\Services\Domains\NameserverCheck::LABELS;
    $nsUnchecked = max(0, $totalCount - array_sum($nsCounts));
@endphp
<section aria-label="Nameserver check" class="mb-5 flex flex-wrap items-center gap-2 rounded-xl border border-line-sky bg-paper px-4 py-3 shadow-xs">
    <span class="mr-1 inline-flex items-center gap-1.5 text-sm font-semibold text-ink"><x-lucide name="server-cog" class="size-4 text-cobalt" />Live nameservers</span>
    @foreach ($nsLabels as $key => [$label, $pill])
        <a href="{{ route('admin.domains', ['ns' => $key]) }}" @class([$pill, 'hover:underline', 'ring-2 ring-cobalt/40' => request('ns') === $key])><span class="pill-dot" aria-hidden="true"></span>{{ $label }}: <span class="price">{{ number_format($nsCounts[$key] ?? 0) }}</span></a>
    @endforeach
    <a href="{{ route('admin.domains', ['ns' => 'unchecked']) }}" @class(['pill-muted', 'hover:underline', 'ring-2 ring-cobalt/40' => request('ns') === 'unchecked'])><span class="pill-dot" aria-hidden="true"></span>Not checked yet: <span class="price">{{ number_format($nsUnchecked) }}</span></a>
    @if ($whmcsPending)
        <a href="{{ route('admin.domains', ['whmcs_pending' => 1]) }}" @class(['pill-warn', 'hover:underline', 'ring-2 ring-cobalt/40' => request()->boolean('whmcs_pending')])><span class="pill-dot" aria-hidden="true"></span>Pending in WHMCS: <span class="price">{{ number_format($whmcsPending) }}</span></a>
    @endif
    <span class="w-full text-xs text-ink-soft">Read from public DNS every 30 minutes, a few hundred domains at a time. Tick domains and pick "Check live nameservers" to check them now.</span>
</section>

{{-- Clear labeled filter bar --}}
<form method="GET" action="{{ route('admin.domains') }}" class="mb-4 rounded-xl border border-line-sky bg-paper p-4 shadow-xs" role="search">
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-[minmax(0,1.5fr)_repeat(6,minmax(0,1fr))]">
        <div class="grid gap-1.5">
            <x-ui.label for="f-q">Search domain or client</x-ui.label>
            <x-ui.input id="f-q" name="q" type="search" icon="search" :value="$q" placeholder="Domain, email, name or #" />
        </div>
        <div class="grid gap-1.5">
            <x-ui.label for="f-status">Status</x-ui.label>
            <x-ui.select id="f-status" name="status" :selected="request('status', '')" :options="['' => 'All statuses', 'active' => 'Active', 'pending' => 'Pending', 'pending_transfer' => 'Transferring', 'expired' => 'Expired', 'cancelled' => 'Cancelled']" />
        </div>
        <div class="grid gap-1.5">
            <x-ui.label for="f-registrar">Registrar</x-ui.label>
            <x-ui.select id="f-registrar" name="registrar" :selected="request('registrar', '')">
                <option value="">All registrars</option>
                <option value="none" @selected(request('registrar') === 'none')>Manual (none)</option>
                @foreach ($registrars as $r)
                    <option value="{{ $r->id }}" @selected((string) request('registrar') === (string) $r->id)>{{ $r->label() }}</option>
                @endforeach
            </x-ui.select>
        </div>
        <div class="grid gap-1.5">
            <x-ui.label for="f-autorenew">Auto-renew</x-ui.label>
            <x-ui.select id="f-autorenew" name="auto_renew" :selected="request('auto_renew', '')" :options="['' => 'Any', '1' => 'Auto-renew on', '0' => 'Auto-renew off']" />
        </div>
        <div class="grid gap-1.5">
            <x-ui.label for="f-expiring">Expiry window</x-ui.label>
            <x-ui.select id="f-expiring" name="expiring" :selected="request('expiring', '')" :options="['' => 'Any time', '7' => 'Next 7 days', '30' => 'Next 30 days', '60' => 'Next 2 months', '90' => 'Next 3 months', 'expired' => 'Already expired']" />
        </div>
        <div class="grid gap-1.5">
            <x-ui.label for="f-from">Expires from</x-ui.label>
            <x-ui.input id="f-from" name="from" type="date" :value="request('from')" />
        </div>
        <div class="grid gap-1.5">
            <x-ui.label for="f-to">Expires to</x-ui.label>
            <x-ui.input id="f-to" name="to" type="date" :value="request('to')" />
        </div>
        <div class="grid gap-1.5">
            <x-ui.label for="f-reg-from">Registered from</x-ui.label>
            <x-ui.input id="f-reg-from" name="registered_from" type="date" :value="request('registered_from')" />
        </div>
        <div class="grid gap-1.5">
            <x-ui.label for="f-reg-to">Registered to</x-ui.label>
            <x-ui.input id="f-reg-to" name="registered_to" type="date" :value="request('registered_to')" />
        </div>
        <div class="grid gap-1.5">
            <x-ui.label for="f-tld">Extension</x-ui.label>
            <x-ui.input id="f-tld" name="tld" :value="request('tld')" placeholder=".com, .in, .co.in" />
        </div>
        <div class="grid gap-1.5">
            <x-ui.label for="f-tasks">Staff queue</x-ui.label>
            <x-ui.select id="f-tasks" name="tasks" :selected="request('tasks', '')" :options="['' => 'All domains', '1' => 'Waiting for staff']" />
        </div>
        <div class="grid gap-1.5">
            <x-ui.label for="f-ns">Nameservers</x-ui.label>
            <x-ui.select id="f-ns" name="ns" :selected="request('ns', '')" :options="['' => 'Any', 'ours' => 'Our nameservers', 'waiting' => 'Saved, not live yet', 'other' => 'Other nameservers', 'none' => 'No nameservers', 'unchecked' => 'Not checked yet']" />
        </div>
        <div class="grid gap-1.5">
            <x-ui.label for="f-per-page">Rows per page</x-ui.label>
            <x-ui.select id="f-per-page" name="per_page" :selected="(string) $perPage" :options="collect($perPageOptions)->mapWithKeys(fn ($n) => [(string) $n => $n.' rows'])->all()" />
        </div>
    </div>
    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-line-sky pt-3">
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button type="submit" variant="primary" size="sm" icon="list-filter">Apply filters</x-ui.button>
            @if (collect(['q', 'status', 'registrar', 'auto_renew', 'expiring', 'from', 'to', 'tasks', 'epp', 'errors', 'ns', 'whmcs_pending', 'registered_from', 'registered_to', 'tld'])->contains(fn ($k) => filled(request($k))))
                <x-ui.button variant="ghost" size="sm" :href="route('admin.domains')">Reset</x-ui.button>
            @endif
        </div>
        <p class="w-full text-xs text-ink-soft sm:w-auto">Renewal list: pick Expires from / to (or Next 2 or 3 months), Apply, then Export CSV. Add Status Active to leave out expired ones.</p>
        <p class="text-xs text-ink-soft">
            Showing <span class="font-semibold text-ink">{{ $domains->firstItem() ?? 0 }}–{{ $domains->lastItem() ?? 0 }}</span>
            of <span class="font-semibold text-ink">{{ number_format($domains->total()) }}</span> domains
        </p>
    </div>
</form>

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

{{-- Staff action queue (only shown for domains needing manual attention or showing a one-time EPP code) --}}
@if ($actionQueue->isNotEmpty())
    <section aria-label="Domain action queue" class="mb-5 grid gap-3">
        @foreach ($actionQueue as $domain)
            <x-ui.card :padding="false" class="border-amber/40">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-sky bg-amber-tint/40 px-4 py-2.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('admin.domains.show', $domain) }}" class="font-display font-semibold text-ink hover:text-cobalt">{{ $domain->name }}</a>
                        <span class="text-xs text-ink-soft">{{ $domain->user->email }}</span>
                    </div>
                    <x-status :status="$domain->status" />
                </div>
                <div class="grid gap-3 p-4">
                    @if ($domain->pending_action)
                        <p class="text-sm text-ink">
                            <strong>Paid {{ $domain->pending_since?->diffForHumans() }}:</strong>
                            {{ ['register' => 'register', 'transfer' => 'transfer in', 'renew' => 'renew'][$domain->pending_action] ?? $domain->pending_action }}
                            for {{ $domain->pending_years ?? 1 }} {{ str('year')->plural($domain->pending_years ?? 1) }} at the registrar.
                        </p>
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
                                <p>Reply with it in @if ($domain->epp_ticket_id && auth()->user()->hasPermission('tickets.view'))<a href="{{ route('admin.tickets.show', $domain->epp_ticket_id) }}" class="font-semibold text-cobalt underline">the client's ticket</a>@else the client's ticket @endif, then press Mark sent.</p>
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
                    @if ($domain->sync_error)
                        <x-ui.alert variant="destructive" title="Registrar error"><span class="break-words">{{ $domain->sync_error }}</span></x-ui.alert>
                    @endif
                    @if (in_array($domain->pending_action, ['register', 'transfer'], true) || ($domain->status === 'pending' && ! $domain->pending_action))
                        <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="flex flex-wrap items-end gap-3 rounded-lg border border-cobalt/25 bg-cobalt-tint/40 p-3">
                            @csrf
                            <div class="grid gap-1.5">
                                <x-ui.label for="reg-q-{{ $domain->id }}">Placed with</x-ui.label>
                                <x-ui.select id="reg-q-{{ $domain->id }}" name="registrar_id" size="sm">
                                    <option value="">Not listed</option>
                                    @foreach ($registrars as $registrar)
                                        <option value="{{ $registrar->id }}" @selected($registrar->id === $domain->registrar_id || (! $domain->registrar_id && $registrar->is_default))>{{ $registrar->label() }}</option>
                                    @endforeach
                                </x-ui.select>
                            </div>
                            <div class="grid gap-1.5">
                                <x-ui.label for="exp-qa-{{ $domain->id }}">Expires</x-ui.label>
                                <x-ui.input type="date" id="exp-qa-{{ $domain->id }}" name="expires_at" required class="h-8!" :value="($domain->expires_at ?? now()->addYears($domain->pending_years ?? 1))->toDateString()" />
                            </div>
                            <x-ui.button variant="primary" size="sm" name="action" value="mark_active" icon="check">Mark active</x-ui.button>
                        </form>
                    @endif
                    @if ($domain->pending_action === 'renew')
                        <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="flex flex-wrap items-end gap-3 rounded-lg border border-cobalt/25 bg-cobalt-tint/40 p-3">
                            @csrf
                            <div class="grid gap-1.5">
                                <x-ui.label for="exp-qr-{{ $domain->id }}">New expiry</x-ui.label>
                                <x-ui.input type="date" id="exp-qr-{{ $domain->id }}" name="expires_at" class="h-8!" :value="($domain->expires_at ?? now())->copy()->addYears($domain->pending_years ?? 1)->toDateString()" />
                            </div>
                            <x-ui.button variant="primary" size="sm" name="action" value="mark_renewed" icon="check">Mark renewed</x-ui.button>
                        </form>
                    @endif
                </div>
            </x-ui.card>
        @endforeach
    </section>
@endif

{{-- Bulk toolbar + WHMCS-style compact table --}}
<div class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line-sky bg-paper px-4 py-2.5 shadow-xs">
    <form id="domains-bulk-form" method="POST" action="{{ route('admin.domains.bulk') }}" class="flex flex-wrap items-center gap-2">
        @csrf
        <span class="text-xs font-semibold text-ink-soft">With selected:</span>
        <x-ui.select name="bulk_action" size="sm" aria-label="Bulk action for selected domains" :options="[
            'auto_renew_on' => 'Enable auto-renew',
            'auto_renew_off' => 'Disable auto-renew',
            'lock_on' => 'Lock domains',
            'lock_off' => 'Unlock domains',
            'sync' => 'Sync with registrar',
            'check_ns' => 'Check live nameservers',
        ]" />
        <x-ui.button type="submit" variant="outline" size="sm" icon="check">Apply</x-ui.button>
    </form>
    @error('ids')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
</div>

<x-ui.table label="Domains" :empty="$domains->isEmpty()" empty-title="No domains match" empty-text="Try another search or clear the filters." empty-icon="globe">
    <x-slot:head>
        <th scope="col" class="w-10"><input type="checkbox" id="domains-select-all" aria-label="Select all domains on this page" class="size-4 rounded border-line-strong text-cobalt focus:ring-cobalt"></th>
        <th scope="col">Domain & client</th>
        <th scope="col">Registrar</th>
        <th scope="col">Live nameservers</th>
        <th scope="col">Expiry</th>
        <th scope="col" class="num">Recurring</th>
        <th scope="col">Auto-renew · Lock</th>
        <th scope="col">Status</th>
        <th scope="col" class="text-right">Actions</th>
    </x-slot:head>
    @foreach ($domains as $domain)
        @php
            $manualRegistrar = $domain->registrar?->isManual();
            $expiringSoon = $domain->expires_at && $domain->expires_at->isFuture() && $domain->expires_at->lte(now()->addDays(30));
            $expiredDate = $domain->expires_at && $domain->expires_at->isPast();
        @endphp
        <tr>
            <td>
                <input type="checkbox" name="ids[]" value="{{ $domain->id }}" form="domains-bulk-form"
                       aria-label="Select {{ $domain->name }}" class="domain-row-check size-4 rounded border-line-strong text-cobalt focus:ring-cobalt">
            </td>
            <td class="min-w-48 max-w-[17rem]">
                <a href="{{ route('admin.domains.show', $domain) }}" class="block truncate font-semibold text-ink hover:text-cobalt hover:underline">{{ $domain->name }}</a>
                <span class="block truncate text-xs text-ink-soft" title="{{ $domain->user->email }}">
                    <a href="{{ route('admin.clients.show', $domain->user) }}" class="hover:text-cobalt hover:underline">{{ $domain->user->email }}</a>
                    @if ($domain->user->client_number) · #{{ $domain->user->client_number }}@endif
                </span>
            </td>
            <td class="whitespace-nowrap text-sm">{{ $domain->registrar?->label() ?? 'Manual (none)' }}</td>
            <td class="max-w-[14rem]"><x-domains.ns-status :domain="$domain" /></td>
            <td class="whitespace-nowrap">
                <span @class(['font-semibold', 'text-danger' => $expiredDate, 'text-amber-strong' => $expiringSoon, 'text-ink' => ! $expiredDate && ! $expiringSoon])>
                    {{ $domain->expires_at?->format('j M Y') ?? '—' }}
                </span>
                @if ($domain->registered_at)
                    <span class="block text-xs text-ink-soft">Reg {{ $domain->registered_at->format('j M Y') }}</span>
                @endif
            </td>
            <td class="num whitespace-nowrap font-semibold text-ink">
                <x-money :amount="$domain->recurring_amount" :currency="$domain->currency" />/yr
            </td>
            <td class="whitespace-nowrap">
                <div class="flex items-center gap-1.5">
                    <form method="POST" action="{{ route('admin.domains.action', $domain) }}">
                        @csrf
                        <x-ui.button type="submit" name="action" value="toggle_auto_renew" size="sm" icon="refresh-cw" class="h-7 px-2 text-xs" :variant="$domain->auto_renew ? 'secondary' : 'outline'" :title="'Auto-renew '.($domain->auto_renew ? 'on: click to turn off' : 'off: click to turn on')">
                            {{ $domain->auto_renew ? 'On' : 'Off' }}<span class="sr-only"> auto-renew for {{ $domain->name }}</span>
                        </x-ui.button>
                    </form>
                    <form method="POST" action="{{ route('admin.domains.action', $domain) }}">
                        @csrf
                        <x-ui.button type="submit" name="action" value="toggle_lock" size="sm" class="h-7 px-2 text-xs" :icon="$domain->registrar_lock ? 'lock' : 'lock-open'" :variant="$domain->registrar_lock ? 'secondary' : 'outline'" :title="$domain->registrar_lock ? 'Registrar lock on: click to unlock' : 'Unlocked: click to lock'">
                            {{ $domain->registrar_lock ? 'Locked' : 'Unlocked' }}
                        </x-ui.button>
                    </form>
                </div>
            </td>
            <td><x-status :status="$domain->status" /></td>
            <td class="whitespace-nowrap text-right">
                <div class="flex items-center justify-end gap-1">
                    <x-ui.button variant="outline" size="sm" :href="route('admin.domains.show', $domain)">Manage</x-ui.button>
                    @if (auth()->user()->hasPermission('dns.view'))
                        <x-ui.button variant="ghost" size="icon-sm" icon="network" :href="route('admin.dns.show', $domain)" title="DNS zone"><span class="sr-only">DNS for {{ $domain->name }}</span></x-ui.button>
                    @endif
                </div>
            </td>
        </tr>
    @endforeach
</x-ui.table>

<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-ink-soft">
        Showing <span class="font-semibold text-ink">{{ $domains->firstItem() ?? 0 }}–{{ $domains->lastItem() ?? 0 }}</span>
        of <span class="font-semibold text-ink">{{ number_format($domains->total()) }}</span> domains
    </p>
    <div>{{ $domains->links('admin.partials.pager') }}</div>
</div>

@push('scripts')
<script>
document.getElementById('domains-select-all')?.addEventListener('change', function (e) {
    document.querySelectorAll('.domain-row-check').forEach(cb => { cb.checked = e.target.checked; });
});
</script>
@endpush
@endsection
