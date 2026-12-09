@extends('layouts.client', ['title' => 'Server '.($status->hostname ?: $service->domain ?: $service->name())])

@php
    $pills = ['running' => ['Running', 'pill-good'], 'stopped' => ['Stopped', 'pill-muted'], 'suspended' => ['Suspended', 'pill-bad'], 'unknown' => ['Status unknown', 'pill-warn']];
    [$stateText, $stateClass] = $pills[$status->state] ?? $pills['unknown'];
    $simulated = $node->driver === 'simulator';
@endphp

@section('client')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('dashboard.vps') }}" class="font-semibold text-cobalt hover:underline">VPS & cloud servers</a> <span aria-hidden="true">/</span> {{ $status->hostname ?: $service->domain ?: 'Server' }}</nav>

<div class="mt-3 flex flex-wrap items-center gap-3">
    <h1 class="break-all text-3xl font-bold">{{ $status->hostname ?: $service->domain ?: $service->name() }}</h1>
    <span class="{{ $stateClass }}" data-vps-state><span class="pill-dot"></span>{{ $stateText }}</span>
    @if ($simulated)<span class="pill-info">Simulated server (test mode)</span>@endif
</div>
<p class="mt-1">{{ $service->name() }}@if ($node->location) · {{ $node->location }}@endif</p>

@unless ($active)
    <p class="mt-5 rounded-[var(--radius-control)] border border-danger/30 bg-danger-tint px-4 py-3 font-medium text-danger">
        This server is suspended{{ $service->suspension_reason ? ': '.$service->suspension_reason : '' }}. Power and reinstall controls come back once it's active.
        <a href="{{ route('dashboard.invoices') }}" class="underline underline-offset-2">See invoices</a>
    </p>
@endunless

<x-vps.panel :service="$service" :node="$node" :status="$status" :features="$features" :systems="$systems" :keys="$keys" :active="$active"
             :secret="$secret" :secret-label="$secretLabel" :console="$console" :ticket-url="route('dashboard.tickets.create')"
             :routes="['status' => 'dashboard.vps.status', 'power' => 'dashboard.vps.power', 'console' => 'dashboard.vps.console', 'password' => 'dashboard.vps.password', 'reinstall' => 'dashboard.vps.reinstall']">
    {{-- ============================== SSH KEYS ============================== --}}
    <section class="card min-w-0 p-6 xl:col-span-2" aria-labelledby="h-keys">
        <h2 id="h-keys" class="flex items-center gap-2 text-xl font-bold"><x-lucide name="key-square" class="size-5 text-cobalt" />SSH keys</h2>
        <p class="mt-1 text-sm">Keys saved on your account. Pick them when you reinstall a server and they're added for root, so you can log in without a password.</p>
        @if ($keys->isNotEmpty())
            <ul class="mt-4 divide-y divide-line-sky rounded-[var(--radius-control)] border border-line-sky">
                @foreach ($keys as $key)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <span class="min-w-0"><span class="block font-semibold text-ink">{{ $key->name }}</span><span class="block break-all font-mono text-xs">{{ $key->fingerprint }}</span></span>
                        <form method="POST" action="{{ route('dashboard.ssh-keys.destroy', $key) }}" data-confirm="Delete the SSH key {{ $key->name }}?">
                            @csrf @method('DELETE')
                            <button class="text-sm font-semibold text-danger hover:underline">Delete<span class="sr-only"> {{ $key->name }}</span></button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
        <form method="POST" action="{{ route('dashboard.ssh-keys.store') }}" class="mt-5 grid grid-cols-1 gap-3 md:grid-cols-[14rem_minmax(0,1fr)_auto] md:items-end" novalidate>
            @csrf
            <x-form.field name="name" id="ssh-name" label="Key name" bag="ssh" placeholder="Laptop" maxlength="60" />
            <div class="min-w-0">
                <label for="ssh-key" class="field-label">Public key</label>
                <textarea id="ssh-key" name="public_key" rows="1" class="field font-mono text-sm" spellcheck="false" placeholder="ssh-ed25519 AAAA… you@laptop"
                          @error('public_key', 'ssh') aria-invalid="true" aria-describedby="ssh-key-error" @enderror>{{ old('public_key') }}</textarea>
                @error('public_key', 'ssh')<p id="ssh-key-error" class="field-error">{{ $message }}</p>@enderror
            </div>
            <button class="btn-outline"><x-lucide name="plus" class="size-4" />Add key</button>
        </form>
    </section>
</x-vps.panel>
@endsection
