@extends('layouts.admin', ['title' => $node->exists ? $node->name : 'Add VPS node'])

@php $drivers = \App\Models\VpsNode::drivers(); $current = old('driver', $node->driver); @endphp

@section('admin')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('admin.vps-nodes') }}" class="font-semibold text-cobalt hover:underline">VPS nodes</a> <span aria-hidden="true">/</span> {{ $node->exists ? $node->name : 'Add' }}</nav>
<h1 class="mt-3 text-3xl font-bold">{{ $node->exists ? 'Edit '.$node->name : 'Add a VPS node' }}</h1>

<form method="POST" action="{{ $node->exists ? route('admin.vps-nodes.update', $node) : route('admin.vps-nodes.store') }}" class="card mt-8 p-6 sm:p-8" novalidate>
    @csrf
    @if ($node->exists) @method('PUT') @endif
    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
        <x-form.field name="name" label="Name" :value="$node->name" placeholder="Mumbai KVM 1" required />
        <div>
            <label for="f-driver" class="field-label">Virtualization panel</label>
            <select id="f-driver" name="driver" class="field py-2.5">
                @foreach ($drivers as $key => [$label])<option value="{{ $key }}" @selected($current === $key)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <x-form.field name="hostname" label="Panel hostname" :value="$node->hostname" placeholder="vz1.example.net" required />
        <x-form.field name="port" label="API port (optional)" type="number" :value="$node->port" hint="Default 4085 Virtualizor admin, 8006 Proxmox, 5656 SolusVM." />
        <x-form.field class="md:col-span-2" name="location" label="Location shown to clients" :value="$node->location" placeholder="Mumbai, India" />
    </div>

    <fieldset class="mt-8">
        <legend class="font-display text-lg font-semibold text-ink">API credentials</legend>
        <p class="mt-1 text-sm">Stored encrypted and never shown again. {{ $node->exists ? 'Leave a field empty to keep the stored value.' : 'Fill in the fields for the panel you picked.' }}</p>
        @error('credentials')<p class="field-error">{{ $message }}</p>@enderror
        @foreach ($drivers as $key => [$label, $port, $fields])
            @continue($fields === [])
            <div class="mt-4 rounded-[var(--radius-control)] border border-line-sky p-4">
                <p class="text-sm font-semibold text-ink">{{ $label }}</p>
                <div class="mt-2 grid grid-cols-1 gap-4 md:grid-cols-2">
                    @foreach ($fields as $field => $fieldLabel)
                        <x-form.field :name="'credentials['.$key.'_'.$field.']'" :id="'c-'.$key.'-'.$field" :label="$fieldLabel" type="password" autocomplete="off" />
                    @endforeach
                </div>
            </div>
        @endforeach
    </fieldset>

    <fieldset class="mt-8">
        <legend class="font-display text-lg font-semibold text-ink">Operating systems</legend>
        <p class="mt-1 text-sm">The panel's template or OS id for each system. Clients can reinstall only the systems you fill in.</p>
        <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-3">
            @foreach (config('virtualization.os') as $slug => $label)
                <x-form.field :name="'os_templates['.$slug.']'" :id="'os-'.$slug" :label="$label" :value="($node->os_templates ?? [])[$slug] ?? null" autocomplete="off" />
            @endforeach
        </div>
    </fieldset>

    <fieldset class="mt-8">
        <legend class="font-display text-lg font-semibold text-ink">Automatic VPS creation</legend>
        <p class="mt-1 text-sm">Paid orders for plans set to "VPS node" at Pricing are built on an active node in the plan's location
            (the location above must contain it, e.g. "Mumbai, India" for India plans) that still has room.
            The VM gets the {{ config('virtualization.os')[config('virtualization.default_os')] ?? config('virtualization.default_os') }} template above.</p>
        <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-3">
            <x-form.field name="max_vms" label="Maximum VMs (optional)" type="number" :value="$node->max_vms" hint="Blank = no limit. Full nodes are skipped for new orders." />
        </div>
        @foreach (\App\Models\VpsNode::CREATE_OPTIONS as $key => $options)
            @continue($options === [] || ! isset($drivers[$key]))
            <div class="mt-4 rounded-[var(--radius-control)] border border-line-sky p-4">
                <p class="text-sm font-semibold text-ink">{{ $drivers[$key][0] }}</p>
                <div class="mt-2 grid grid-cols-1 gap-4 md:grid-cols-2">
                    @foreach ($options as $option => [$optionLabel, $optionHint])
                        <x-form.field :name="'create_options['.$key.'_'.$option.']'" :id="'co-'.$key.'-'.$option" :label="$optionLabel" :hint="$optionHint"
                                      :value="$node->driver === $key ? (($node->create_options ?? [])[$option] ?? null) : null" autocomplete="off" />
                    @endforeach
                </div>
            </div>
        @endforeach
    </fieldset>

    <div class="mt-6 flex flex-wrap gap-6 text-sm">
        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" class="size-4 accent-cobalt" @checked(old('is_active', $node->is_active))> Active</label>
        <label class="flex items-center gap-2"><input type="checkbox" name="verify_tls" value="1" class="size-4 accent-cobalt" @checked(old('verify_tls', $node->verify_tls))> Verify the panel's TLS certificate</label>
    </div>
    <div class="mt-8 flex flex-wrap items-center gap-3">
        <button class="btn-primary">{{ $node->exists ? 'Save node' : 'Add node' }}</button>
        <a href="{{ route('admin.vps-nodes') }}" class="btn-outline">Cancel</a>
    </div>
</form>

@if ($node->exists)
    <form method="POST" action="{{ route('admin.vps-nodes.destroy', $node) }}" class="mt-6" data-confirm="Remove {{ $node->name }}?">
        @csrf @method('DELETE')
        <button class="text-sm font-semibold text-danger hover:underline">Remove this node</button>
    </form>
@endif
@endsection
