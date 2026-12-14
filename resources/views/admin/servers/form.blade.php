@extends('layouts.admin', ['title' => $server->exists ? $server->name : 'Add server'])

@section('admin')
<x-ui.page-header icon="hard-drive" tone="cyan" :title="$server->exists ? 'Edit '.$server->name : 'Add a server'" :breadcrumb="[['Servers', route('admin.servers')], [$server->exists ? $server->name : 'Add']]"
    description="API access to a cPanel/WHM or DirectAdmin server. Credentials are stored encrypted and never shown again.">
    @if ($server->exists)
        <x-slot:actions><x-ui.button type="button" variant="destructive-outline" icon="trash-2" data-dialog-open="del-server">Remove this server</x-ui.button></x-slot:actions>
    @endif
</x-ui.page-header>

<form method="POST" action="{{ $server->exists ? route('admin.servers.update', $server) : route('admin.servers.store') }}" novalidate>
    @csrf
    @if ($server->exists) @method('PUT') @endif
    <x-ui.card :padding="false">
        <div class="grid grid-cols-1 gap-5 p-6 md:grid-cols-2">
            <x-form.field name="name" label="Name" :value="$server->name" placeholder="Mumbai web 1" required />
            <x-ui.field name="module" id="f-module" label="Control panel" type="select" :options="collect(\App\Models\Server::MODULES)->map(fn ($i) => $i['label'])->all()" :value="$server->module" />
            <x-form.field name="hostname" label="Hostname" :value="$server->hostname" placeholder="server1.example.net" required />
            <x-form.field name="port" label="API port (optional)" type="number" :value="$server->port" hint="Default 2087 for WHM, 2222 for DirectAdmin." />
            <x-form.field name="ip_address" label="Shared IP address" :value="$server->ip_address" hint="DirectAdmin needs it to create accounts." />
            <x-form.field name="username" label="API username" :value="$server->username" hint="root or a reseller with the API rights." required />
            <fieldset class="md:col-span-2" aria-describedby="auth-hint">
                <legend class="text-sm font-semibold text-ink">WHM sign-in (cPanel only)</legend>
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    @foreach (\App\Models\Server::AUTH_TYPES as $type => $label)
                        <x-ui.radio variant="card" name="auth_type" :value="$type" :id="'auth-'.$type" :label="$label" :checked="old('auth_type', $server->auth_type ?: 'token') === $type" />
                    @endforeach
                </div>
                <p id="auth-hint" class="mt-2 text-sm">An API token is safer: create one in WHM (Development &gt; Manage API Tokens), limit it to account functions and revoke it any time. The root password gives full control of the server and stops working when it is changed. DirectAdmin always signs in with the username and a login key (or password).</p>
                @if ($server->exists && $server->usesPassword())
                    <x-ui.alert variant="warning" class="mt-3">Signed in with the root password. Switch to an API token when you can.</x-ui.alert>
                @endif
            </fieldset>
            <x-form.field name="credentials" label="API token, root password or login key" type="password" autocomplete="new-password"
                :hint="$server->exists ? 'Stored encrypted. Leave empty to keep the current one (enter it again when you switch the sign-in method).' : 'Stored encrypted and never shown again.'" :required="! $server->exists" />
            <x-form.field name="max_accounts" label="Max accounts (optional)" type="number" :value="$server->max_accounts" />
            <x-form.field class="md:col-span-2" name="nameservers" label="Nameservers" :value="implode(', ', $server->nameservers ?? [])" placeholder="ns1.example.net, ns2.example.net" />
        </div>
        <div class="grid gap-4 border-t border-line-sky p-6 sm:grid-cols-2">
            <x-ui.switch id="s-active" name="is_active" value="1" label="Active" description="Receives new accounts." :checked="old('is_active', $server->is_active)" />
            <x-ui.switch id="s-tls" name="verify_tls" value="1" label="Verify the server's TLS certificate" :checked="old('verify_tls', $server->verify_tls)" />
        </div>
        <x-ui.card.footer>
            <x-ui.button variant="primary" icon="check">{{ $server->exists ? 'Save server' : 'Add server' }}</x-ui.button>
            <x-ui.button variant="outline" :href="route('admin.servers')">Cancel</x-ui.button>
        </x-ui.card.footer>
    </x-ui.card>
</form>

@if ($server->exists)
    <x-ui.card as="section" class="mt-6" aria-labelledby="h-packages" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-packages">Packages on this server</x-ui.card.title>
            <x-ui.card.description>Load the {{ $server->module === 'cpanel' ? 'WHM' : 'DirectAdmin' }} packages, then choose one per plan under Products &amp; pricing (open the plan, Set-up tab).
                {{ $server->packages_loaded_at ? 'Last loaded '.$server->packages_loaded_at->diffForHumans().'.' : 'Not loaded yet.' }}</x-ui.card.description>
            <x-ui.card.action>
                <form method="POST" action="{{ route('admin.servers.packages', $server) }}">@csrf<x-ui.button variant="secondary" size="sm" icon="refresh-cw">Load packages</x-ui.button></form>
            </x-ui.card.action>
        </x-ui.card.header>
        <div class="p-6">
            @if ($server->packages)
                <ul class="flex flex-wrap gap-2" aria-label="Packages">
                    @foreach ($server->packages as $package)<li><x-ui.badge variant="info" icon="package">{{ $package }}</x-ui.badge></li>@endforeach
                </ul>
            @else
                <p class="text-sm">No packages loaded yet.</p>
            @endif
        </div>
    </x-ui.card>

    <x-ui.dialog.confirm id="del-server" :title="'Remove '.$server->name.'?'" :action="route('admin.servers.destroy', $server)" method="DELETE" confirm="Remove server">
        New hosting accounts stop going to this server. Accounts already on it are not deleted at the panel.
    </x-ui.dialog.confirm>
@endif
@endsection
