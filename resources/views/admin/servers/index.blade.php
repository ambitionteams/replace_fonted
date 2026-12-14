@extends('layouts.admin', ['title' => 'Servers'])

@section('admin')
<x-ui.page-header icon="hard-drive" tone="cyan" title="Servers" description="cPanel/WHM and DirectAdmin servers that hosting accounts are created on. New accounts go to the server picked on the plan, or else the least-full active server of the plan's type.">
    <x-slot:actions><x-ui.button variant="primary" icon="plus" :href="route('admin.servers.create')">Add server</x-ui.button></x-slot:actions>
</x-ui.page-header>

{{-- Owner 2026-12-14: the whole hosting automation in three steps, so nobody has to guess. --}}
<x-ui.card as="section" class="mb-6" aria-labelledby="h-auto-steps">
    <x-ui.card.header>
        <x-ui.card.title id="h-auto-steps">Automatic hosting in three steps</x-ui.card.title>
        <x-ui.card.description>Once done, a client who pays gets the cPanel account at once, with one-click login and their own password change in the client area.</x-ui.card.description>
    </x-ui.card.header>
    <x-ui.card.content>
        <ol class="grid gap-3 text-sm md:grid-cols-3">
            <li class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><span class="font-semibold text-ink">1. Add the WHM server</span><br>Press Add server, enter the hostname and a WHM API token, then Test connection.</li>
            <li class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><span class="font-semibold text-ink">2. Load packages</span><br>Open the server's menu (…) and press Load packages to read the packages you made in WHM.</li>
            <li class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><span class="font-semibold text-ink">3. Assign them to plans</span><br>In <a href="{{ route('admin.pricing') }}" class="font-semibold text-cobalt hover:underline">Products &amp; pricing</a> open a plan, go to Set-up, choose Automatic, then pick the Server and its Package and save. A plan left on Manual is set up by your team.</li>
        </ol>
    </x-ui.card.content>
</x-ui.card>

<x-ui.table label="Servers" :empty="$servers->isEmpty()" empty-title="No servers yet" empty-text="Until you add one, hosting orders are set up by hand." empty-icon="hard-drive">
    <x-slot:head><th scope="col">Name</th><th scope="col">Panel</th><th scope="col">Host &amp; nameservers</th><th scope="col">Accounts</th><th scope="col">Packages</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
    @foreach ($servers as $server)
        <tr>
            <td class="min-w-40 font-semibold text-ink">{{ $server->name }}</td>
            <td><x-ui.badge variant="outline">{{ $server->moduleLabel() }}</x-ui.badge></td>
            <td class="max-w-[14rem]">
                <span class="block truncate font-mono text-xs" title="{{ $server->hostname }}">{{ $server->hostname }}</span>
                @if ($server->nameservers)
                    <ul class="mt-1 grid gap-0.5" aria-label="Nameservers of {{ $server->name }}">
                        @foreach ($server->nameservers as $ns)
                            <li class="flex min-w-0 items-center gap-1 font-mono text-xs text-ink-strong"><x-lucide name="globe" class="size-3 shrink-0 text-cobalt" /><span class="truncate" title="{{ $ns }}">{{ $ns }}</span></li>
                        @endforeach
                    </ul>
                    <span class="mt-0.5 block text-xs">{{ $server->nameservers_checked_at ? 'From the panel '.$server->nameservers_checked_at->diffForHumans() : 'Typed in by staff' }}</span>
                @else
                    <span class="mt-1 block text-xs">Nameservers not checked yet</span>
                @endif
            </td>
            <td class="min-w-48">
                @php($stats = $server->account_stats)
                @if (is_array($stats))
                    {{-- What the panel itself holds (WHM listaccts), refreshed by Test connection or Refresh account count. --}}
                    @if ($server->max_accounts)
                        <x-ui.progress :value="$stats['total']" :max="$server->max_accounts" label="Accounts on the server" :show-value="$stats['total'].' / '.$server->max_accounts.' total'" />
                    @else
                        <span class="font-semibold text-ink">{{ $stats['total'] }} total</span>
                    @endif
                    @if (($stats['suspended'] ?? null) !== null)
                        <span class="mt-1 flex flex-wrap gap-1">
                            <x-ui.badge variant="success">{{ $stats['active'] }} active</x-ui.badge>
                            <x-ui.badge :variant="$stats['suspended'] ? 'warning' : 'outline'">{{ $stats['suspended'] }} suspended</x-ui.badge>
                        </span>
                    @endif
                    <span class="mt-1 block text-xs">{{ $server->services_count }} linked to clients here · checked {{ $server->accounts_checked_at?->diffForHumans() }}</span>
                @else
                    <span class="block">{{ $server->services_count }} linked to clients here</span>
                    <span class="block text-xs">Server count not read yet: use Refresh account count in the menu (…).</span>
                @endif
            </td>
            <td>{{ $server->packages ? count($server->packages) : 'Not loaded' }}@if ($server->usesPassword())<span class="mt-0.5 block"><x-ui.badge variant="warning" icon="triangle-alert">Root password sign-in</x-ui.badge></span>@endif</td>
            <td><x-status :status="$server->is_active ? 'active' : 'inactive'" /></td>
            <td>
                <div class="flex items-center justify-end gap-1">
                    <form id="server-test-{{ $server->id }}" method="POST" action="{{ route('admin.servers.test', $server) }}" class="hidden">@csrf</form>
                    <form id="server-pkgs-{{ $server->id }}" method="POST" action="{{ route('admin.servers.packages', $server) }}" class="hidden">@csrf</form>
                    <form id="server-ns-{{ $server->id }}" method="POST" action="{{ route('admin.servers.nameservers', $server) }}" class="hidden">@csrf</form>
                    <form id="server-accts-{{ $server->id }}" method="POST" action="{{ route('admin.servers.accounts', $server) }}" class="hidden">@csrf</form>
                    @if ($server->module === 'cpanel')
                        {{-- One-time WHM session from the saved token: no root login typed (opens in a new tab). --}}
                        <form method="POST" action="{{ route('admin.servers.login', $server) }}" target="_blank">
                            @csrf
                            <x-ui.button variant="secondary" size="sm" icon="log-in">Log in to WHM<span class="sr-only"> {{ $server->name }}</span></x-ui.button>
                        </form>
                    @endif
                    <x-ui.button variant="outline" size="sm" icon="pencil" :href="route('admin.servers.edit', $server)">Edit<span class="sr-only"> {{ $server->name }}</span></x-ui.button>
                    <x-ui.dropdown id="server-menu-{{ $server->id }}" :label="'More actions for '.$server->name">
                        <x-slot:trigger><x-lucide name="ellipsis" class="size-4" /></x-slot:trigger>
                        <x-ui.dropdown.item type="submit" :form="'server-test-'.$server->id" icon="plug-zap">Test connection<span class="sr-only"> {{ $server->name }}</span></x-ui.dropdown.item>
                        <x-ui.dropdown.item type="submit" :form="'server-pkgs-'.$server->id" icon="refresh-cw" aria-label="Load packages from {{ $server->name }}">Load packages</x-ui.dropdown.item>
                        <x-ui.dropdown.item type="submit" :form="'server-accts-'.$server->id" icon="users" aria-label="Refresh account count of {{ $server->name }}">Refresh account count</x-ui.dropdown.item>
                        <x-ui.dropdown.item type="submit" :form="'server-ns-'.$server->id" icon="globe" aria-label="Check nameservers of {{ $server->name }}">Check nameservers</x-ui.dropdown.item>
                    </x-ui.dropdown>
                </div>
            </td>
        </tr>
    @endforeach
</x-ui.table>
@endsection
