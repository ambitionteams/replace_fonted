@extends('layouts.admin', ['title' => $domain->name])

@php
    $manualRegistrar = $domain->registrar?->isManual();
    $nsValues = array_values((array) ($domain->nameservers ?: $domain->expectedNameservers()));
@endphp

@section('admin')
<x-ui.page-header :title="$domain->name" icon="globe" :breadcrumb="[['Domains', route('admin.domains')], [$domain->name]]"
                  :description="'Owned by '.$domain->user->name.' ('.$domain->user->email.')'.($domain->user->client_number ? ' · Client #'.$domain->user->client_number : '')">
    <x-slot:actions>
        <x-ui.button variant="outline" icon="link-2" :href="route('admin.domains.mapping.show', $domain)">{{ $domain->mapped_at ? 'Mapped: nameservers' : 'Map to registrar' }}</x-ui.button>
        @if (auth()->user()->hasPermission('dns.view'))
            <x-ui.button variant="outline" icon="network" :href="route('admin.dns.show', $domain)">DNS Zone Editor</x-ui.button>
        @endif
        @if ($domain->registrar_id && ! $manualRegistrar)
            <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="inline-flex">@csrf
                <x-ui.button variant="outline" icon="refresh-cw" name="action" value="sync">Sync from registrar</x-ui.button>
            </form>
        @endif
        <form method="POST" action="{{ route('admin.domains.epp', $domain) }}" class="inline-flex">@csrf
            <input type="hidden" name="from" value="show">
            <x-ui.button variant="outline" icon="key-round">Get EPP code</x-ui.button>
        </form>
        <x-ui.button variant="secondary" icon="user-round" :href="route('admin.clients.show', $domain->user)">Client profile</x-ui.button>
        @if ($domain->canBeDeleted() && auth()->user()->hasPermission('domains.manage'))
            <x-ui.button type="button" variant="destructive-outline" icon="trash-2" data-dialog-open="domain-delete">Delete</x-ui.button>
        @endif
    </x-slot:actions>
</x-ui.page-header>

@if ($domain->canBeDeleted() && auth()->user()->hasPermission('domains.manage'))
    <x-ui.dialog.confirm id="domain-delete" :title="'Delete '.$domain->name.'?'" :action="route('admin.domains.destroy', $domain)" method="DELETE" confirm="Delete domain">
        The domain record and its DNS records here are removed from this client. Its invoices stay. Nothing changes at the registrar. This cannot be undone. Active domains can never be deleted.
    </x-ui.dialog.confirm>
@endif

@if (($shownEpp['id'] ?? null) === $domain->id)
    <x-ui.alert variant="success" icon="key-round" title="EPP / Auth code (shown once)" class="mb-6">
        <p>Copy this transfer code now — it is never saved in our database or logs:</p>
        <p class="mt-2 select-all break-all rounded-lg border border-emerald/30 bg-paper px-3 py-2 font-mono text-base font-semibold text-ink">{{ $shownEpp['code'] }}</p>
    </x-ui.alert>
@endif

@if ($domain->sync_error)
    <x-ui.alert variant="destructive" title="Registrar sync error" class="mb-6">{{ $domain->sync_error }}</x-ui.alert>
@endif

@if ($domain->manual_task)
    <x-ui.alert variant="info" icon="clipboard-list" title="Apply by hand at the registrar" class="mb-6">
        <ul class="list-disc pl-5">@foreach (explode("\n", $domain->manual_task) as $line)<li class="break-words">{{ $line }}</li>@endforeach</ul>
        <x-slot:actions>
            <form method="POST" action="{{ route('admin.domains.action', $domain) }}">@csrf
                <x-ui.button variant="outline" size="sm" name="action" value="task_done" icon="check">Done</x-ui.button>
            </form>
        </x-slot:actions>
    </x-ui.alert>
@endif

@if ($domain->hasOpenEppRequest())
    <x-ui.alert variant="info" icon="key-round" :title="'Client requested EPP code '.$domain->epp_requested_at->diffForHumans()" class="mb-6">
        Get the EPP code above, reply in @if ($domain->epp_ticket_id && auth()->user()->hasPermission('tickets.view'))<a href="{{ route('admin.tickets.show', $domain->epp_ticket_id) }}" class="font-semibold text-cobalt underline">the client's ticket</a>@else the client's ticket @endif, then press Mark sent.
        <x-slot:actions>
            <form method="POST" action="{{ route('admin.domains.action', $domain) }}">@csrf
                <x-ui.button variant="primary" size="sm" name="action" value="epp_sent" icon="mail-check">Mark sent</x-ui.button>
            </form>
        </x-slot:actions>
    </x-ui.alert>
@endif

@if ($domain->pending_action)
    <x-ui.card class="mb-6 border-cobalt/30 bg-cobalt-tint/30" title="Pending registrar fulfillment">
        <p class="mb-4 text-sm text-ink">
            Paid {{ $domain->pending_since?->diffForHumans() }}:
            <strong>{{ ['register' => 'Register', 'transfer' => 'Transfer in', 'renew' => 'Renew'][$domain->pending_action] ?? $domain->pending_action }}</strong>
            for {{ $domain->pending_years ?? 1 }} {{ str('year')->plural($domain->pending_years ?? 1) }}.
            @if ($domain->pending_action === 'renew' && $domain->expires_at)
                Expires {{ $domain->expires_at->format('j M Y') }}, after renewal {{ $domain->expires_at->copy()->addYears($domain->pending_years ?? 1)->format('j M Y') }}.
            @endif
        </p>
        @if ($apiRegistrar && in_array($domain->pending_action, ['register', 'renew'], true))
            <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="mb-4 flex flex-wrap items-center gap-3 rounded-lg border border-line-sky bg-paper px-4 py-3">
                @csrf
                <p class="min-w-0 flex-1 text-sm"><strong class="text-ink">Automatic:</strong> place it now through the {{ $apiRegistrar->label() }} API (charged to that account).</p>
                <x-ui.button variant="primary" name="action" value="api_purchase" icon="zap">{{ $domain->pending_action === 'renew' ? 'Renew' : 'Register' }} now at {{ $apiRegistrar->label() }}</x-ui.button>
            </form>
            <p class="mb-2 text-sm font-semibold text-ink">Or, bought by hand at the registrar:</p>
        @endif
        @if ($domain->pending_action === 'renew')
            <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <x-ui.field name="expires_at" type="date" label="New expiry date" :value="($domain->expires_at ?? now())->copy()->addYears($domain->pending_years ?? 1)->toDateString()" />
                <x-ui.button variant="primary" name="action" value="mark_renewed" icon="check">Mark renewed</x-ui.button>
            </form>
        @else
            <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <div class="grid gap-1.5">
                    <x-ui.label for="show-reg-pick">Placed with registrar</x-ui.label>
                    <x-ui.select id="show-reg-pick" name="registrar_id">
                        <option value="">Not listed</option>
                        @foreach ($registrars as $registrar)
                            <option value="{{ $registrar->id }}" @selected($registrar->id === $domain->registrar_id || (! $domain->registrar_id && $registrar->is_default))>{{ $registrar->label() }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
                <x-ui.field name="expires_at" type="date" label="Expiry date" required :value="($domain->expires_at ?? now()->addYears($domain->pending_years ?? 1))->toDateString()" />
                <x-ui.button variant="primary" name="action" value="mark_active" icon="check">Mark active</x-ui.button>
            </form>
        @endif
    </x-ui.card>
@endif

<div class="grid grid-cols-[minmax(0,1fr)] gap-6 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
    <div class="grid gap-6">
        {{-- WHMCS-style registration, registrar & billing editor --}}
        <x-ui.card title="Registration, registrar & billing" description="Update the assigned registrar, dates, renewal pricing, renewal invoice and registrar lock.">
            <form method="POST" action="{{ route('admin.domains.update', $domain) }}" class="grid gap-5" novalidate>
                @csrf @method('PUT')
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-ui.field class="sm:col-span-2" name="name" label="Domain name" :value="$domain->name" required autocomplete="off" hint="Change it when the domain was swapped for another one (e.g. the client's choice was taken). Its invoices and the hosting ordered with it follow the new name; amounts stay the same. Map it to the registrar again afterwards." />
                    <div class="grid gap-1.5">
                        <x-ui.label for="d-registrar">Registrar</x-ui.label>
                        <x-ui.select id="d-registrar" name="registrar_id">
                            <option value="">No registrar (manual)</option>
                            @foreach ($registrars as $r)
                                <option value="{{ $r->id }}" @selected((string) old('registrar_id', $domain->registrar_id) === (string) $r->id)>{{ $r->label() }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                    <x-ui.field name="status" label="Status" type="select" :value="$domain->status"
                                :options="['active' => 'Active', 'pending' => 'Pending', 'pending_transfer' => 'Transferring', 'expired' => 'Expired', 'cancelled' => 'Cancelled']" />
                    <x-ui.field name="registered_at" label="Registration date" type="date" :value="$domain->registered_at?->toDateString()" />
                    <x-ui.field name="expires_at" label="Expiry / next due date" type="date" :value="$domain->expires_at?->toDateString()" />
                    <x-ui.field name="first_payment_amount" :label="'First payment ('.$domain->currency.')'" type="number" step="0.01" min="0" :value="$domain->first_payment_amount" />
                    <x-ui.field name="recurring_amount" :label="'Recurring / yr ('.$domain->currency.')'" type="number" step="0.01" min="0" required :value="$domain->recurring_amount" />
                </div>
                <div class="grid gap-4 border-t border-line-sky pt-4 sm:grid-cols-2">
                    <x-ui.switch id="d-autorenew" name="auto_renew" value="1" label="Send renewal invoice" description="The client gets a renewal invoice before expiry. Renewing at the registrar is always done by your team after payment." :checked="old('auto_renew', $domain->auto_renew)" />
                    <x-ui.switch id="d-lock" name="registrar_lock" value="1" label="Registrar lock" description="Prevents unauthorized transfers; syncs with API registrar." :checked="old('registrar_lock', $domain->registrar_lock)" />
                </div>
                <div>
                    <x-ui.button variant="primary" icon="check">Save domain details</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        {{-- NS1–NS4 Nameservers manager --}}
        <x-ui.card title="Nameservers" :description="'Default site nameservers: '.implode(', ', $defaultNameservers).'. Saving pushes to the registrar API (or queues a staff task for manual registrars).'">
            <div class="mb-4 flex flex-wrap items-start justify-between gap-3 rounded-lg border border-line-sky bg-ice px-3 py-2.5">
                <div class="min-w-0">
                    <span class="block text-xs font-medium text-ink-soft">Live on public DNS{{ $domain->ns_checked_at ? ' · checked '.$domain->ns_checked_at->diffForHumans() : '' }}</span>
                    <div class="mt-1"><x-domains.ns-status :domain="$domain" /></div>
                </div>
                <form method="POST" action="{{ route('admin.domains.action', $domain) }}">
                    @csrf
                    <x-ui.button variant="outline" size="sm" name="action" value="check_ns" icon="refresh-cw">Check now</x-ui.button>
                </form>
            </div>
            <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="grid gap-4" novalidate>
                @csrf
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @for ($i = 0; $i < 4; $i++)
                        <x-ui.field :name="'ns_list['.$i.']'" :id="'d-ns-'.$i" :label="'Nameserver '.($i + 1).($i > 1 ? ' (optional)' : '')"
                                    :value="$nsValues[$i] ?? ''" :placeholder="'ns'.($i + 1).'.example.com'" input-class="font-mono text-sm" />
                    @endfor
                </div>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button variant="primary" name="action" value="nameservers" icon="check">Save & push nameservers</x-ui.button>
                </div>
            </form>
            @if (count($defaultNameservers) >= 2)
                <form method="POST" action="{{ route('admin.domains.action', $domain) }}" class="mt-3 border-t border-line-sky pt-3">
                    @csrf
                    <input type="hidden" name="ns" value="{{ implode(', ', $defaultNameservers) }}">
                    <x-ui.button variant="outline" size="sm" name="action" value="nameservers" icon="rotate-ccw">Reset to default nameservers</x-ui.button>
                </form>
            @endif
        </x-ui.card>
    </div>

    <div class="grid h-fit gap-6">
        <x-ui.card title="Domain overview">
            <dl class="grid gap-3 text-sm">
                <div class="flex justify-between gap-4 border-b border-line-sky pb-2"><dt>Status</dt><dd><x-status :status="$domain->status" /></dd></div>
                <div class="flex justify-between gap-4 border-b border-line-sky pb-2"><dt>TLD</dt><dd class="font-mono font-semibold text-ink">.{{ $domain->tld }}</dd></div>
                <div class="flex justify-between gap-4 border-b border-line-sky pb-2"><dt>EPP transfer lock</dt><dd class="font-semibold text-ink">{{ $domain->eppLocked() ? 'Locked until '.$domain->eppAvailableFrom()->format('j M Y') : 'Unlocked (60+ days)' }}</dd></div>
                <div class="flex justify-between gap-4 border-b border-line-sky pb-2"><dt>DNS zone</dt><dd class="font-semibold text-ink">{{ $domain->dnsProvider?->name ?? 'Not hosted locally' }}</dd></div>
                @if ($domain->order_id && auth()->user()->hasPermission('orders.view'))
                    <div class="flex justify-between gap-4"><dt>Original order</dt><dd><a href="{{ route('admin.orders.show', $domain->order_id) }}" class="font-semibold text-cobalt hover:underline">View order #{{ $domain->order_id }}</a></dd></div>
                @endif
            </dl>
        </x-ui.card>

        <x-ui.card title="Recent activity" :padding="false">
            @if ($logs->isEmpty())
                <p class="p-5 text-sm text-ink-soft">No domain events recorded yet.</p>
            @else
                <ul class="divide-y divide-line-sky">
                    @foreach ($logs as $log)
                        <li class="px-5 py-3 text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono text-xs font-semibold text-ink">{{ $log->action }}</span>
                                <span class="text-xs text-ink-soft">{{ $log->created_at?->diffForHumans() }}</span>
                            </div>
                            <p class="mt-0.5 text-xs text-ink-soft">{{ $log->user?->name ?? 'System' }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>
    </div>
</div>
@endsection
