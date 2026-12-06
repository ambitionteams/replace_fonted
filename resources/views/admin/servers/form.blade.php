@extends('layouts.admin', ['title' => $server->exists ? $server->name : 'Add server'])

@section('admin')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('admin.servers') }}" class="font-semibold text-cobalt hover:underline">Servers</a> <span aria-hidden="true">/</span> {{ $server->exists ? $server->name : 'Add' }}</nav>
<h1 class="mt-3 text-3xl font-bold">{{ $server->exists ? 'Edit '.$server->name : 'Add a server' }}</h1>

<form method="POST" action="{{ $server->exists ? route('admin.servers.update', $server) : route('admin.servers.store') }}" class="card mt-8 p-6 sm:p-8" novalidate>
    @csrf
    @if ($server->exists) @method('PUT') @endif
    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
        <x-form.field name="name" label="Name" :value="$server->name" placeholder="Mumbai web 1" required />
        <div>
            <label for="f-module" class="field-label">Control panel</label>
            <select id="f-module" name="module" class="field py-2.5">
                @foreach (\App\Models\Server::MODULES as $module => $info)<option value="{{ $module }}" @selected(old('module', $server->module) === $module)>{{ $info['label'] }}</option>@endforeach
            </select>
        </div>
        <x-form.field name="hostname" label="Hostname" :value="$server->hostname" placeholder="server1.example.net" required />
        <x-form.field name="port" label="API port (optional)" type="number" :value="$server->port" hint="Default 2087 for WHM, 2222 for DirectAdmin." />
        <x-form.field name="ip_address" label="Shared IP address" :value="$server->ip_address" hint="DirectAdmin needs it to create accounts." />
        <x-form.field name="username" label="API username" :value="$server->username" hint="root or a reseller with the API rights." required />
        <x-form.field name="credentials" label="API token / login key" type="password" autocomplete="off"
            :hint="$server->exists ? 'Stored encrypted. Leave empty to keep the current one.' : 'Stored encrypted and never shown again.'" :required="! $server->exists" />
        <x-form.field name="max_accounts" label="Max accounts (optional)" type="number" :value="$server->max_accounts" />
        <x-form.field class="md:col-span-2" name="nameservers" label="Nameservers" :value="implode(', ', $server->nameservers ?? [])" placeholder="ns1.example.net, ns2.example.net" />
    </div>
    <div class="mt-5 flex flex-wrap gap-6 text-sm">
        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" class="size-4 accent-cobalt" @checked(old('is_active', $server->is_active))> Active (receives new accounts)</label>
        <label class="flex items-center gap-2"><input type="checkbox" name="verify_tls" value="1" class="size-4 accent-cobalt" @checked(old('verify_tls', $server->verify_tls))> Verify the server's TLS certificate</label>
    </div>
    <div class="mt-8 flex flex-wrap items-center gap-3">
        <button class="btn-primary">{{ $server->exists ? 'Save server' : 'Add server' }}</button>
        <a href="{{ route('admin.servers') }}" class="btn-outline">Cancel</a>
    </div>
</form>

@if ($server->exists)
    <form method="POST" action="{{ route('admin.servers.destroy', $server) }}" class="mt-6" data-confirm="Remove {{ $server->name }}?">
        @csrf @method('DELETE')
        <button class="text-sm font-semibold text-danger hover:underline">Remove this server</button>
    </form>
@endif
@endsection
