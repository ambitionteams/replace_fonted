@extends('layouts.client', ['title' => 'My domains'])

@section('client')
<x-ui.page-header icon="globe" tone="emerald-strong" title="My domains" description="Nameservers, DNS records, transfer codes and renewals.">
    <x-slot:actions>
        <x-ui.button variant="outline" icon="arrow-right-left" :href="route('domains.transfer')">Transfer in</x-ui.button>
        <x-ui.button variant="primary" icon="search" :href="route('domains.index')">Register a domain</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@if ($domains->total() > 0 || $q !== '')
    <x-ui.list-search label="Search your domains" placeholder="Domain name" :count="$domains->total()" />
@endif

<x-ui.table :empty="$domains->isEmpty()" label="Your domains" caption="Your domains" class="[&_caption]:sr-only">
    <x-slot:head><th scope="col">Domain</th><th scope="col">Status</th><th scope="col">Expires</th><th scope="col">Renews at</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
    <x-slot:emptyState>
        @if ($q !== '')
        <x-ui.empty-state icon="search" title="No domain matches" description="Check the spelling, or clear the search to see all {{ $totalDomains }} domains." class="border-0" />
        @else
        <x-ui.empty-state icon="globe" title="No domains yet" description="Search for your name, or bring a domain you already own." class="border-0">
            <x-ui.button variant="primary" icon="search" :href="route('domains.index')">Find a domain</x-ui.button>
            <x-ui.button variant="outline" :href="route('domains.transfer')">Transfer a domain</x-ui.button>
        </x-ui.empty-state>
        @endif
    </x-slot:emptyState>
    @foreach ($domains as $domain)
        <tr>
            <td>
                <a href="{{ route('dashboard.domains.show', $domain) }}" class="flex items-center gap-2.5 font-semibold text-ink hover:text-cobalt">
                    <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide name="globe" class="size-4" /></span>{{ $domain->name }}
                </a>
            </td>
            <td><x-status :status="$domain->status" /></td>
            <td class="whitespace-nowrap">
                {{ $domain->expires_at?->format('j M Y') ?? '—' }}
                @if ($domain->expires_at && $domain->status === 'active' && $domain->expires_at->isBefore(now()->addDays(30)))
                    <x-ui.badge variant="warning" class="ml-1">Soon</x-ui.badge>
                @endif
            </td>
            <td class="whitespace-nowrap"><x-money :amount="$domain->recurring_amount" :currency="$domain->currency" />/yr</td>
            <td class="text-right">
                <div class="flex justify-end gap-2">
                    @if ($domain->expires_at && $domain->expires_at->isBefore(now()->addDays(60)) && $domain->renewal()['open'])
                        <x-ui.button size="sm" variant="secondary" icon="refresh-cw" :href="route('dashboard.domains.renew.form', $domain)">Renew<span class="sr-only"> {{ $domain->name }}</span></x-ui.button>
                    @endif
                    <x-ui.button size="sm" variant="outline" :href="route('dashboard.domains.show', $domain)">Manage<span class="sr-only"> {{ $domain->name }}</span></x-ui.button>
                </div>
            </td>
        </tr>
    @endforeach
</x-ui.table>
<x-ui.pagination :paginator="$domains" />
@endsection
