@extends('layouts.admin', ['title' => 'DNS providers'])

@section('admin')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('admin.dns') }}" class="font-semibold text-cobalt hover:underline">DNS manager</a> <span aria-hidden="true">/</span> Providers</nav>
<div class="mt-3 flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold">Providers & nameservers</h1>
        <p class="mt-1 max-w-3xl">Where DNS zones are hosted. Connect Cloudflare with an API token, or a PowerDNS server on your own VPS behind your nameservers.</p>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('admin.dns.providers.create', ['driver' => 'powerdns']) }}" class="btn-outline px-4 py-2.5 text-sm"><x-lucide name="server" class="size-4" />Add PowerDNS VPS</a>
        <a href="{{ route('admin.dns.providers.create', ['driver' => 'cloudflare']) }}" class="btn-primary px-4 py-2.5 text-sm"><x-lucide name="cloud" class="size-4" />Add Cloudflare</a>
    </div>
</div>

<div class="mt-8 grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1fr)_24rem]">
    <section class="card min-w-0 p-2" aria-label="Providers">
        <div class="overflow-x-auto">
            <table class="data-table min-w-[40rem]">
                <caption class="sr-only">DNS providers</caption>
                <thead><tr><th scope="col">Name</th><th scope="col">Type</th><th scope="col">Nameservers</th><th scope="col">Zones</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($providers as $provider)
                        <tr>
                            <td class="font-semibold text-ink">{{ $provider->name }} @if ($provider->is_default)<span class="pill-info ml-1">Default</span>@endif</td>
                            <td>{{ $provider->driverLabel() }}</td>
                            <td class="font-mono text-xs">{{ $provider->driver === 'cloudflare' ? 'Assigned per zone' : implode(', ', $provider->nameservers ?? []) }}</td>
                            <td>{{ $provider->domains_count }}</td>
                            <td><x-status :status="$provider->is_active ? 'active' : 'inactive'" /></td>
                            <td>
                                <div class="flex justify-end gap-2">
                                    <form method="POST" action="{{ route('admin.dns.providers.test', $provider) }}">@csrf<button class="btn-soft px-3 py-1.5 text-sm">Test</button></form>
                                    <a href="{{ route('admin.dns.providers.edit', $provider) }}" class="btn-outline px-3 py-1.5 text-sm">Edit</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center">
                            <span class="mx-auto grid size-11 place-items-center rounded-full bg-cobalt-tint text-cobalt"><x-lucide name="cloud" class="size-5" /></span>
                            <p class="mt-3 font-semibold text-ink">No provider yet</p>
                            <p class="text-sm">Until you add one, DNS records are pushed to each domain's registrar.</p>
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card p-6" aria-labelledby="h-ns">
        <h2 id="h-ns" class="text-xl font-bold">Default nameservers</h2>
        <p class="mt-1 text-sm">Shown to clients, set on new domains and used by PowerDNS zones. Match the nameservers of your hosting servers.</p>
        <form method="POST" action="{{ route('admin.dns.providers.nameservers') }}" class="mt-4 space-y-3" novalidate>
            @csrf @method('PUT')
            @for ($i = 0; $i < 4; $i++)
                <div>
                    <label for="ns-{{ $i }}" class="field-label">Nameserver {{ $i + 1 }}@if ($i > 1) <span class="font-normal text-ink-soft">(optional)</span>@endif</label>
                    <input id="ns-{{ $i }}" name="ns[]" value="{{ old('ns.'.$i, $nameservers[$i] ?? '') }}" class="field font-mono text-sm" placeholder="ns{{ $i + 1 }}.example.com" autocomplete="off" spellcheck="false">
                    @error('ns.'.$i)<p class="field-error">{{ $message }}</p>@enderror
                </div>
            @endfor
            @error('ns')<p class="field-error">{{ $message }}</p>@enderror
            <button class="btn-primary w-full text-sm">Save nameservers</button>
        </form>

        <form method="POST" action="{{ route('admin.dns.providers.policy') }}" class="mt-6 border-t border-line-sky pt-5">
            @csrf @method('PUT')
            <input type="hidden" name="clients_can_change_nameservers" value="0">
            <div class="flex items-center justify-between gap-4">
                <label for="ns-policy" class="min-w-0">
                    <span class="block font-semibold text-ink">Clients can change nameservers</span>
                    <span class="block text-sm">Off (recommended): clients keep the nameservers above and manage records in the zone editor. Staff can still change them here and in the zone page.</span>
                </label>
                <span class="flex items-center gap-3">
                    <input id="ns-policy" type="checkbox" name="clients_can_change_nameservers" value="1" class="peer sr-only" data-autosubmit @checked($clientsCanChangeNameservers)>
                    <label for="ns-policy" class="switch" aria-hidden="true"></label>
                    <noscript><button class="btn-soft px-3 py-1.5 text-sm">Save</button></noscript>
                </span>
            </div>
        </form>
    </section>
</div>

<section class="card mt-5 p-6" aria-labelledby="h-howto">
    <h2 id="h-howto" class="text-xl font-bold">Setting up</h2>
    <div class="mt-4 grid gap-6 md:grid-cols-2">
        <div>
            <h3 class="flex items-center gap-2 font-semibold text-ink"><x-lucide name="cloud" class="size-5 text-cobalt" />Cloudflare</h3>
            <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm">
                <li>In Cloudflare, create an API token with Zone: Edit and DNS: Edit for your account.</li>
                <li>Copy your Account ID from the account home page.</li>
                <li>Add them here and press Test. Each zone gets its own Cloudflare nameservers.</li>
            </ol>
        </div>
        <div>
            <h3 class="flex items-center gap-2 font-semibold text-ink"><x-lucide name="server" class="size-5 text-cobalt" />PowerDNS on a VPS</h3>
            <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm">
                <li>Install PowerDNS Authoritative on the VPS and turn on the API (api=yes, api-key, webserver-port 8081).</li>
                <li>Create glue records for ns1/ns2 at your registrar pointing at the VPS IPs.</li>
                <li>Add the API URL, key and the nameservers here, then press Test.</li>
            </ol>
        </div>
    </div>
</section>
@endsection
