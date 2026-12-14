@extends('layouts.admin', ['title' => $provider->exists ? $provider->name : 'Add DNS provider'])

@php
    $driver = old('driver', $provider->driver);
    $info = \App\Models\DnsProvider::DRIVERS[$driver] ?? \App\Models\DnsProvider::DRIVERS['cloudflare'];
    $needsCluster = in_array($driver, ['powerdns', 'whm_dns', 'vps_bind'], true);
    $driverIcon = match ($driver) { 'cloudflare' => 'cloud', 'whm_dns' => 'shield-check', 'vps_bind' => 'terminal', default => 'server' };
@endphp

@section('admin')
<x-ui.page-header icon="network" tone="cyan" :title="$provider->exists ? 'Edit '.$provider->name : 'Add '.$info['label']" :breadcrumb="[['DNS providers', route('admin.dns.providers')], [$provider->exists ? $provider->name : 'Add']]">
    @if ($provider->exists)
        <x-slot:actions><x-ui.button type="button" variant="destructive-outline" icon="trash-2" data-dialog-open="del-provider">Remove this provider</x-ui.button></x-slot:actions>
    @endif
</x-ui.page-header>

@if ($driver === 'whm_dns')
    <x-ui.alert variant="info" title="Zone-Only Mode (No cPanel Accounts Created)" class="mb-6 max-w-3xl">
        Domains managed through this provider are added only inside WHM's DNS Zone Manager (<code class="font-mono">adddns</code>). No cPanel hosting accounts or addon domains are created on the server.
    </x-ui.alert>
@elseif ($driver === 'vps_bind')
    <x-ui.alert variant="info" title="Any small VPS, only the root login" class="mb-6 max-w-3xl">
        Take a fresh Ubuntu, Debian, AlmaLinux or Rocky VPS (1 GB RAM is enough). Enter its IP and root password here, save, then press <strong>Set up server</strong> on the providers page: we install the DNS server (BIND) over SSH and every zone is written there from the zone editor. At your domain registrar, create glue records for your nameservers pointing at this VPS IP.
    </x-ui.alert>
@elseif ($driver === 'powerdns')
    <x-ui.alert variant="info" title="1-Click 2GB VPS Setup" class="mb-6 max-w-3xl">
        Deploy PowerDNS on any small 2GB RAM Ubuntu/Debian VPS using <code class="font-mono">sudo bash scripts/dns-vps/install-powerdns.sh</code>, then paste the generated URL and API key below.
    </x-ui.alert>
@endif

<form method="POST" action="{{ $provider->exists ? route('admin.dns.providers.update', $provider) : route('admin.dns.providers.store') }}" class="max-w-3xl" novalidate>
    @csrf
    @if ($provider->exists) @method('PUT') @endif
    <input type="hidden" name="driver" value="{{ $driver }}">
    <x-ui.card :padding="false">
        <div class="grid grid-cols-1 gap-5 p-6 md:grid-cols-2">
            <x-form.field name="name" label="Name" :value="$provider->name" :placeholder="$driver === 'cloudflare' ? 'Cloudflare main account' : ($driver === 'whm_dns' ? 'WHM DNS Zone Server' : ($driver === 'vps_bind' ? 'DNS VPS' : 'DNS cluster Mumbai (2GB VPS)'))" required />
            <div class="grid gap-2">
                <p class="text-sm font-semibold text-ink">Type</p>
                <p class="flex h-9.5 items-center gap-2 rounded-lg border border-line-sky bg-cloud px-3 text-sm font-semibold text-ink"><x-lucide :name="$driverIcon" class="size-4 text-cobalt" />{{ $info['label'] }}</p>
            </div>
            @if ($driver === 'vps_bind')
                <x-form.field class="md:col-span-2" name="api_url" label="Server IP" :value="$provider->api_url" placeholder="203.0.113.10"
                    hint="The VPS IP address or hostname. Add :port if SSH does not use port 22." autocomplete="off" spellcheck="false" required />
            @elseif ($info['url'])
                <x-form.field class="md:col-span-2" name="api_url" label="API URL" type="url" :value="$provider->api_url"
                    :placeholder="$driver === 'whm_dns' ? 'https://whm.example.net:2087' : 'http://203.0.113.10:8081'"
                    :hint="$driver === 'whm_dns' ? 'Your WHM server URL (port 2087).' : 'The PowerDNS webserver address. Keep port 8081 restricted to this app IP.'" required />
            @endif
            <x-form.field name="account_id" :label="$info['account']" :value="$provider->account_id" :placeholder="$driver === 'cloudflare' ? '32-character account ID' : (in_array($driver, ['whm_dns', 'vps_bind'], true) ? 'root' : 'localhost')" />
            <x-form.field name="credentials" :label="$info['credential']" type="password" autocomplete="off"
                :hint="$provider->exists ? 'Stored encrypted. Leave empty to keep the current one.' : 'Stored encrypted and never shown again.'" :required="! $provider->exists" />
            @if ($needsCluster)
                <x-form.field class="md:col-span-2" name="nameservers" label="Nameservers of this cluster" :value="implode(', ', $provider->nameservers ?? config('billing.nameservers'))" placeholder="ns1.example.com, ns2.example.com" hint="Every zone on this server gets these NS records. Marking this provider as Default also sets these as the site's default nameservers." required />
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
