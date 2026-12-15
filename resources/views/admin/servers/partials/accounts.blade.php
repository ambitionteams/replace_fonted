{{-- Accounts cell of the servers list (also re-rendered by the live refresh). --}}
@php($stats = $server->account_stats)
@if (is_array($stats))
    {{-- What the panel itself holds (WHM listaccts), refreshed when the page opens, by Test connection or Refresh account count. --}}
    @if ($server->max_accounts)
        <x-ui.progress :value="$stats['total']" :max="$server->max_accounts" label="Accounts on the server" :show-value="$stats['total'].' / '.$server->max_accounts.' total'" />
    @else
        <span class="font-semibold text-ink">{{ $stats['total'] }} total</span>
    @endif
    @if (($stats['suspended'] ?? null) !== null)
        <span class="mt-1 flex flex-wrap gap-1">
            <x-ui.badge variant="success">{{ $stats['active'] }} active</x-ui.badge>
            <x-ui.badge :variant="$stats['suspended'] ? 'warning' : 'outline'">{{ $stats['suspended'] }} suspended</x-ui.badge>
        </span>
    @endif
    <span class="mt-1 block text-xs">{{ $server->services_count }} linked to clients here · checked {{ $server->accounts_checked_at?->diffForHumans() }}</span>
@else
    <span class="block">{{ $server->services_count }} linked to clients here</span>
    <span class="block text-xs">Server count not read yet.</span>
@endif
