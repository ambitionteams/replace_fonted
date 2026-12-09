@extends('layouts.admin', ['title' => 'DNS manager'])

@section('admin')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold">DNS manager</h1>
        <p class="mt-1 max-w-3xl">Every client domain and its DNS zone. Zones live at a provider (Cloudflare or our PowerDNS server); records are edited here and published instantly.</p>
    </div>
    @if (auth()->user()->hasPermission('dns.providers'))
        <a href="{{ route('admin.dns.providers') }}" class="btn-outline px-4 py-2.5 text-sm"><x-lucide name="settings-2" class="size-4" />Providers & nameservers</a>
    @endif
</div>

<section class="mt-8 grid grid-cols-2 gap-4 lg:grid-cols-4" aria-label="DNS totals">
    @foreach ([
        ['Hosted zones', $stats['zones'], 'network', 'bg-cobalt-tint text-cobalt', 'hosted'],
        ['Records', $stats['records'], 'list', 'bg-indigo-tint text-indigo', null],
        ['Zones with errors', $stats['errors'], 'triangle-alert', $stats['errors'] ? 'bg-danger-tint text-danger' : 'bg-emerald-tint text-emerald-strong', 'errors'],
        ['Active providers', $stats['providers'], 'cloud', 'bg-cobalt-tint text-cobalt', null],
    ] as [$label, $value, $icon, $tint, $link])
        <a @if ($link) href="{{ route('admin.dns', ['filter' => $link]) }}" @endif class="kpi">
            <span class="grid size-10 place-items-center rounded-xl {{ $tint }}"><x-lucide :name="$icon" class="size-5" /></span>
            <p class="mt-3 font-display text-3xl font-bold text-ink">{{ number_format($value) }}</p>
            <p class="text-sm font-semibold text-ink-strong">{{ $label }}</p>
        </a>
    @endforeach
</section>

@if (! $stats['providers'])
    <div class="mt-5 flex flex-wrap items-center gap-4 rounded-[var(--radius-panel)] border border-amber/40 bg-amber-tint p-5">
        <x-lucide name="triangle-alert" class="size-6 text-amber-strong" />
        <p class="flex-1 text-ink-strong"><span class="font-semibold">No DNS provider yet.</span> Records are still pushed to each domain's registrar DNS. Connect Cloudflare or your PowerDNS VPS to host zones yourself.</p>
        @if (auth()->user()->hasPermission('dns.providers'))<a href="{{ route('admin.dns.providers.create') }}" class="btn-primary px-4 py-2.5 text-sm"><x-lucide name="plus" class="size-4" />Add provider</a>@endif
    </div>
@endif

<div class="card mt-5 p-2">
    <form method="GET" class="flex flex-wrap items-center gap-2 p-3" role="search">
        <label class="relative min-w-0 flex-1 sm:max-w-sm">
            <span class="sr-only">Search domains</span>
            <x-lucide name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-soft" />
            <input type="search" name="q" value="{{ $q }}" placeholder="Search domains" class="w-full rounded-[var(--radius-control)] border border-line-strong bg-paper py-2 pl-9 pr-3 text-sm text-ink focus:border-cobalt focus:outline-none">
        </label>
        @foreach (['' => 'All', 'hosted' => 'Hosted with us', 'not-hosted' => 'Not hosted', 'errors' => 'Errors'] as $value => $label)
            <a href="{{ route('admin.dns', array_filter(['q' => $q, 'filter' => $value])) }}" class="zone-chip" aria-pressed="{{ ($filter ?? '') === $value ? 'true' : 'false' }}">{{ $label }}</a>
        @endforeach
        <input type="hidden" name="filter" value="{{ $filter }}">
    </form>
    <div class="overflow-x-auto">
        <table class="data-table min-w-[52rem]">
            <caption class="sr-only">DNS zones</caption>
            <thead><tr><th scope="col">Domain</th><th scope="col">Client</th><th scope="col">DNS</th><th scope="col">Records</th><th scope="col">Last published</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
            <tbody>
                @forelse ($domains as $domain)
                    <tr>
                        <td><a href="{{ route('admin.dns.show', $domain) }}" class="font-semibold text-ink hover:text-cobalt">{{ $domain->name }}</a> <x-status :status="$domain->status" /></td>
                        <td class="max-w-48 truncate">{{ $domain->user?->name }}</td>
                        <td>
                            @if ($domain->dns_error)
                                <span class="pill-bad" title="{{ $domain->dns_error }}"><span class="pill-dot"></span>Error</span>
                            @elseif ($domain->hasDnsZone())
                                <span class="pill-good"><span class="pill-dot"></span>{{ $domain->dnsProvider?->driverLabel() }}</span>
                            @else
                                <span class="pill-muted">Registrar DNS</span>
                            @endif
                        </td>
                        <td>{{ $domain->dns_records_count }}</td>
                        <td class="whitespace-nowrap">{{ $domain->dns_synced_at?->diffForHumans() ?? 'Never' }}</td>
                        <td class="text-right"><a href="{{ route('admin.dns.show', $domain) }}" class="btn-soft px-3 py-1.5 text-sm">Manage zone</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center">No domains match.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($domains->hasPages())<div class="px-3 py-3">{{ $domains->links() }}</div>@endif
</div>
@endsection
