@extends('layouts.client', ['title' => 'VPS & cloud servers'])

@php $pills = ['running' => ['Running', 'pill-good'], 'stopped' => ['Stopped', 'pill-muted'], 'suspended' => ['Suspended', 'pill-bad'], 'unknown' => ['Status unknown', 'pill-warn']]; @endphp

@section('client')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold">VPS & cloud servers</h1>
        <p class="mt-1">Power, console, reinstall and live usage for your virtual servers.</p>
    </div>
    <a href="{{ app(\App\Services\Pricing\PricingService::class)->groupUrl('vps') }}" class="btn-outline"><x-lucide name="plus" class="size-4" />Add a server</a>
</div>

@if ($services->isEmpty())
    <div class="card mt-8 p-8 text-center">
        <span class="mx-auto grid size-12 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="cpu" class="size-6" /></span>
        <p class="mt-4 font-semibold text-ink">You have no VPS or cloud servers yet.</p>
        <p class="mt-1">KVM VPS with full root access, NVMe storage and Indian data-center locations.</p>
        <a href="{{ app(\App\Services\Pricing\PricingService::class)->groupUrl('vps') }}" class="btn-primary mt-5">See VPS plans</a>
    </div>
@else
    <div class="mt-8 grid grid-cols-1 gap-4 lg:grid-cols-2">
        @foreach ($services as $service)
            @php $status = $statuses[$service->id] ?? null; @endphp
            <article class="card flex min-w-0 flex-col p-5">
                <div class="flex items-start gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$service->group === 'cloud' ? 'cloud' : 'cpu'" class="size-5" /></span>
                    <div class="min-w-0 flex-1">
                        <h2 class="truncate font-sans text-base font-semibold text-ink">{{ $status?->hostname ?: ($service->domain ?: $service->name()) }}</h2>
                        <p class="truncate text-sm">{{ $service->name() }}@if ($service->vpsNode?->location) · {{ $service->vpsNode->location }}@endif</p>
                    </div>
                    @if ($status && $service->status === 'active')
                        @php [$text, $cls] = $pills[$status->state] ?? $pills['unknown']; @endphp
                        <span class="{{ $cls }}"><span class="pill-dot"></span>{{ $text }}</span>
                    @else
                        <x-status :status="$service->status" />
                    @endif
                </div>
                @if ($status && $status->ipv4)
                    <p class="mt-3 text-sm">IPv4 <x-copy :value="$status->ipv4[0]" class="ml-1 text-sm" /></p>
                @endif
                <div class="mt-auto flex flex-wrap gap-2 pt-4">
                    @if ($service->hasVpsControl() && $service->vpsNode?->is_active)
                        <a href="{{ route('dashboard.vps.show', $service) }}" class="btn-primary px-3 py-2 text-sm"><x-lucide name="terminal" class="size-4" />Manage server</a>
                    @elseif ($service->status === 'pending')
                        <p class="text-sm">Being set up. We'll email you the login details.</p>
                    @else
                        <p class="text-sm">Server controls aren't connected for this service yet. <a href="{{ route('dashboard.tickets.create') }}" class="font-semibold text-cobalt hover:underline">Ask support</a>.</p>
                    @endif
                    <a href="{{ route('dashboard.services.show', $service) }}" class="btn-soft px-3 py-2 text-sm">Billing & plan</a>
                </div>
            </article>
        @endforeach
    </div>
@endif
@endsection
