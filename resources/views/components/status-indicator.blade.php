@php
    $services = config('ambition.status.services');
    $allUp = collect($services)->every(fn ($s) => $s === 'operational');
@endphp
<a href="{{ route('status') }}" {{ $attributes->class('inline-flex items-center gap-2.5 rounded-full border border-line-dark px-3 py-1.5 text-sm font-medium text-paper hover:border-mute') }}>
    @if ($allUp)
        <span class="status-dot" aria-hidden="true"></span> All systems operational
    @else
        <span class="relative inline-flex size-2.5 rounded-full bg-amber-400" aria-hidden="true"></span> Some services affected
    @endif
    <span class="text-mute">{{ config('ambition.status.uptime_30d') }} uptime</span>
</a>
