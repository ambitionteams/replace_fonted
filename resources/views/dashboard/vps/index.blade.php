@extends('layouts.client', ['title' => 'VPS & cloud servers'])

@php
    $pills = ['running' => ['Running', 'pill-good'], 'stopped' => ['Stopped', 'pill-muted'], 'suspended' => ['Suspended', 'pill-bad'], 'unknown' => ['Status unknown', 'pill-warn']];
    $vpsUrl = app(\App\Services\Pricing\PricingService::class)->groupUrl('vps');
@endphp

@section('client')
<x-ui.page-header icon="cloud" tone="cyan" title="VPS & cloud servers" description="Power, console, reinstall and live usage for your virtual servers.">
    <x-slot:actions><x-ui.button variant="outline" icon="plus" :href="$vpsUrl">Add a server</x-ui.button></x-slot:actions>
</x-ui.page-header>

@if ($services->total() > 0 || $q !== '')
    <x-ui.list-search label="Search your servers" placeholder="Hostname, IP, plan or username" :count="$services->total()" />
@endif

@if ($services->isEmpty() && $q !== '')
    <x-ui.empty-state icon="search" title="No server matches" description="Check the spelling, or clear the search to see all." />
@elseif ($services->isEmpty())
    <x-ui.empty-state icon="cpu" title="You have no VPS or cloud servers yet." description="KVM VPS with full root access, NVMe storage and Indian data-center locations.">
        <x-ui.button variant="primary" :href="$vpsUrl">See VPS plans</x-ui.button>
    </x-ui.empty-state>
@else
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        @foreach ($services as $service)
            @php $status = $statuses[$service->id] ?? null; @endphp
            <x-ui.card as="article" class="min-w-0">
                <x-ui.card.header>
                    <div class="flex min-w-0 items-start gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$service->group === 'cloud' ? 'cloud' : 'cpu'" class="size-5" /></span>
                        <div class="min-w-0">
                            <x-ui.card.title class="truncate text-base">{{ $status?->hostname ?: ($service->domain ?: $service->name()) }}</x-ui.card.title>
                            <x-ui.card.description class="truncate">{{ $service->name() }}@if ($service->vpsNode?->location) · {{ $service->vpsNode->location }}@endif</x-ui.card.description>
                        </div>
                    </div>
                    <x-ui.card.action>
                        @if ($status && $service->status === 'active')
                            @php [$text, $cls] = $pills[$status->state] ?? $pills['unknown']; @endphp
                            <span class="{{ $cls }}"><span class="pill-dot"></span>{{ $text }}</span>
                        @else
                            <x-status :status="$service->status" />
                        @endif
                    </x-ui.card.action>
                </x-ui.card.header>
                <x-ui.card.content>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div class="min-w-0 rounded-lg border border-line-sky bg-ice/60 px-3 py-2"><dt>IPv4</dt><dd class="mt-0.5">@if ($status && $status->ipv4)<x-copy :value="$status->ipv4[0]" class="text-sm" />@elseif ($service->hasServerLogin())<x-copy :value="$service->ip_address" class="text-sm" />@else<span class="text-ink">–</span>@endif</dd></div>
                        <div class="min-w-0 rounded-lg border border-line-sky bg-ice/60 px-3 py-2"><dt>Renews</dt><dd class="mt-0.5 font-semibold text-ink">{{ $service->next_due_at?->format('j M Y') ?? '–' }}</dd></div>
                    </dl>
                </x-ui.card.content>
                <x-ui.card.footer>
                    @if ($service->hasVpsControl() && $service->vpsNode?->is_active)
                        <x-ui.button size="sm" icon="terminal" :href="route('dashboard.vps.show', $service)">Manage server</x-ui.button>
                    @elseif ($service->hasServerLogin() && ! $service->hasShellControl())
                        <x-ui.button size="sm" icon="monitor" :href="route('dashboard.services.show', $service).'#server-login'">How to connect</x-ui.button>
                    @elseif ($service->hasServerLogin())
                        <x-ui.button size="sm" icon="terminal" :href="route('dashboard.servers.show', $service)">Manage server</x-ui.button>
                    @elseif ($service->status === 'pending')
                        <p class="text-sm" data-vps-pending>Being set up by our team. Your login details will arrive in a support ticket.</p>
                    @else
                        <p class="text-sm">Server controls aren't connected for this service yet. <a href="{{ route('dashboard.tickets.create') }}" class="font-semibold text-cobalt hover:underline">Ask support</a>.</p>
                    @endif
                    <x-ui.button size="sm" variant="outline" :href="route('dashboard.services.show', $service)">Billing & plan</x-ui.button>
                </x-ui.card.footer>
            </x-ui.card>
        @endforeach
    </div>
    <x-ui.pagination :paginator="$services" />
@endif
@endsection
