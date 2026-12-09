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
        <fieldset class="md:col-span-2" aria-describedby="auth-hint">
            <legend class="field-label">WHM sign-in (cPanel only)</legend>
            <div class="mt-1 flex flex-wrap gap-x-6 gap-y-2 text-sm">
                @foreach (\App\Models\Server::AUTH_TYPES as $type => $label)
                    <label class="flex items-center gap-2"><input type="radio" name="auth_type" value="{{ $type }}" class="size-4 accent-cobalt" @checked(old('auth_type', $server->auth_type ?: 'token') === $type)> {{ $label }}</label>
                @endforeach
            </div>
            <p id="auth-hint" class="field-hint">An API token is safer: create one in WHM (Development &gt; Manage API Tokens), limit it to account functions and revoke it any time. The root password gives full control of the server and stops working when it is changed. DirectAdmin always signs in with the username and a login key (or password).</p>
            @if ($server->exists && $server->usesPassword())
                <p class="mt-2 pill-warn"><x-lucide name="triangle-alert" class="size-3.5" />Signed in with the root password. Switch to an API token when you can.</p>
            @endif
        </fieldset>
        <x-form.field name="credentials" label="API token, root password or login key" type="password" autocomplete="new-password"
            :hint="$server->exists ? 'Stored encrypted. Leave empty to keep the current one (enter it again when you switch the sign-in method).' : 'Stored encrypted and never shown again.'" :required="! $server->exists" />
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
    <section class="card mt-6 p-6 sm:p-8" aria-labelledby="h-packages">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 id="h-packages" class="text-xl font-bold">Packages on this server</h2>
                <p class="mt-1 text-sm">Load the {{ $server->module === 'cpanel' ? 'WHM' : 'DirectAdmin' }} packages, then choose one per plan under Pricing &amp; TLDs (Provisioning, Server package).
                    {{ $server->packages_loaded_at ? 'Last loaded '.$server->packages_loaded_at->diffForHumans().'.' : 'Not loaded yet.' }}</p>
            </div>
            <form method="POST" action="{{ route('admin.servers.packages', $server) }}">@csrf<button class="btn-soft px-3 py-2 text-sm"><x-lucide name="refresh-cw" class="size-4" />Load packages</button></form>
        </div>
        @if ($server->packages)
            <ul class="mt-4 flex flex-wrap gap-2" aria-label="Packages">
                @foreach ($server->packages as $package)<li class="pill-info"><x-lucide name="package" class="size-3.5" />{{ $package }}</li>@endforeach
            </ul>
        @endif
    </section>

    <form method="POST" action="{{ route('admin.servers.destroy', $server) }}" class="mt-6" data-confirm="Remove {{ $server->name }}?">
        @csrf @method('DELETE')
        <button class="text-sm font-semibold text-danger hover:underline">Remove this server</button>
    </form>
@endif
@endsection
