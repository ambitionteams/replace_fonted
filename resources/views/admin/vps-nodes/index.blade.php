@extends('layouts.admin', ['title' => 'VPS nodes'])

@section('admin')
<div class="flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold">VPS nodes</h1>
        <p class="mt-1 max-w-3xl">Virtualizor, Proxmox VE and SolusVM panels. Link a client's VPS service to its virtual machine and they get power, console, reinstall and usage in their dashboard.</p>
    </div>
    <a href="{{ route('admin.vps-nodes.create') }}" class="btn-primary"><x-lucide name="plus" class="size-4" />Add VPS node</a>
</div>

<div class="card mt-8 overflow-x-auto p-2">
    <table class="data-table w-full min-w-[44rem]">
        <caption class="sr-only">VPS nodes</caption>
        <thead><tr><th scope="col">Name</th><th scope="col">Panel</th><th scope="col">Host</th><th scope="col">Location</th><th scope="col">Servers</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
            @forelse ($nodes as $node)
                <tr>
                    <td class="font-semibold text-ink">{{ $node->name }}</td>
                    <td>{{ $node->driverLabel() }}</td>
                    <td class="break-all">{{ $node->hostname }}</td>
                    <td>{{ $node->location ?: '–' }}</td>
                    <td>{{ $node->services_count }}</td>
                    <td><x-status :status="$node->is_active ? 'active' : 'inactive'" /></td>
                    <td>
                        <div class="flex justify-end gap-2">
                            <form method="POST" action="{{ route('admin.vps-nodes.test', $node) }}">@csrf<button class="btn-soft px-3 py-1.5 text-sm">Test<span class="sr-only"> {{ $node->name }}</span></button></form>
                            <a href="{{ route('admin.vps-nodes.edit', $node) }}" class="btn-outline px-3 py-1.5 text-sm">Edit<span class="sr-only"> {{ $node->name }}</span></a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7">No VPS nodes yet. Until you add one, VPS clients manage their servers through support tickets.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<section class="mt-10" aria-labelledby="h-link">
    <h2 id="h-link" class="text-xl font-bold">Link services to virtual machines</h2>
    <p class="mt-1 text-sm">The VM ID is the panel's own id: the VPS ID in Virtualizor, the VMID in Proxmox (or node/VMID), the vserver ID in SolusVM.</p>
    <div class="card mt-4 overflow-x-auto p-2">
        <table class="data-table w-full min-w-[52rem]">
            <caption class="sr-only">VPS and cloud services</caption>
            <thead><tr><th scope="col">Service</th><th scope="col">Client</th><th scope="col">Status</th><th scope="col">Node and VM ID</th></tr></thead>
            <tbody>
                @forelse ($services as $service)
                    <tr>
                        <td><span class="block font-semibold text-ink">#{{ $service->id }} {{ $service->name() }}</span><span class="text-xs">{{ $service->domain }}</span></td>
                        <td>@if (Route::has('admin.clients.show'))<a href="{{ route('admin.clients.show', $service->user) }}" class="font-semibold text-cobalt hover:underline">{{ $service->user->name }}</a>@else{{ $service->user->name }}@endif</td>
                        <td><x-status :status="$service->status" /></td>
                        <td>
                            <form method="POST" action="{{ route('admin.vps-nodes.link', $service) }}" class="flex flex-wrap items-center gap-2">
                                @csrf @method('PUT')
                                <label for="n-{{ $service->id }}" class="sr-only">Node for service {{ $service->id }}</label>
                                <select id="n-{{ $service->id }}" name="vps_node_id" class="field mt-0 w-auto py-2 text-sm">
                                    <option value="">Not linked</option>
                                    @foreach ($nodes as $node)<option value="{{ $node->id }}" @selected($service->vps_node_id === $node->id)>{{ $node->name }}</option>@endforeach
                                </select>
                                <label for="v-{{ $service->id }}" class="sr-only">VM ID for service {{ $service->id }}</label>
                                <input id="v-{{ $service->id }}" name="vm_id" value="{{ $service->vm_id }}" class="field mt-0 w-28 py-2 text-sm" placeholder="VM ID" autocomplete="off">
                                <button class="btn-soft px-3 py-2 text-sm">Save<span class="sr-only"> service {{ $service->id }}</span></button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4">No VPS or cloud services yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
