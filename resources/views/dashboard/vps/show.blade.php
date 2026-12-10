@extends('layouts.client', ['title' => 'Server '.($status->hostname ?: $service->domain ?: $service->name())])

@php
    $pills = ['running' => ['Running', 'pill-good'], 'stopped' => ['Stopped', 'pill-muted'], 'suspended' => ['Suspended', 'pill-bad'], 'unknown' => ['Status unknown', 'pill-warn']];
    [$stateText, $stateClass] = $pills[$status->state] ?? $pills['unknown'];
    $simulated = $node->driver === 'simulator';
    $serverName = $status->hostname ?: $service->domain ?: $service->name();
@endphp

@section('client')
<x-ui.page-header :title="$serverName" icon="server" :breadcrumb="[['VPS & cloud servers', route('dashboard.vps')], [$status->hostname ?: $service->domain ?: 'Server']]"
                  :description="$service->name().($node->location ? ' · '.$node->location : '')" class="[&_h1]:break-all">
    <p class="mt-2 flex flex-wrap items-center gap-2">
        <span class="{{ $stateClass }}" data-vps-state><span class="pill-dot"></span>{{ $stateText }}</span>
        @if ($simulated)<x-ui.badge variant="info">Simulated server (test mode)</x-ui.badge>@endif
    </p>
    <x-slot:actions>
        <x-ui.button variant="outline" icon="receipt-indian-rupee" :href="route('dashboard.services.show', $service)">Billing & plan</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@unless ($active)
    <x-ui.alert variant="destructive" title="This server is suspended{{ $service->suspension_reason ? ': '.$service->suspension_reason : '' }}">
        Power and reinstall controls come back once it's active.
        <x-slot:actions><x-ui.button size="sm" variant="outline" :href="route('dashboard.invoices')">See invoices</x-ui.button></x-slot:actions>
    </x-ui.alert>
@endunless

<x-vps.panel :service="$service" :node="$node" :status="$status" :features="$features" :systems="$systems" :keys="$keys" :active="$active"
             :secret="$secret" :secret-label="$secretLabel" :console="$console" :ticket-url="route('dashboard.tickets.create')"
             :routes="['status' => 'dashboard.vps.status', 'power' => 'dashboard.vps.power', 'console' => 'dashboard.vps.console', 'password' => 'dashboard.vps.password', 'reinstall' => 'dashboard.vps.reinstall']">
    {{-- ============================== SSH KEYS ============================== --}}
    <x-ui.card as="section" class="min-w-0 xl:col-span-2" aria-labelledby="h-keys">
        <x-ui.card.header>
            <x-ui.card.title id="h-keys" class="flex items-center gap-2"><x-lucide name="key-square" class="size-5 text-cobalt" />SSH keys</x-ui.card.title>
            <x-ui.card.description>Keys saved on your account. Pick them when you reinstall a server and they're added for root, so you can log in without a password.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content class="space-y-5">
            @if ($keys->isNotEmpty())
                <ul class="divide-y divide-line-sky rounded-lg border border-line-sky">
                    @foreach ($keys as $key)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <span class="min-w-0"><span class="block font-semibold text-ink">{{ $key->name }}</span><span class="block break-all font-mono text-xs">{{ $key->fingerprint }}</span></span>
                            <x-ui.button type="button" size="sm" variant="destructive-outline" icon="trash-2" data-dialog-open="del-key-{{ $key->id }}">Delete<span class="sr-only"> {{ $key->name }}</span></x-ui.button>
                            <x-ui.dialog.confirm :id="'del-key-'.$key->id" title="Delete the SSH key {{ $key->name }}?" :action="route('dashboard.ssh-keys.destroy', $key)" method="DELETE" confirm="Delete key">
                                Servers that already have this key keep it. It won't be offered for new reinstalls.
                            </x-ui.dialog.confirm>
                        </li>
                    @endforeach
                </ul>
            @endif
            <form method="POST" action="{{ route('dashboard.ssh-keys.store') }}" class="grid grid-cols-1 gap-3 md:grid-cols-[14rem_minmax(0,1fr)_auto] md:items-end" novalidate>
                @csrf
                <x-ui.field name="name" id="ssh-name" label="Key name" bag="ssh" placeholder="Laptop" maxlength="60" />
                <x-ui.field name="public_key" id="ssh-key" label="Public key" type="textarea" bag="ssh" rows="1" spellcheck="false" placeholder="ssh-ed25519 AAAA… you@laptop" input-class="font-mono text-sm" class="min-w-0" />
                <x-ui.button variant="outline" icon="plus">Add key</x-ui.button>
            </form>
        </x-ui.card.content>
    </x-ui.card>
</x-vps.panel>
@endsection
