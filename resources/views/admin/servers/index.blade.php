@extends('layouts.admin', ['title' => 'Servers'])

@section('admin')
<x-ui.page-header title="Servers" description="cPanel/WHM and DirectAdmin servers that hosting accounts are created on. New accounts go to the least-full active server of the plan's type.">
    <x-slot:actions><x-ui.button variant="primary" icon="plus" :href="route('admin.servers.create')">Add server</x-ui.button></x-slot:actions>
</x-ui.page-header>

<x-ui.table label="Servers" :empty="$servers->isEmpty()" empty-title="No servers yet" empty-text="Until you add one, hosting orders are set up by hand." empty-icon="hard-drive">
    <x-slot:head><th scope="col">Name</th><th scope="col">Panel</th><th scope="col">Host</th><th scope="col">Accounts</th><th scope="col">Packages</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
    @foreach ($servers as $server)
        <tr>
            <td class="font-semibold text-ink">{{ $server->name }}</td>
            <td><x-ui.badge variant="outline">{{ $server->moduleLabel() }}</x-ui.badge></td>
            <td class="break-all font-mono text-xs">{{ $server->hostname }}</td>
            <td class="min-w-36">
                @if ($server->max_accounts)
                    <x-ui.progress :value="$server->services_count" :max="$server->max_accounts" label="Accounts" :show-value="$server->services_count.' / '.$server->max_accounts" />
                @else
                    {{ $server->services_count }}
                @endif
            </td>
            <td>{{ $server->packages ? count($server->packages) : 'Not loaded' }}@if ($server->usesPassword())<span class="mt-0.5 block"><x-ui.badge variant="warning" icon="triangle-alert">Root password sign-in</x-ui.badge></span>@endif</td>
            <td><x-status :status="$server->is_active ? 'active' : 'inactive'" /></td>
            <td>
                <div class="flex justify-end gap-1.5">
                    <form method="POST" action="{{ route('admin.servers.test', $server) }}">@csrf<x-ui.button variant="secondary" size="sm" icon="plug-zap">Test<span class="sr-only"> {{ $server->name }}</span></x-ui.button></form>
                    <form method="POST" action="{{ route('admin.servers.packages', $server) }}">@csrf<x-ui.button variant="secondary" size="sm" icon="refresh-cw" aria-label="Load packages from {{ $server->name }}">Load packages</x-ui.button></form>
                    <x-ui.button variant="outline" size="sm" icon="pencil" :href="route('admin.servers.edit', $server)">Edit<span class="sr-only"> {{ $server->name }}</span></x-ui.button>
                </div>
            </td>
        </tr>
    @endforeach
</x-ui.table>
@endsection
