@extends('layouts.admin', ['title' => $provider->exists ? $provider->name : 'Add DNS provider'])

@php $driver = old('driver', $provider->driver); $info = \App\Models\DnsProvider::DRIVERS[$driver] ?? \App\Models\DnsProvider::DRIVERS['cloudflare']; @endphp

@section('admin')
<x-ui.page-header :title="$provider->exists ? 'Edit '.$provider->name : 'Add '.$info['label']" :breadcrumb="[['DNS providers', route('admin.dns.providers')], [$provider->exists ? $provider->name : 'Add']]">
    @if ($provider->exists)
        <x-slot:actions><x-ui.button type="button" variant="destructive-outline" icon="trash-2" data-dialog-open="del-provider">Remove this provider</x-ui.button></x-slot:actions>
    @endif
</x-ui.page-header>

<form method="POST" action="{{ $provider->exists ? route('admin.dns.providers.update', $provider) : route('admin.dns.providers.store') }}" class="max-w-3xl" novalidate>
    @csrf
    @if ($provider->exists) @method('PUT') @endif
    <input type="hidden" name="driver" value="{{ $driver }}">
    <x-ui.card :padding="false">
        <div class="grid grid-cols-1 gap-5 p-6 md:grid-cols-2">
            <x-form.field name="name" label="Name" :value="$provider->name" :placeholder="$driver === 'cloudflare' ? 'Cloudflare main account' : 'DNS cluster Mumbai'" required />
            <div class="grid gap-2">
                <p class="text-sm font-semibold text-ink">Type</p>
                <p class="flex h-9.5 items-center gap-2 rounded-lg border border-line-sky bg-cloud px-3 text-sm font-semibold text-ink"><x-lucide :name="$driver === 'cloudflare' ? 'cloud' : 'server'" class="size-4 text-cobalt" />{{ $info['label'] }}</p>
            </div>
            @if ($info['url'])
                <x-form.field class="md:col-span-2" name="api_url" label="API URL" type="url" :value="$provider->api_url" placeholder="https://dns1.example.net:8081" hint="The PowerDNS webserver address. Keep it behind a firewall that only allows this app's IP." required />
            @endif
            <x-form.field name="account_id" :label="$info['account']" :value="$provider->account_id" :placeholder="$driver === 'cloudflare' ? '32-character account ID' : 'localhost'" />
            <x-form.field name="credentials" :label="$info['credential']" type="password" autocomplete="off"
                :hint="$provider->exists ? 'Stored encrypted. Leave empty to keep the current one.' : 'Stored encrypted and never shown again.'" :required="! $provider->exists" />
            @if ($driver === 'powerdns')
                <x-form.field class="md:col-span-2" name="nameservers" label="Nameservers of this cluster" :value="implode(', ', $provider->nameservers ?? config('billing.nameservers'))" placeholder="ns1.example.com, ns2.example.com" hint="Every zone on this server gets these NS records. At least two." required />
            @endif
        </div>
        <div class="grid gap-4 border-t border-line-sky p-6 sm:grid-cols-2">
            <x-ui.switch id="p-active" name="is_active" value="1" label="Active" description="Zones can be created here." :checked="old('is_active', $provider->is_active)" />
            <x-ui.switch id="p-default" name="is_default" value="1" label="Default for new zones" :checked="old('is_default', $provider->is_default)" />
        </div>
        <x-ui.card.footer>
            <x-ui.button variant="primary" icon="check">{{ $provider->exists ? 'Save provider' : 'Add provider' }}</x-ui.button>
            <x-ui.button variant="outline" :href="route('admin.dns.providers')">Cancel</x-ui.button>
        </x-ui.card.footer>
    </x-ui.card>
</form>

@if ($provider->exists)
    <x-ui.dialog.confirm id="del-provider" :title="'Remove '.$provider->name.'?'" :action="route('admin.dns.providers.destroy', $provider)" method="DELETE" confirm="Remove provider">
        Zones already hosted there are not deleted at the provider.
    </x-ui.dialog.confirm>
@endif
@endsection
