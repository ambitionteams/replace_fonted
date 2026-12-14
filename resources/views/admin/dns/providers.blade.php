@extends('layouts.admin', ['title' => 'DNS providers'])

@section('admin')
<x-ui.page-header icon="network" tone="cyan" title="Providers & nameservers" :breadcrumb="[['DNS manager', route('admin.dns')], ['Providers']]"
    description="Choose where client DNS zones live: the zone editor of a WHM/cPanel server (no cPanel accounts created), a small VPS of your own with only its root login, Cloudflare, or a PowerDNS API.">
    <x-slot:actions>
        <x-ui.button variant="outline" icon="shield-check" :href="route('admin.dns.providers.create', ['driver' => 'whm_dns'])">Add WHM/cPanel DNS</x-ui.button>
        <x-ui.button variant="outline" icon="terminal" :href="route('admin.dns.providers.create', ['driver' => 'vps_bind'])">Add own VPS (root login)</x-ui.button>
        <x-ui.button variant="primary" icon="cloud" :href="route('admin.dns.providers.create', ['driver' => 'cloudflare'])">Add Cloudflare</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<x-ui.table label="DNS providers" :empty="$providers->isEmpty()" empty-title="No provider yet" empty-text="Until you add one, DNS records are pushed to each domain's registrar." empty-icon="cloud">
    <x-slot:head><th scope="col">Name</th><th scope="col">Type</th><th scope="col">Nameservers</th><th scope="col" class="num">Zones</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
    @foreach ($providers as $provider)
        @php $nsText = $provider->driver === 'cloudflare' ? 'Assigned per zone' : implode(', ', $provider->nameservers ?? []); @endphp
        <tr>
            <td class="font-semibold text-ink"><span class="flex flex-wrap items-center gap-1.5">{{ $provider->name }} @if ($provider->is_default)<x-ui.badge variant="info">Default</x-ui.badge>@endif</span></td>
            <td class="whitespace-nowrap">{{ $provider->driverLabel() }}</td>
            <td class="max-w-[16rem] font-mono text-xs"><span class="block truncate" title="{{ $nsText }}">{{ $nsText }}</span></td>
            <td class="num">{{ $provider->domains_count }}</td>
            <td class="whitespace-nowrap"><x-status :status="$provider->is_active ? 'active' : 'inactive'" /></td>
            <td class="whitespace-nowrap">
                <div class="flex justify-end gap-1.5">
                    @if ($provider->driver === 'vps_bind')
                        <form method="POST" action="{{ route('admin.dns.providers.setup', $provider) }}">@csrf<x-ui.button variant="secondary" size="sm" icon="wrench">Set up server<span class="sr-only"> {{ $provider->name }}</span></x-ui.button></form>
                    @endif
                    <form method="POST" action="{{ route('admin.dns.providers.test', $provider) }}">@csrf<x-ui.button variant="secondary" size="sm" icon="plug-zap">Test<span class="sr-only"> {{ $provider->name }}</span></x-ui.button></form>
                    <x-ui.button variant="outline" size="sm" icon="pencil" :href="route('admin.dns.providers.edit', $provider)">Edit<span class="sr-only"> {{ $provider->name }}</span></x-ui.button>
                </div>
            </td>
        </tr>
    @endforeach
</x-ui.table>

<div class="mt-6 grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
    <x-ui.card as="section" class="min-w-0" title="Default nameservers" description="Shown to clients, set on new domains and used by PowerDNS zones. Match the nameservers of your hosting servers.">
        <form method="POST" action="{{ route('admin.dns.providers.nameservers') }}" class="grid gap-4" novalidate>
            @csrf @method('PUT')
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                @for ($i = 0; $i < 4; $i++)
                    <x-ui.field :name="'ns['.$i.']'" :id="'ns-'.$i" :label="'Nameserver '.($i + 1).($i > 1 ? ' (optional)' : '')">
                        <x-ui.input :id="'ns-'.$i" name="ns[]" :value="old('ns.'.$i, $nameservers[$i] ?? '')" class="font-mono" :placeholder="'ns'.($i + 1).'.example.com'" autocomplete="off" spellcheck="false" :aria-invalid="$errors->has('ns.'.$i) ? 'true' : null" />
                    </x-ui.field>
                @endfor
            </div>
            @error('ns')<p class="text-sm font-medium text-danger">{{ $message }}</p>@enderror
            <x-ui.button variant="primary" class="w-fit">Save nameservers</x-ui.button>
        </form>

        <form method="POST" action="{{ route('admin.dns.providers.policy') }}" class="mt-6 border-t border-line-sky pt-5">
            @csrf @method('PUT')
            <input type="hidden" name="clients_can_change_nameservers" value="0">
            <x-ui.switch id="ns-policy" name="clients_can_change_nameservers" value="1" data-autosubmit :checked="$clientsCanChangeNameservers"
                label="Clients can change nameservers" description="Off (recommended): clients keep the nameservers above and manage records in the zone editor. Staff can still change them here and in the zone page." />
            <noscript><x-ui.button variant="secondary" size="sm" class="mt-3">Save</x-ui.button></noscript>
        </form>
    </x-ui.card>

    <x-ui.card as="section" class="min-w-0" title="Setting up" :padding="false">
        <div class="divide-y divide-line-sky px-6 pb-6">
            <div class="pb-4 pt-2">
                <h3 class="flex items-center gap-2 font-semibold text-ink"><x-lucide name="shield-check" class="size-5 text-cobalt" />1. WHM / cPanel Zone-Only DNS</h3>
                <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm">
                    <li>Create a WHM API token (DNS Zone privileges) or use root password (<code class="font-mono">password:…</code>).</li>
                    <li>Client domains are added only via WHM Zone Manager (<code class="font-mono">adddns</code>) — never in cPanel accounts.</li>
                    <li>Set your default nameservers and mark it Default; they auto-sync site-wide.</li>
                </ol>
            </div>
            <div class="py-4">
                <h3 class="flex items-center gap-2 font-semibold text-ink"><x-lucide name="terminal" class="size-5 text-cobalt" />2. Own VPS with the root login</h3>
                <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm">
                    <li>Take any small fresh VPS (Ubuntu, Debian, AlmaLinux or Rocky; 1 GB RAM is enough).</li>
                    <li>Add it here with its IP, root password and your nameservers, then press <strong>Set up server</strong>: the DNS server is installed over SSH.</li>
                    <li>At your registrar, create glue records for those nameservers pointing at the VPS IP, and mark the provider Default.</li>
                </ol>
            </div>
            <div class="py-4">
                <h3 class="flex items-center gap-2 font-semibold text-ink"><x-lucide name="cloud" class="size-5 text-cobalt" />3. Cloudflare API</h3>
                <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm">
                    <li>In Cloudflare, create an API token with Zone: Edit and DNS: Edit for your account.</li>
                    <li>Copy your Account ID from the account home page.</li>
                    <li>Add them here and press Test. Each zone gets its own Cloudflare nameservers.</li>
                </ol>
            </div>
            <div class="pt-4">
                <h3 class="flex items-center gap-2 font-semibold text-ink"><x-lucide name="server" class="size-5 text-cobalt" />4. PowerDNS API (advanced)</h3>
                <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm">
                    <li>Run <code class="font-mono">sudo bash scripts/dns-vps/install-powerdns.sh</code> on any 2GB RAM Ubuntu/Debian VPS.</li>
                    <li>Create glue records for <code class="font-mono">ns1</code>/<code class="font-mono">ns2</code> at your registrar pointing at the VPS IP.</li>
                    <li>Paste the printed API URL, key and nameservers here, mark Default, and press Test.</li>
                </ol>
                <x-ui.button variant="outline" size="sm" icon="server" class="mt-3" :href="route('admin.dns.providers.create', ['driver' => 'powerdns'])">Add PowerDNS API</x-ui.button>
            </div>
        </div>
    </x-ui.card>
</div>
@endsection
