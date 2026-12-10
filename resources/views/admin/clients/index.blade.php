@extends('layouts.admin', ['title' => 'Clients'])

@section('admin')
<x-ui.page-header title="Clients" description="Every account: clients and staff. Search by name, email, company, domain, client number or support PIN.">
    @if (auth()->user()->hasPermission('orders.manage') && Route::has('admin.orders.create'))
        <x-slot:actions><x-ui.button variant="primary" icon="plus" :href="route('admin.orders.create')">Add new order</x-ui.button></x-slot:actions>
    @endif
</x-ui.page-header>

<div class="grid grid-cols-[minmax(0,1fr)] gap-6 2xl:grid-cols-[minmax(0,1fr)_20rem]">
    <div class="min-w-0">
        @include('admin.partials.search', ['placeholder' => 'Name, email, company, domain, client # or PIN', 'filters' => ['role' => ['Role', ['' => 'Everyone'] + \App\Models\User::ROLES]]])

        <x-ui.table label="Clients" :empty="$clients->isEmpty()" empty-title="No accounts match" empty-text="Try another name, email or client number." empty-icon="users">
            <x-slot:head><th scope="col">Client</th><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Location</th><th scope="col" class="num">Services</th><th scope="col" class="num">Domains</th><th scope="col">Status</th></x-slot:head>
            @foreach ($clients as $client)
                <tr>
                    <td class="price whitespace-nowrap font-semibold text-ink">{{ $client->client_number ? '#'.$client->client_number : '–' }}</td>
                    <td>
                        <div class="flex items-center gap-3">
                            <x-ui.avatar :name="$client->name" size="sm" variant="soft" />
                            <span class="min-w-0"><a href="{{ route('admin.clients.show', $client) }}" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $client->name }}</a>@if ($client->company)<span class="block text-xs">{{ $client->company }}</span>@endif</span>
                        </div>
                    </td>
                    <td class="whitespace-nowrap">{{ $client->email }}</td>
                    <td>{{ $client->stateName() ?? $client->country }}</td>
                    <td class="num">{{ $client->services_count }}</td>
                    <td class="num">{{ $client->domains_count }}</td>
                    <td><span class="flex flex-wrap items-center gap-1.5"><x-status :status="$client->status" />@if ($client->role !== 'client')<x-ui.badge variant="info" dot>{{ $client->staffRoleName() }}</x-ui.badge>@endif</span></td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $clients->links('admin.partials.pager') }}</div>
    </div>

    {{-- Verify a caller: the PIN is posted, so it never lands in a URL or the access log. --}}
    <x-ui.card class="h-fit" title="Verify a caller" description="Find the account by the 6-digit support PIN the client sees in their client area (top bar and Account page).">
        <form method="POST" action="{{ route('admin.clients.pin') }}" class="grid gap-3" novalidate>
            @csrf
            <x-ui.field name="pin" id="f-pin" label="Support PIN" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off" input-class="price tracking-widest" placeholder="6 digits" required />
            <x-ui.button variant="outline" icon="key-round" class="w-full">Find client</x-ui.button>
        </form>
    </x-ui.card>
</div>
@endsection
