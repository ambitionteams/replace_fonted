{{-- Paid orders with a service or domain not active yet (OrderAlerts::awaiting()). Telegram reminds about these too. --}}
<x-ui.card as="section" class="mt-6" aria-labelledby="h-awaiting" :padding="false">
    <x-ui.card.header border>
        <x-ui.card.title as="h2" id="h-awaiting" class="flex items-center gap-2"><x-lucide name="timer" class="size-5 text-amber-strong" />Awaiting activation</x-ui.card.title>
        <x-ui.card.description>Paid orders with something still to set up. Oldest first; the team chat is reminded until they are active.</x-ui.card.description>
        <x-ui.card.action><x-ui.badge variant="warning" dot>{{ count($orders) }}</x-ui.badge></x-ui.card.action>
    </x-ui.card.header>
    <ul class="divide-y divide-line-sky">
        @foreach ($orders as $order)
            <li>
                <a @if ($order['link']) href="{{ $order['link'] }}" @endif class="flex flex-wrap items-center justify-between gap-3 px-6 py-3 transition-colors hover:bg-ice">
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-semibold text-ink">{{ $order['number'] }} · {{ $order['client'] }}</span>
                        <span class="block truncate text-xs">{{ implode('; ', array_merge($order['pending_services'], $order['pending_domains'])) }}</span>
                    </span>
                    <span class="flex items-center gap-3 text-xs">
                        <span>{{ $order['placed_at']?->diffForHumans() }}</span>
                        <x-ui.badge variant="warning" dot>Not active</x-ui.badge>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</x-ui.card>
