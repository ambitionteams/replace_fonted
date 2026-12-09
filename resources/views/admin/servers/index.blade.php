@extends('layouts.admin', ['title' => 'Servers'])

@section('admin')
<div class="flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold">Servers</h1>
        <p class="mt-1">cPanel/WHM and DirectAdmin servers that hosting accounts are created on. New accounts go to the least-full active server of the plan's type.</p>
    </div>
    <a href="{{ route('admin.servers.create') }}" class="btn-primary"><x-lucide name="plus" class="size-4" />Add server</a>
</div>

<div class="card mt-8 overflow-x-auto p-2">
    <table class="data-table w-full min-w-[44rem]">
        <caption class="sr-only">Servers</caption>
        <thead><tr><th scope="col">Name</th><th scope="col">Panel</th><th scope="col">Host</th><th scope="col">Accounts</th><th scope="col">Packages</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
            @forelse ($servers as $server)
                <tr>
                    <td class="font-semibold text-ink">{{ $server->name }}</td>
                    <td>{{ $server->moduleLabel() }}</td>
                    <td class="break-all">{{ $server->hostname }}</td>
                    <td>{{ $server->services_count }}{{ $server->max_accounts ? ' / '.$server->max_accounts : '' }}</td>
                    <td>{{ $server->packages ? count($server->packages) : 'Not loaded' }}@if ($server->usesPassword()) <span class="block text-xs">Root password sign-in</span>@endif</td>
                    <td><x-status :status="$server->is_active ? 'active' : 'inactive'" /></td>
                    <td>
                        <div class="flex justify-end gap-2">
                            <form method="POST" action="{{ route('admin.servers.test', $server) }}">@csrf<button class="btn-soft px-3 py-1.5 text-sm">Test</button></form>
                            <form method="POST" action="{{ route('admin.servers.packages', $server) }}">@csrf<button class="btn-soft px-3 py-1.5 text-sm" aria-label="Load packages from {{ $server->name }}">Load packages</button></form>
                            <a href="{{ route('admin.servers.edit', $server) }}" class="btn-outline px-3 py-1.5 text-sm">Edit</a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7">No servers yet. Until you add one, hosting orders are set up by hand.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
