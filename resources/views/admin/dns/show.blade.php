@extends('layouts.admin', ['title' => 'DNS · '.$domain->name])

@php
    $provider = $domain->dnsProvider;
    $hosted = $domain->hasDnsZone();
@endphp

@section('admin')
<x-ui.page-header icon="network" tone="cyan" :title="$domain->name" :breadcrumb="[['DNS manager', route('admin.dns')], [$domain->name]]">
    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
        <x-status :status="$domain->status" />
        <span>Client <a href="{{ route('admin.clients.show', $domain->user) }}" class="font-semibold text-cobalt hover:underline">{{ $domain->user?->name }}</a>
            · Registrar {{ $domain->registrar?->name ?? 'not connected' }}
            · {{ $hosted ? 'DNS at '.$provider->name : 'DNS at the registrar' }}</span>
    </div>
    <x-slot:actions>
        @if ($hosted)
            <form method="POST" action="{{ route('admin.dns.sync', $domain) }}">@csrf<x-ui.button variant="outline" icon="refresh-cw">Publish all</x-ui.button></form>
        @endif
        <x-ui.dropdown id="dns-more" label="More zone actions" trigger-class="inline-flex h-9.5 items-center gap-2 rounded-lg border border-line-strong bg-paper px-3 text-sm font-semibold text-ink shadow-xs hover:bg-cloud focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30">
            <x-slot:trigger>More<x-lucide name="chevron-down" class="size-4" /></x-slot:trigger>
            @if ($hosted)<x-ui.dropdown.item icon="cloud-download" data-dialog-open="dns-import">Import from {{ $provider->driverLabel() }}…</x-ui.dropdown.item>@endif
            <x-ui.dropdown.item icon="rotate-ccw" data-dialog-open="dns-reset">Reset to defaults…</x-ui.dropdown.item>
            @if ($hosted)
                <x-ui.dropdown.separator />
                <x-ui.dropdown.item icon="trash-2" variant="destructive" data-dialog-open="dns-disable">Delete zone at provider…</x-ui.dropdown.item>
            @endif
        </x-ui.dropdown>
    </x-slot:actions>
</x-ui.page-header>

@if ($hosted)
    <x-ui.dialog.confirm id="dns-import" :title="'Import from '.$provider->name.'?'" :action="route('admin.dns.import', $domain)" confirm="Replace records" variant="primary" icon="cloud-download">
        The records here are replaced with the ones at {{ $provider->name }}.
    </x-ui.dialog.confirm>
    <x-ui.dialog.confirm id="dns-disable" :title="'Delete the zone at '.$provider->name.'?'" :action="route('admin.dns.disable', $domain)" confirm="Delete zone">
        The domain stops resolving there; records stay saved here.
    </x-ui.dialog.confirm>
@endif
<x-ui.dialog.confirm id="dns-reset" title="Reset to the default records?" :action="route('admin.dns.reset', $domain)" confirm="Reset records">
    All records are replaced with the default set (website, www, mail, SPF).
</x-ui.dialog.confirm>

@if ($domain->dns_error)
    <x-ui.alert variant="destructive" title="The last publish failed" class="mb-6"><span class="break-words">{{ $domain->dns_error }}</span></x-ui.alert>
@endif

<div class="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
    <div class="grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-3">
        <x-dns.nameservers :domain="$domain" :status="$status" :check-url="route('admin.dns.show', [$domain, 'check' => 1])" />
        @if ($status['state'] !== 'ok' && $domain->status === 'active')
            <x-ui.button type="button" variant="primary" icon="arrow-right-left" class="w-full" data-dialog-open="dns-point">Point nameservers here</x-ui.button>
            <x-ui.dialog.confirm id="dns-point" :title="'Point '.$domain->name.' here?'" :action="route('admin.dns.point', $domain)" confirm="Set nameservers" variant="primary" icon="arrow-right-left">
                The nameservers at the registrar are set to {{ implode(', ', $status['expected']) }}.
            </x-ui.dialog.confirm>
        @endif
    </div>
    <x-ui.card as="section" class="min-w-0" title="DNS hosting" :description="$hosted ? 'Where this zone is published.' : null" aria-labelledby="h-provider">
        @if ($hosted)
            <dl class="grid gap-2 text-sm">
                <div class="flex justify-between gap-3"><dt>Provider</dt><dd class="font-semibold text-ink">{{ $provider->name }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Type</dt><dd class="font-semibold text-ink">{{ $provider->driverLabel() }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Zone ID</dt><dd class="truncate font-mono text-xs text-ink-strong" title="{{ $domain->dns_zone_id }}">{{ $domain->dns_zone_id }}</dd></div>
            </dl>
        @elseif ($providers->isNotEmpty())
            <p class="text-sm">Host this zone on our DNS. We copy the records, publish them and point the nameservers.</p>
            <form method="POST" action="{{ route('admin.dns.enable', $domain) }}" class="mt-4 grid gap-3">
                @csrf
                <x-ui.field name="provider" id="dns-provider" label="Provider" type="select" :options="$providers->mapWithKeys(fn ($p) => [$p->id => $p->name.' ('.$p->driverLabel().')'.($p->is_default ? ' · default' : '')])->all()" />
                <x-ui.button variant="primary" icon="power" class="w-full">Create DNS zone</x-ui.button>
            </form>
        @else
            <p class="text-sm">No DNS provider is connected, so records are pushed to the registrar's DNS.</p>
            @if (auth()->user()->hasPermission('dns.providers'))<x-ui.button variant="secondary" class="mt-3 w-full" :href="route('admin.dns.providers.create')">Add a provider</x-ui.button>@endif
        @endif
    </x-ui.card>
</div>

<x-ui.card as="section" id="zone" class="mt-6 min-w-0 scroll-mt-24" aria-labelledby="h-zone" :padding="false">
    <x-ui.card.header border>
        <x-ui.card.title id="h-zone">Zone records</x-ui.card.title>
        <x-ui.card.description>{{ $domain->dns_synced_at ? 'Published '.$domain->dns_synced_at->diffForHumans() : 'Not published yet' }}</x-ui.card.description>
    </x-ui.card.header>
    <div class="p-6">
        <x-dns.zone-editor :domain="$domain" :records="$records" routes="admin.dns.records"
            :can-proxy="$provider?->driver === 'cloudflare'" :export-url="route('admin.dns.export', $domain)" />
    </div>
</x-ui.card>
<p class="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-sm"><span class="inline-flex items-center gap-1.5"><x-lucide name="clock" class="size-4 text-cobalt" />Changes reach resolvers after the old TTL runs out.</span><span class="inline-flex items-center gap-1.5"><x-lucide name="mail" class="size-4 text-cobalt" />Never proxy mail hostnames.</span><span class="inline-flex items-center gap-1.5"><x-lucide name="scroll-text" class="size-4 text-cobalt" />Every change is in the audit log.</span></p>
@endsection
