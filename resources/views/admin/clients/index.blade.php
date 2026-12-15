@extends('layouts.admin', ['title' => 'Clients'])

@php $canEdit = auth()->user()->hasPermission('clients.edit'); @endphp

@section('admin')
<x-ui.page-header icon="users" tone="cobalt" title="Clients" description="Every account: clients and staff. Search by name, email, company, domain, client number or support PIN.">
    <x-slot:actions>
        <form method="GET" action="{{ route('admin.clients.export') }}" class="inline-flex">
            @foreach (request()->only(['q', 'role', 'status', 'usage']) as $k => $v)
                @if (filled($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <x-ui.button type="submit" variant="outline" icon="download">Export CSV</x-ui.button>
        </form>
        @if (auth()->user()->hasPermission('orders.manage') && Route::has('admin.orders.create'))
            <x-ui.button variant="primary" icon="plus" :href="route('admin.orders.create')">Add new order</x-ui.button>
        @endif
    </x-slot:actions>
</x-ui.page-header>

{{-- Full-width toolbar: left = GET search/role/rows filter, right = POST support-PIN caller verification (never puts PIN in URL/logs). --}}
<div class="mb-4 rounded-xl border border-line-sky bg-paper p-4 shadow-xs">
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1fr)_auto] xl:items-end">
        <form method="GET" class="flex flex-wrap items-end gap-3" role="search">
            <div class="grid min-w-0 flex-1 basis-56 gap-1.5 sm:max-w-md">
                <x-ui.label for="f-q">Search</x-ui.label>
                <x-ui.input id="f-q" name="q" type="search" icon="search" :value="$q ?? ''" placeholder="Name, email, company, domain, client # or PIN" />
            </div>
            <div class="grid min-w-[9.5rem] gap-1.5">
                <x-ui.label for="f-role">Role</x-ui.label>
                <x-ui.select id="f-role" name="role" :options="['' => 'Everyone'] + \App\Models\User::ROLES" :selected="request('role', '')" />
            </div>
            <div class="grid min-w-[9.5rem] gap-1.5">
                <x-ui.label for="f-status">Status</x-ui.label>
                <x-ui.select id="f-status" name="status" :options="\App\Http\Controllers\Admin\ClientController::STATUSES" :selected="request('status', '')" />
            </div>
            <div class="grid min-w-[13rem] gap-1.5">
                <x-ui.label for="f-usage">Using us</x-ui.label>
                <x-ui.select id="f-usage" name="usage" :options="\App\Http\Controllers\Admin\ClientController::USAGE" :selected="request('usage', '')" />
            </div>
            <div class="grid min-w-[7.5rem] gap-1.5">
                <x-ui.label for="f-per-page">Rows</x-ui.label>
                <x-ui.select id="f-per-page" name="per_page" :options="$perPageOptions" :selected="(string) $perPage" />
            </div>
            <x-ui.button variant="outline" icon="list-filter">Filter</x-ui.button>
            @if (filled(request('q')) || filled(request('role')) || filled(request('status')) || filled(request('usage')))
                <x-ui.button variant="ghost" :href="url()->current()">Reset</x-ui.button>
            @endif
        </form>

        <div class="border-t border-line-sky pt-4 xl:border-t-0 xl:border-l xl:pt-0 xl:pl-4">
            <form method="POST" action="{{ route('admin.clients.pin') }}" class="flex flex-wrap items-end gap-2.5" novalidate>
                @csrf
                <div class="grid gap-1.5">
                    <x-ui.label for="f-pin">Verify caller (6-digit PIN)</x-ui.label>
                    <x-ui.input id="f-pin" name="pin" :value="old('pin')" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off" class="w-36 price tracking-widest" placeholder="6-digit PIN" required />
                </div>
                <x-ui.button variant="outline" icon="key-round">Find client</x-ui.button>
            </form>
            @error('pin')<p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>@enderror
        </div>
    </div>
    @if (request('usage') === 'none')
        <p class="mt-3 text-sm">Client accounts with no active hosting or service and no active domain (Active accounts unless you pick another Status): people to follow up or send an offer. Export CSV downloads this list (opens in Excel).</p>
    @endif
</div>

@if ($canEdit)
    @include('admin.partials.bulk-bar', [
        'formId' => 'clients-bulk-form',
        'action' => route('admin.clients.bulk'),
        'options' => [
            'activate' => 'Activate accounts',
            'deactivate' => 'Set inactive',
            'close' => 'Close accounts',
        ],
        'paginator' => $clients,
        'noun' => 'accounts',
        'selectAllId' => 'clients-select-all',
        'rowClass' => 'client-row-check',
    ])
@endif

<x-ui.table label="Clients" :empty="$clients->isEmpty()" empty-title="No accounts match" empty-text="Try another name, email or client number." empty-icon="users">
    <x-slot:head>
        @if ($canEdit)
            <th scope="col" class="w-10"><input type="checkbox" id="clients-select-all" aria-label="Select all accounts on this page" class="size-4 rounded border-line-strong text-cobalt focus:ring-cobalt"></th>
        @endif
        <th scope="col">Client</th>
        <th scope="col">Name</th>
        <th scope="col">Email</th>
        <th scope="col">Location</th>
        <th scope="col" class="num">Services</th>
        <th scope="col" class="num">Domains</th>
        <th scope="col">Status</th>
        <th scope="col"><span class="sr-only">Actions</span></th>
    </x-slot:head>
    @foreach ($clients as $client)
        <tr>
            @if ($canEdit)
                <td>
                    <input type="checkbox" name="ids[]" value="{{ $client->id }}" form="clients-bulk-form"
                           aria-label="Select {{ $client->name }}" class="client-row-check size-4 rounded border-line-strong text-cobalt focus:ring-cobalt">
                </td>
            @endif
            <td class="price whitespace-nowrap font-semibold text-ink">{{ $client->client_number ? '#'.$client->client_number : '–' }}</td>
            <td>
                <div class="flex items-center gap-3">
                    <x-ui.avatar :name="$client->name" size="sm" variant="soft" />
                    <span class="min-w-0"><a href="{{ route('admin.clients.show', $client) }}" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $client->name }}</a>@if ($client->company)<span class="block text-xs">{{ $client->company }}</span>@endif</span>
                </div>
            </td>
            <td class="max-w-[15rem]"><span class="block truncate" title="{{ $client->email }}">{{ $client->email }}</span></td>
            <td class="whitespace-nowrap">{{ $client->stateName() ?? $client->country }}</td>
            <td class="num">{{ $client->services_count }}</td>
            <td class="num">{{ $client->domains_count }}</td>
            <td class="whitespace-nowrap"><span class="inline-flex flex-wrap items-center gap-1.5"><x-status :status="$client->status" />@if ($client->role !== 'client')<x-ui.badge variant="info" dot>{{ $client->staffRoleName() }}</x-ui.badge>@endif</span></td>
            <td class="text-right whitespace-nowrap"><x-ui.button variant="outline" size="sm" :href="route('admin.clients.show', $client)">Open<span class="sr-only"> {{ $client->name }}</span></x-ui.button></td>
        </tr>
    @endforeach
</x-ui.table>

<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-ink-soft">
        Showing <span class="font-semibold text-ink">{{ $clients->firstItem() ?? 0 }}–{{ $clients->lastItem() ?? 0 }}</span>
        of <span class="font-semibold text-ink">{{ number_format($clients->total()) }}</span> accounts
    </p>
    <div>{{ $clients->links('admin.partials.pager') }}</div>
</div>
@endsection
