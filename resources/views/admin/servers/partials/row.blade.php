{{-- One row of the servers list (active table and the folded Inactive servers table). --}}
    <tr @if ($server->is_active) data-server-live="{{ route('admin.servers.live', $server) }}" @endif>
        <td class="min-w-40 font-semibold text-ink">{{ $server->name }}</td>
        <td><x-ui.badge variant="outline">{{ $server->moduleLabel() }}</x-ui.badge></td>
        <td class="max-w-[14rem]" data-live-cell="host" aria-live="polite">@include('admin.servers.partials.host')</td>
        <td class="min-w-48" data-live-cell="accounts" aria-live="polite">@include('admin.servers.partials.accounts')</td>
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
