@extends('layouts.admin', ['title' => 'DNS · '.$domain->name])

@php
    $provider = $domain->dnsProvider;
    $hosted = $domain->hasDnsZone();
@endphp

@section('admin')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('admin.dns') }}" class="font-semibold text-cobalt hover:underline">DNS manager</a> <span aria-hidden="true">/</span> {{ $domain->name }}</nav>
<div class="mt-3 flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="flex flex-wrap items-center gap-3 text-3xl font-bold">{{ $domain->name }} <x-status :status="$domain->status" /></h1>
        <p class="mt-1">
            Client <a href="{{ route('admin.clients.show', $domain->user) }}" class="font-semibold text-cobalt hover:underline">{{ $domain->user?->name }}</a>
            · Registrar {{ $domain->registrar?->name ?? 'not connected' }}
            · {{ $hosted ? 'DNS at '.$provider->name : 'DNS at the registrar' }}
        </p>
    </div>
    <div class="flex flex-wrap gap-2">
        @if ($hosted)
            <form method="POST" action="{{ route('admin.dns.sync', $domain) }}">@csrf<button class="btn-outline px-3.5 py-2 text-sm"><x-lucide name="refresh-cw" class="size-4" />Publish all</button></form>
            <form method="POST" action="{{ route('admin.dns.import', $domain) }}" data-confirm="Replace the records here with the ones at {{ $provider->name }}?">@csrf<button class="btn-outline px-3.5 py-2 text-sm"><x-lucide name="cloud-download" class="size-4" />Import from {{ $provider->driverLabel() }}</button></form>
        @endif
        <form method="POST" action="{{ route('admin.dns.reset', $domain) }}" data-confirm="Replace all records with the default set (website, www, mail, SPF)?">@csrf<button class="btn-outline px-3.5 py-2 text-sm"><x-lucide name="rotate-ccw" class="size-4" />Reset to defaults</button></form>
    </div>
</div>

@if ($domain->dns_error)
    <div role="alert" class="mt-6 flex items-start gap-3 rounded-[var(--radius-panel)] border border-danger/30 bg-danger-tint p-4 text-danger">
        <x-lucide name="circle-alert" class="mt-0.5 size-5 shrink-0" />
        <div class="min-w-0"><p class="font-semibold">The last publish failed</p><p class="break-words text-sm">{{ $domain->dns_error }}</p></div>
    </div>
@endif

<div class="mt-6 grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
    <div class="space-y-3">
        <x-dns.nameservers :domain="$domain" :status="$status" :check-url="route('admin.dns.show', [$domain, 'check' => 1])" />
        @if ($status['state'] !== 'ok' && $domain->status === 'active')
            <form method="POST" action="{{ route('admin.dns.point', $domain) }}" data-confirm="Set the nameservers of {{ $domain->name }} at the registrar to {{ implode(', ', $status['expected']) }}?">
                @csrf<button class="btn-primary w-full text-sm"><x-lucide name="arrow-right-left" class="size-4" />Point nameservers here</button>
            </form>
        @endif

    </div>
    <section class="card p-5" aria-labelledby="h-provider">
            <h2 id="h-provider" class="font-display text-lg font-semibold text-ink">DNS hosting</h2>
            @if ($hosted)
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt>Provider</dt><dd class="font-semibold text-ink">{{ $provider->name }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>Type</dt><dd class="font-semibold text-ink">{{ $provider->driverLabel() }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>Zone ID</dt><dd class="truncate font-mono text-xs text-ink-strong" title="{{ $domain->dns_zone_id }}">{{ $domain->dns_zone_id }}</dd></div>
                </dl>
                <form method="POST" action="{{ route('admin.dns.disable', $domain) }}" class="mt-4" data-confirm="Delete the zone at {{ $provider->name }}? The domain stops resolving there; records stay saved here.">
                    @csrf<button class="text-sm font-semibold text-danger hover:underline">Delete zone at provider</button>
                </form>
            @elseif ($providers->isNotEmpty())
                <p class="mt-1 text-sm">Host this zone on our DNS. We copy the records, publish them and point the nameservers.</p>
                <form method="POST" action="{{ route('admin.dns.enable', $domain) }}" class="mt-4 space-y-3">
                    @csrf
                    <label for="dns-provider" class="field-label">Provider</label>
                    <select id="dns-provider" name="provider" class="field py-2.5">
                        @foreach ($providers as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->driverLabel() }}){{ $p->is_default ? ' · default' : '' }}</option>@endforeach
                    </select>
                    <button class="btn-primary w-full text-sm"><x-lucide name="power" class="size-4" />Create DNS zone</button>
                </form>
            @else
                <p class="mt-1 text-sm">No DNS provider is connected, so records are pushed to the registrar's DNS.</p>
                @if (auth()->user()->hasPermission('dns.providers'))<a href="{{ route('admin.dns.providers.create') }}" class="btn-soft mt-3 w-full text-sm">Add a provider</a>@endif
            @endif
        </section>

</div>

<div class="mt-5">
    <section id="zone" class="card min-w-0 scroll-mt-24 p-6" aria-labelledby="h-zone">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="h-zone" class="text-xl font-bold">Zone records</h2>
            <span class="text-sm">{{ $domain->dns_synced_at ? 'Published '.$domain->dns_synced_at->diffForHumans() : 'Not published yet' }}</span>
        </div>
        <x-dns.zone-editor class="mt-4" :domain="$domain" :records="$records" routes="admin.dns.records"
            :can-proxy="$provider?->driver === 'cloudflare'" :export-url="route('admin.dns.export', $domain)" />
    </section>
    <p class="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-sm"><span class="inline-flex items-center gap-1.5"><x-lucide name="clock" class="size-4 text-cobalt" />Changes reach resolvers after the old TTL runs out.</span><span class="inline-flex items-center gap-1.5"><x-lucide name="mail" class="size-4 text-cobalt" />Never proxy mail hostnames.</span><span class="inline-flex items-center gap-1.5"><x-lucide name="scroll-text" class="size-4 text-cobalt" />Every change is in the audit log.</span></p>
</div>
@endsection
