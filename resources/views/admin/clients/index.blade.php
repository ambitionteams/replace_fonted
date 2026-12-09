@extends('layouts.admin', ['title' => 'Clients'])

@section('admin')
<h1 class="text-3xl font-bold">Clients</h1>
@include('admin.partials.search', ['placeholder' => 'Name, email, company, domain, client # or PIN', 'filters' => ['role' => ['Role', ['' => 'Everyone'] + \App\Models\User::ROLES]]])

{{-- Verify a caller: the PIN is posted, so it never lands in a URL or the access log. --}}
<form method="POST" action="{{ route('admin.clients.pin') }}" class="card mt-6 flex flex-wrap items-end gap-3 p-4" novalidate>
    @csrf
    <div>
        <label for="f-pin" class="field-label">Verify a caller by support PIN</label>
        <input id="f-pin" name="pin" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off" class="field price w-40 py-2.5 tracking-widest" placeholder="6 digits" required>
        @error('pin')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <button class="btn-outline"><x-lucide name="key-round" class="size-4" />Find client</button>
    <p class="text-sm sm:basis-full">The client sees the PIN in their client area (top bar and Account page).</p>
</form>

<div class="card mt-6 overflow-x-auto p-2">
    <table class="data-table w-full min-w-[48rem]">
        <caption class="sr-only">Clients</caption>
        <thead><tr><th scope="col">Client</th><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Location</th><th scope="col">Services</th><th scope="col">Domains</th><th scope="col">Status</th></tr></thead>
        <tbody>
            @forelse ($clients as $client)
                <tr>
                    <td class="price whitespace-nowrap font-semibold text-ink">{{ $client->client_number ? '#'.$client->client_number : '–' }}</td>
                    <td><a href="{{ route('admin.clients.show', $client) }}" class="font-semibold text-cobalt hover:underline">{{ $client->name }}</a>@if ($client->company)<span class="block text-sm">{{ $client->company }}</span>@endif</td>
                    <td class="break-all">{{ $client->email }}</td>
                    <td>{{ $client->stateName() ?? $client->country }}</td>
                    <td>{{ $client->services_count }}</td>
                    <td>{{ $client->domains_count }}</td>
                    <td><x-status :status="$client->status" />@if ($client->role !== 'client') <span class="pill-info ml-1"><span class="pill-dot" aria-hidden="true"></span>{{ $client->staffRoleName() }}</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7">No accounts match.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $clients->links('admin.partials.pager') }}
@endsection
