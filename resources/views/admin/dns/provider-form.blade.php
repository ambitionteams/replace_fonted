@extends('layouts.admin', ['title' => $provider->exists ? $provider->name : 'Add DNS provider'])

@php $driver = old('driver', $provider->driver); $info = \App\Models\DnsProvider::DRIVERS[$driver] ?? \App\Models\DnsProvider::DRIVERS['cloudflare']; @endphp

@section('admin')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('admin.dns.providers') }}" class="font-semibold text-cobalt hover:underline">DNS providers</a> <span aria-hidden="true">/</span> {{ $provider->exists ? $provider->name : 'Add' }}</nav>
<h1 class="mt-3 text-3xl font-bold">{{ $provider->exists ? 'Edit '.$provider->name : 'Add '.$info['label'] }}</h1>

<form method="POST" action="{{ $provider->exists ? route('admin.dns.providers.update', $provider) : route('admin.dns.providers.store') }}" class="card mt-8 max-w-3xl p-6 sm:p-8" novalidate>
    @csrf
    @if ($provider->exists) @method('PUT') @endif
    <input type="hidden" name="driver" value="{{ $driver }}">
    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
        <x-form.field name="name" label="Name" :value="$provider->name" :placeholder="$driver === 'cloudflare' ? 'Cloudflare main account' : 'DNS cluster Mumbai'" required />
        <div>
            <p class="field-label">Type</p>
            <p class="mt-1.5 flex items-center gap-2 rounded-[var(--radius-control)] border border-line-sky bg-cloud px-4 py-3 font-semibold text-ink"><x-lucide :name="$driver === 'cloudflare' ? 'cloud' : 'server'" class="size-4 text-cobalt" />{{ $info['label'] }}</p>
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
    <div class="mt-5 flex flex-wrap gap-6 text-sm">
        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" class="size-4 accent-cobalt" @checked(old('is_active', $provider->is_active))> Active</label>
        <label class="flex items-center gap-2"><input type="checkbox" name="is_default" value="1" class="size-4 accent-cobalt" @checked(old('is_default', $provider->is_default))> Default for new zones</label>
    </div>
    <div class="mt-8 flex flex-wrap items-center gap-3">
        <button class="btn-primary">{{ $provider->exists ? 'Save provider' : 'Add provider' }}</button>
        <a href="{{ route('admin.dns.providers') }}" class="btn-outline">Cancel</a>
    </div>
</form>

@if ($provider->exists)
    <form method="POST" action="{{ route('admin.dns.providers.destroy', $provider) }}" class="mt-6" data-confirm="Remove {{ $provider->name }}?">
        @csrf @method('DELETE')
        <button class="text-sm font-semibold text-danger hover:underline">Remove this provider</button>
    </form>
@endif
@endsection
