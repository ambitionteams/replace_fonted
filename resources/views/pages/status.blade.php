@extends('layouts.app', ['title' => 'Service status', 'description' => 'Current status of '.config('ambition.brand').' hosting, email, DNS and network services.'])

@php
    $status = config('ambition.status');
    $labels = [
        'operational' => ['Operational', 'bg-emerald-tint text-emerald-strong', 'bg-emerald-bright'],
        'degraded' => ['Degraded performance', 'bg-amber-tint text-amber-strong', 'bg-amber'],
        'maintenance' => ['Scheduled maintenance', 'bg-cobalt-tint text-cobalt-hover', 'bg-cobalt'],
        'outage' => ['Outage', 'bg-danger-tint text-danger', 'bg-danger'],
    ];
    $allUp = collect($status['services'])->every(fn ($s) => $s === 'operational');
@endphp

@section('content')
<x-page-hero :title="$allUp ? 'All systems operational.' : 'Some services are affected.'" :intro="'Uptime across all services in the last 30 days: '.$status['uptime_30d'].'.'" />

<section class="mx-auto max-w-3xl px-4 py-16">
    <ul class="divide-y divide-line overflow-hidden rounded-[var(--radius-panel)] border border-line">
        @foreach ($status['services'] as $service => $state)
            @php [$label, $chip, $dot] = $labels[$state] ?? $labels['outage']; @endphp
            <li class="flex items-center justify-between gap-4 px-6 py-4">
                <span class="font-semibold text-ink">{{ $service }}</span>
                <span class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-sm font-semibold {{ $chip }}"><span class="size-2 rounded-full {{ $dot }}" aria-hidden="true"></span>{{ $label }}</span>
            </li>
        @endforeach
    </ul>
    <p class="mt-6 text-ink-soft">Seeing a problem that isn't listed? Email <a class="font-semibold text-cobalt hover:underline" href="mailto:{{ config('ambition.contact.support_email') }}">{{ config('ambition.contact.support_email') }}</a> and we'll investigate.</p>
</section>
@endsection
