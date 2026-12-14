@extends('layouts.admin', ['title' => $node->exists ? $node->name : 'Add VPS node'])

@php $drivers = \App\Models\VpsNode::drivers(); $current = old('driver', $node->driver); @endphp

@section('admin')
<x-ui.page-header icon="cpu" tone="cyan" :title="$node->exists ? 'Edit '.$node->name : 'Add a VPS node'" :breadcrumb="[['VPS nodes', route('admin.vps-nodes')], [$node->exists ? $node->name : 'Add']]"
    description="A virtualization panel that client VPS services run on.">
    @if ($node->exists)
        <x-slot:actions><x-ui.button type="button" variant="destructive-outline" icon="trash-2" data-dialog-open="del-node">Remove this node</x-ui.button></x-slot:actions>
    @endif
</x-ui.page-header>

<form method="POST" action="{{ $node->exists ? route('admin.vps-nodes.update', $node) : route('admin.vps-nodes.store') }}" class="grid gap-6" novalidate>
    @csrf
    @if ($node->exists) @method('PUT') @endif
    <x-ui.card title="Panel" description="Where the panel API lives and what clients see as the location.">
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <x-form.field name="name" label="Name" :value="$node->name" placeholder="Mumbai KVM 1" required />
            <x-ui.field name="driver" id="f-driver" label="Virtualization panel" type="select" :options="collect($drivers)->map(fn ($d) => $d[0])->all()" :value="$current" />
            <x-form.field name="hostname" label="Panel hostname" :value="$node->hostname" placeholder="vz1.example.net" required />
            <x-form.field name="port" label="API port (optional)" type="number" :value="$node->port" hint="Default 8443 Self-Hosted KVM, 8006 Proxmox, 4085 Virtualizor, 5656 SolusVM." />
            <x-form.field class="md:col-span-2" name="location" label="Location shown to clients" :value="$node->location" placeholder="Mumbai, India" />
        </div>
        <div class="mt-6 grid gap-4 border-t border-line-sky pt-5 sm:grid-cols-2">
            <x-ui.switch id="n-active" name="is_active" value="1" label="Active" description="Used for links and new VMs." :checked="old('is_active', $node->is_active)" />
            <x-ui.switch id="n-tls" name="verify_tls" value="1" label="Verify the panel's TLS certificate" :checked="old('verify_tls', $node->verify_tls)" />
        </div>
    </x-ui.card>

    <x-ui.card title="API credentials" :description="'Stored encrypted and never shown again. '.($node->exists ? 'Leave a field empty to keep the stored value.' : 'Fill in the fields for the panel you picked.')">
        @error('credentials')<p class="mb-3 text-sm font-medium text-danger">{{ $message }}</p>@enderror
        <div class="grid gap-4">
            @foreach ($drivers as $key => [$label, $port, $fields])
                @continue($fields === [])
                <div class="rounded-lg border border-line-sky p-4">
                    <p class="text-sm font-semibold text-ink">{{ $label }}</p>
                    <div class="mt-3 grid grid-cols-1 gap-4 md:grid-cols-2">
                        @foreach ($fields as $field => $fieldLabel)
                            <x-form.field :name="'credentials['.$key.'_'.$field.']'" :id="'c-'.$key.'-'.$field" :label="$fieldLabel" type="password" autocomplete="off" />
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </x-ui.card>

    <x-ui.card title="Operating systems" description="The panel's template or OS id for each system. Clients can reinstall only the systems you fill in.">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            @foreach (config('virtualization.os') as $slug => $label)
                <x-form.field :name="'os_templates['.$slug.']'" :id="'os-'.$slug" :label="$label" :value="($node->os_templates ?? [])[$slug] ?? null" autocomplete="off" />
            @endforeach
        </div>
    </x-ui.card>

    <x-ui.card title="Automatic VPS creation" :description="'Paid orders for plans set to VPS node at Pricing are built on an active node in the plan\'s location (the location above must contain it, e.g. Mumbai, India for India plans) that still has room. The VM gets the '.(config('virtualization.os')[config('virtualization.default_os')] ?? config('virtualization.default_os')).' template above.'">
        <p class="text-sm font-semibold text-ink">Size of this server</p>
        <p class="mt-1 text-sm">What the dedicated server can give out. Every VPS order takes its plan's vCPU, RAM and disk from these; when one runs out, new orders go to another node (or wait for your team). Blank = not checked.</p>
        <div class="mt-3 grid grid-cols-1 gap-4 md:grid-cols-4">
            <x-form.field name="max_cores" label="vCPU to give out" type="number" :value="$node->max_cores" hint="e.g. 64 (32 cores × 2 threads)" />
            <x-form.field name="max_ram_gb" label="RAM to give out (GB)" type="number" :value="$node->max_ram_gb" hint="Leave 4–8 GB for the host." />
            <x-form.field name="max_disk_gb" label="Disk to give out (GB)" type="number" :value="$node->max_disk_gb" hint="Storage pool size." />
            <x-form.field name="max_vms" label="Maximum VMs" type="number" :value="$node->max_vms" hint="Blank = no limit." />
        </div>
        @foreach (\App\Models\VpsNode::CREATE_OPTIONS as $key => $options)
            @continue($options === [] || ! isset($drivers[$key]))
            <div class="mt-4 rounded-lg border border-line-sky p-4">
                <p class="text-sm font-semibold text-ink">{{ $drivers[$key][0] }}</p>
                <div class="mt-3 grid grid-cols-1 gap-4 md:grid-cols-2">
                    @foreach ($options as $option => [$optionLabel, $optionHint])
                        <x-form.field :name="'create_options['.$key.'_'.$option.']'" :id="'co-'.$key.'-'.$option" :label="$optionLabel" :hint="$optionHint"
                                      :value="$node->driver === $key ? (($node->create_options ?? [])[$option] ?? null) : null" autocomplete="off" />
                    @endforeach
                </div>
            </div>
        @endforeach
    </x-ui.card>

    <div class="flex flex-wrap items-center gap-3">
        <x-ui.button variant="primary" icon="check">{{ $node->exists ? 'Save node' : 'Add node' }}</x-ui.button>
        <x-ui.button variant="outline" :href="route('admin.vps-nodes')">Cancel</x-ui.button>
    </div>
</form>

@if ($node->exists)
    <x-ui.dialog.confirm id="del-node" :title="'Remove '.$node->name.'?'" :action="route('admin.vps-nodes.destroy', $node)" method="DELETE" confirm="Remove node">
        Services linked to it lose their control panel until they are linked to another node. VMs are not deleted at the panel.
    </x-ui.dialog.confirm>
@endif
@endsection
