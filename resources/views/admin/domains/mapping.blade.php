@extends('layouts.admin', ['title' => 'Domain mapping'])

@section('admin')
<x-ui.page-header icon="link-2" tone="cobalt" title="Domain mapping" :breadcrumb="[['Domains', route('admin.domains')], ['Domain mapping']]" description="Every active domain, with its client and the registrar account that holds it. Map a domain once (client + registrar API) and its nameservers change through the registrar, here and from the client area." />

<section class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3" aria-label="Mapping summary">
    <x-ui.stat label="Active domains" icon="globe" tone="cobalt" :href="route('admin.domains.mapping')">{{ number_format($activeCount) }}</x-ui.stat>
    <x-ui.stat label="Mapped" icon="link-2" tone="emerald" hint="Confirmed by the registrar: nameservers change automatically" :href="route('admin.domains.mapping', ['mapped' => '1'])">{{ number_format($mappedCount) }}</x-ui.stat>
    <x-ui.stat label="Not mapped" icon="unlink" tone="amber" hint="Nameserver changes wait for your team" :href="route('admin.domains.mapping', ['mapped' => '0'])">{{ number_format(max(0, $activeCount - $mappedCount)) }}</x-ui.stat>
</section>

@if ($apiRegistrars->isEmpty())
    <x-ui.alert variant="warning" icon="key-round" class="mb-6" title="No registrar API saved yet">
        Open any domain with Map and use “Add a registrar account” (user name + API key), or save it under @can('registrars.view')<a href="{{ route('admin.registrars') }}" class="font-semibold text-cobalt hover:underline">Registrars</a>@else<span class="font-semibold text-ink">Registrars</span>@endcan. You can add as many accounts of one registrar as you have.
    </x-ui.alert>
@endif

@can('domains.manage')
<details class="card mb-6 p-0" @if ($errors->add->any()) open @endif>
    <summary class="flex cursor-pointer items-center gap-2 px-6 py-4 font-semibold text-ink"><x-lucide name="circle-plus" class="size-5 text-cobalt" />Add and map a domain that is not listed</summary>
    <form method="POST" action="{{ route('admin.domains.mapping.store') }}" class="grid gap-4 border-t border-line-sky p-6 md:grid-cols-[1fr_1fr_1fr_auto] md:items-end" novalidate>
        @csrf
        <x-form.field name="name" id="am-name" label="Domain" placeholder="example.com" bag="add" required />
        <x-form.field name="email" id="am-email" label="Client's login email" type="email" placeholder="client@mail.com" bag="add" required />
        <x-ui.field name="registrar_id" id="am-registrar" label="Registrar account" type="select" bag="add" :options="['' => 'Choose'] + $apiRegistrars->mapWithKeys(fn ($r) => [$r->id => $r->accountLabel()])->all()" required />
        <x-ui.button variant="primary" icon="link-2">Add and map</x-ui.button>
        <p class="text-sm md:col-span-4">For a domain bought straight at the registrar. It is added to the client's account as active; the registrar must confirm it is in that account, then its expiry and nameservers are read from there.</p>
    </form>
</details>
@endcan

<form method="GET" class="mb-4 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs" role="search">
    <div class="flex flex-wrap items-end gap-3">
        <div class="grid min-w-0 flex-1 basis-64 gap-1.5 sm:max-w-lg">
            <x-ui.label for="m-q">Domain or client</x-ui.label>
            <x-ui.input id="m-q" name="q" type="search" icon="search" :value="request('q')" placeholder="example.com, client@mail.com, client #" />
        </div>
        <div class="grid min-w-[10rem] gap-1.5">
            <x-ui.label for="m-mapped">Mapping</x-ui.label>
            <x-ui.select id="m-mapped" name="mapped" :options="['' => 'All', '1' => 'Mapped', '0' => 'Not mapped']" :selected="request('mapped', '')" />
        </div>
        <div class="grid min-w-[10rem] gap-1.5">
            <x-ui.label for="m-registrar">Registrar</x-ui.label>
            <x-ui.select id="m-registrar" name="registrar" :options="['' => 'Any', 'none' => 'None set'] + $registrars->mapWithKeys(fn ($r) => [$r->id => $r->accountLabel()])->all()" :selected="request('registrar', '')" />
        </div>
        <div class="grid min-w-[7.5rem] gap-1.5">
            <x-ui.label for="m-per-page">Rows</x-ui.label>
            <x-ui.select id="m-per-page" name="per_page" :options="$perPageOptions" :selected="(string) $perPage" />
        </div>
        <x-ui.button variant="outline" icon="list-filter">Search</x-ui.button>
        @if (filled(request('q')) || filled(request('mapped')) || filled(request('registrar')))<x-ui.button variant="ghost" :href="route('admin.domains.mapping')">Reset</x-ui.button>@endif
    </div>
</form>

<x-ui.table label="Domain mapping" :empty="$domains->isEmpty()" empty-title="No active domain matches" empty-icon="globe">
    <x-slot:head><th scope="col">Domain &amp; client</th><th scope="col">Registrar</th><th scope="col">Mapping</th><th scope="col">Status</th><th scope="col">Nameservers</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
    @foreach ($domains as $domain)
        @php $isMapped = $domain->mapped_at && $apiRegistrars->contains('id', $domain->registrar_id); @endphp
        <tr>
            <td class="min-w-52">
                <a href="{{ route('admin.domains.show', $domain) }}" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $domain->name }}</a>
                <span class="block truncate text-xs" title="{{ $domain->user?->email }}">{{ $domain->user?->email ?? 'No client' }}@if ($domain->user?->client_number) · #{{ $domain->user->client_number }}@endif</span>
            </td>
            <td class="whitespace-nowrap text-sm">{{ $domain->registrar?->accountLabel() ?? 'Not set' }}</td>
            <td>
                @if ($isMapped)
                    <x-ui.badge variant="success" dot>Mapped</x-ui.badge><span class="mt-0.5 block text-xs">{{ $domain->mapped_at->timezone('Asia/Kolkata')->format('j M Y') }}</span>
                @else
                    <x-ui.badge variant="warning" dot>Not mapped</x-ui.badge>
                @endif
            </td>
            <td><x-status :status="$domain->status" /></td>
            <td class="max-w-[16rem] text-sm"><x-domains.ns-status :domain="$domain" /></td>
            <td class="text-right">
                <x-ui.button size="sm" :variant="$isMapped ? 'outline' : 'soft'" :icon="$isMapped ? 'server-cog' : 'link-2'" :href="route('admin.domains.mapping.show', $domain)">{{ $isMapped ? 'Nameservers' : 'Map' }}<span class="sr-only"> {{ $domain->name }}</span></x-ui.button>
            </td>
        </tr>
    @endforeach
</x-ui.table>

<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-ink-soft">
        Showing <span class="font-semibold text-ink">{{ $domains->firstItem() ?? 0 }}–{{ $domains->lastItem() ?? 0 }}</span>
        of <span class="font-semibold text-ink">{{ number_format($domains->total()) }}</span> active domains
    </p>
    <div>{{ $domains->links('admin.partials.pager') }}</div>
</div>
@endsection
