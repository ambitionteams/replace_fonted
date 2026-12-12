@extends('layouts.admin', ['title' => 'DNS manager'])

@section('admin')
<x-ui.page-header icon="network" tone="cyan" title="DNS manager" description="Every client domain and its DNS zone. Zones live at a provider (Cloudflare or our PowerDNS server); records are edited here and published instantly.">
    @if (auth()->user()->hasPermission('dns.providers'))
        <x-slot:actions><x-ui.button variant="outline" icon="settings-2" :href="route('admin.dns.providers')">Providers & nameservers</x-ui.button></x-slot:actions>
    @endif
</x-ui.page-header>

<section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="DNS totals">
    <x-ui.stat label="Hosted zones" :value="number_format($stats['zones'])" icon="network" :href="route('admin.dns', ['filter' => 'hosted'])" />
    <x-ui.stat label="Records" :value="number_format($stats['records'])" icon="list" tone="indigo" />
    <x-ui.stat label="Zones with errors" :value="number_format($stats['errors'])" icon="triangle-alert" :tone="$stats['errors'] ? 'danger' : 'emerald'" :href="route('admin.dns', ['filter' => 'errors'])" />
    <x-ui.stat label="Active providers" :value="number_format($stats['providers'])" icon="cloud" />
</section>

@if (! $stats['providers'])
    <x-ui.alert variant="warning" title="No DNS provider yet" class="mt-6">
        Records are still pushed to each domain's registrar DNS. Connect Cloudflare or your PowerDNS VPS to host zones yourself.
        @if (auth()->user()->hasPermission('dns.providers'))
            <x-slot:actions><x-ui.button variant="primary" size="sm" icon="plus" :href="route('admin.dns.providers.create')">Add provider</x-ui.button></x-slot:actions>
        @endif
    </x-ui.alert>
@endif

<div class="mt-6 mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs">
    <form method="GET" class="min-w-0 flex-1 basis-56 sm:max-w-sm" role="search">
        <label for="dns-q" class="sr-only">Search domains</label>
        <x-ui.input id="dns-q" type="search" name="q" icon="search" :value="$q" placeholder="Search domains" />
        <input type="hidden" name="filter" value="{{ $filter }}">
    </form>
    <nav aria-label="Zone filter" class="inline-flex max-w-full gap-1 overflow-x-auto rounded-xl bg-ice p-1 ring-1 ring-inset ring-line">
        @foreach (['' => 'All', 'hosted' => 'Hosted with us', 'not-hosted' => 'Not hosted', 'errors' => 'Errors'] as $value => $label)
            <a href="{{ route('admin.dns', array_filter(['q' => $q, 'filter' => $value])) }}" aria-current="{{ ($filter ?? '') === $value ? 'true' : 'false' }}"
               @class(['inline-flex h-8 shrink-0 items-center whitespace-nowrap rounded-lg px-3 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30',
                   'bg-paper text-ink shadow-sm' => ($filter ?? '') === $value, 'text-ink-soft hover:text-ink' => ($filter ?? '') !== $value])>{{ $label }}</a>
        @endforeach
    </nav>
</div>

<x-ui.table label="DNS zones" :empty="$domains->isEmpty()" empty-title="No domains match" empty-icon="network">
    <x-slot:head><th scope="col">Domain</th><th scope="col">Client</th><th scope="col">DNS</th><th scope="col" class="num">Records</th><th scope="col">Last published</th><th scope="col"><span class="sr-only">Open</span></th></x-slot:head>
    @foreach ($domains as $domain)
        <tr>
            <td class="min-w-48"><span class="flex flex-wrap items-center gap-2"><a href="{{ route('admin.dns.show', $domain) }}" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $domain->name }}</a> <x-status :status="$domain->status" /></span></td>
            <td class="max-w-48 truncate">{{ $domain->user?->name }}</td>
            <td>
                @if ($domain->dns_error)
                    <x-ui.badge variant="danger" dot title="{{ $domain->dns_error }}">Error</x-ui.badge>
                @elseif ($domain->hasDnsZone())
                    <x-ui.badge variant="success" dot>{{ $domain->dnsProvider?->driverLabel() }}</x-ui.badge>
                @else
                    <x-ui.badge variant="muted">Registrar DNS</x-ui.badge>
                @endif
            </td>
            <td class="num">{{ $domain->dns_records_count }}</td>
            <td class="whitespace-nowrap">{{ $domain->dns_synced_at?->diffForHumans() ?? 'Never' }}</td>
            <td class="text-right"><x-ui.button variant="secondary" size="sm" :href="route('admin.dns.show', $domain)">Manage zone<span class="sr-only"> {{ $domain->name }}</span></x-ui.button></td>
        </tr>
    @endforeach
</x-ui.table>
<div class="mt-4">{{ $domains->links('admin.partials.pager') }}</div>
@endsection
