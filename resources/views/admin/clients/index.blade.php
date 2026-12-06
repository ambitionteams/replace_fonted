@extends('layouts.admin', ['title' => 'Clients'])

@section('admin')
<h1 class="text-3xl font-bold">Clients</h1>
@include('admin.partials.search', ['placeholder' => 'Name, email, company, GSTIN or WHMCS ID', 'filters' => ['role' => ['Role', ['' => 'Everyone'] + \App\Models\User::ROLES]]])

<div class="card mt-6 overflow-x-auto p-2">
    <table class="data-table w-full min-w-[48rem]">
        <caption class="sr-only">Clients</caption>
        <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Location</th><th scope="col">Services</th><th scope="col">Domains</th><th scope="col">Status</th></tr></thead>
        <tbody>
            @forelse ($clients as $client)
                <tr>
                    <td><a href="{{ route('admin.clients.show', $client) }}" class="font-semibold text-cobalt hover:underline">{{ $client->name }}</a>@if ($client->company)<span class="block text-sm">{{ $client->company }}</span>@endif</td>
                    <td class="break-all">{{ $client->email }}</td>
                    <td>{{ $client->stateName() ?? $client->country }}</td>
                    <td>{{ $client->services_count }}</td>
                    <td>{{ $client->domains_count }}</td>
                    <td><x-status :status="$client->status" />@if ($client->role !== 'client') <span class="pill-info ml-1"><span class="pill-dot" aria-hidden="true"></span>{{ \App\Models\User::ROLES[$client->role] }}</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6">No accounts match.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $clients->links('admin.partials.pager') }}
@endsection
