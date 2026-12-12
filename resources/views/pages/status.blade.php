@extends('layouts.app', ['title' => 'Service status', 'description' => 'Current status of '.config('ambition.brand').' hosting, email, DNS and network services.'])

@php
    $status = config('ambition.status');
    $labels = [
        'operational' => ['Operational', 'success', 'circle-check'],
        'degraded' => ['Degraded performance', 'warning', 'triangle-alert'],
        'maintenance' => ['Scheduled maintenance', 'info', 'wrench'],
        'outage' => ['Outage', 'danger', 'circle-x'],
    ];
    $allUp = collect($status['services'])->every(fn ($s) => $s === 'operational');
@endphp

@section('content')
<x-page-hero :title="$allUp ? 'All systems operational.' : 'Some services are affected.'" :intro="'Uptime across all services in the last 30 days: '.$status['uptime_30d'].'.'" badge="Service status" badge-icon="activity">
    <div class="mt-8 flex flex-wrap gap-3">
        <x-ui.button :href="route('dashboard.tickets.create')" variant="primary" size="lg" icon="ticket">Report a problem</x-ui.button>
        <x-ui.button :href="route('contact')" variant="outline" size="lg" icon="headset">Contact support</x-ui.button>
    </div>
    <x-slot:aside><x-art.status-pulse :all-up="$allUp" /></x-slot:aside>
</x-page-hero>

<section class="bg-cloud py-14 md:py-20" aria-labelledby="status-list-title">
    <div class="mx-auto max-w-3xl px-4">
        <div class="overflow-hidden rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-card)]">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-sky px-6 py-5">
                <h2 id="status-list-title" class="flex items-center gap-3 font-display text-lg font-semibold text-ink">
                    @if ($allUp)<span class="status-dot" aria-hidden="true"></span>@else<x-lucide name="triangle-alert" class="size-5 text-amber-strong" />@endif
                    Current status
                </h2>
                <x-ui.badge variant="outline" icon="activity">{{ $status['uptime_30d'] }} uptime, last 30 days</x-ui.badge>
            </div>
            <ul class="divide-y divide-line">
                @foreach ($status['services'] as $service => $state)
                    @php [$label, $variant, $icon] = $labels[$state] ?? $labels['outage']; @endphp
                    <li class="flex flex-wrap items-center justify-between gap-3 px-6 py-4">
                        <span class="flex items-center gap-3 font-semibold text-ink"><x-lucide :name="$icon" @class(['size-4.5', 'text-emerald-strong' => $variant === 'success', 'text-amber-strong' => $variant === 'warning', 'text-cobalt' => $variant === 'info', 'text-danger' => $variant === 'danger']) />{{ $service }}</span>
                        <x-ui.badge :variant="$variant" dot>{{ $label }}</x-ui.badge>
                    </li>
                @endforeach
            </ul>
        </div>
        <x-ui.alert class="mt-6" icon="life-buoy" title="Seeing a problem that isn't listed?">
            Email <a href="mailto:{{ config('ambition.contact.support_email') }}">{{ config('ambition.contact.support_email') }}</a> and we'll investigate.
        </x-ui.alert>
    </div>
</section>
@endsection
