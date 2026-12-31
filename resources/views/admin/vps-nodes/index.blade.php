@extends('layouts.admin', ['title' => 'VPS nodes'])

@section('admin')
<x-ui.page-header icon="cpu" tone="cyan" title="VPS nodes" description="KVM (License-Free), Virtualizor, Proxmox VE and SolusVM panels. Link a client's VPS service to its virtual machine and they get power, console, reinstall and usage in their dashboard.">
    <x-slot:actions><x-ui.button variant="primary" icon="plus" :href="route('admin.vps-nodes.create')">Add VPS node</x-ui.button></x-slot:actions>
</x-ui.page-header>

@if ($errors->any())
    <x-ui.alert variant="destructive" title="Not saved" class="mb-6">{{ $errors->first() }}</x-ui.alert>
@endif

<x-ui.card class="mb-6" title="Your own dedicated server for VPS, no licence" description="Until a node is added, VPS orders wait as pending and your team hands each one over with its root login on the service page (the client gets an SSH control panel and a ticket).">
    <ol class="grid gap-3 text-sm md:grid-cols-4">
        <li class="rounded-lg border border-line-sky bg-ice/60 p-3"><span class="font-semibold text-ink">1. Prepare the server.</span> Ubuntu 24.04 or Debian 12 on a dedicated server with virtualization on. Run <span class="font-mono">scripts/kvm-agent/install.sh</span>: it prints an API token.</li>
        <li class="rounded-lg border border-line-sky bg-ice/60 p-3"><span class="font-semibold text-ink">2. Add it here.</span> Add VPS node, panel Self-Hosted KVM (License-Free), the token, OS templates and the size it can give out (vCPU, RAM, disk).</li>
        <li class="rounded-lg border border-line-sky bg-ice/60 p-3"><span class="font-semibold text-ink">3. Point the plans at it.</span> At Pricing set the VPS plans' Provisioning to VPS node. The location must match (India plans need a node whose location contains India).</li>
        <li class="rounded-lg border border-line-sky bg-ice/60 p-3"><span class="font-semibold text-ink">4. Orders build themselves.</span> After payment the VPS is carved out of the node with its plan size and the client gets the full panel: power, console, reinstall, usage.</li>
    </ol>
</x-ui.card>

<x-ui.table label="VPS nodes" :empty="$nodes->isEmpty()" empty-title="No VPS nodes yet" empty-text="Until you add one, VPS clients manage their servers through support tickets." empty-icon="cpu">
    <x-slot:head><th scope="col">Name</th><th scope="col">Panel</th><th scope="col">Host</th><th scope="col">Location</th><th scope="col" class="num">Servers</th><th scope="col">Given out</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
    @foreach ($nodes as $node)
        <tr>
            <td class="font-semibold text-ink">{{ $node->name }}</td>
            <td><x-ui.badge variant="outline">{{ $node->driverLabel() }}</x-ui.badge></td>
            <td class="max-w-[14rem] font-mono text-xs"><span class="block truncate" title="{{ $node->hostname }}">{{ $node->hostname }}</span></td>
            <td>{{ $node->location ?: '–' }}</td>
            <td class="num">{{ $node->services_count }}</td>
            <td class="text-sm">
                @php $used = $node->allocated(); $names = ['cores' => 'vCPU', 'ram' => 'GB RAM', 'disk' => 'GB disk']; @endphp
                @forelse ($node->limits() as $key => $limit)
                    <span @class(['block whitespace-nowrap', 'font-semibold text-danger' => $used[$key] >= $limit])>{{ $used[$key] }} / {{ $limit }} {{ $names[$key] }}</span>
                @empty
                    <span>No size set</span>
                @endforelse
            </td>
            <td><x-status :status="$node->is_active ? 'active' : 'inactive'" /></td>
            <td>
                <div class="flex justify-end gap-1.5">
                    <form method="POST" action="{{ route('admin.vps-nodes.test', $node) }}">@csrf<x-ui.button variant="secondary" size="sm" icon="plug-zap">Test<span class="sr-only"> {{ $node->name }}</span></x-ui.button></form>
                    <x-ui.button variant="outline" size="sm" icon="pencil" :href="route('admin.vps-nodes.edit', $node)">Edit<span class="sr-only"> {{ $node->name }}</span></x-ui.button>
                </div>
            </td>
        </tr>
    @endforeach
</x-ui.table>

<section class="mt-10" aria-labelledby="h-link">
    <h2 id="h-link" class="font-display text-xl font-semibold text-ink">Link services to virtual machines</h2>
    <p class="mt-1 mb-4 text-sm">The VM ID is the panel's own id: the VPS ID in Virtualizor, the VMID in Proxmox (or node/VMID), the vserver ID in SolusVM.</p>
    <x-ui.table label="VPS and cloud services" :empty="$services->isEmpty()" empty-title="No VPS or cloud services yet" empty-icon="server">
        <x-slot:head><th scope="col">Service</th><th scope="col">Client</th><th scope="col">Status</th><th scope="col">Node and VM ID</th></x-slot:head>
        @foreach ($services as $service)
            <tr>
                <td class="min-w-48"><span class="block font-semibold text-ink">#{{ $service->id }} {{ $service->name() }}</span><span class="text-xs">{{ $service->domain }}</span></td>
                <td>@if (Route::has('admin.clients.show'))<a href="{{ route('admin.clients.show', $service->user) }}" class="font-semibold text-cobalt hover:underline">{{ $service->user->name }}</a>@else{{ $service->user->name }}@endif</td>
                <td><x-status :status="$service->status" /></td>
                <td>
                    <form method="POST" action="{{ route('admin.vps-nodes.link', $service) }}" class="flex flex-nowrap items-center gap-2">
                        @csrf @method('PUT')
                        <label for="n-{{ $service->id }}" class="sr-only">Node for service {{ $service->id }}</label>
                        <x-ui.select id="n-{{ $service->id }}" name="vps_node_id" size="sm" class="w-40!">
                            <option value="">Not linked</option>
                            @foreach ($nodes as $node)<option value="{{ $node->id }}" @selected($service->vps_node_id === $node->id)>{{ $node->name }}</option>@endforeach
                        </x-ui.select>
                        <label for="v-{{ $service->id }}" class="sr-only">VM ID for service {{ $service->id }}</label>
                        <x-ui.input id="v-{{ $service->id }}" name="vm_id" :value="$service->vm_id" class="h-8! w-24!" placeholder="VM ID" autocomplete="off" />
                        <x-ui.button variant="secondary" size="sm">Save<span class="sr-only"> service {{ $service->id }}</span></x-ui.button>
                    </form>
                </td>
            </tr>
        @endforeach
    </x-ui.table>
</section>
@endsection
