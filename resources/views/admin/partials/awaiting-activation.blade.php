{{-- Paid orders with a service or domain not active yet (OrderAlerts::awaiting()). Telegram reminds about these too. --}}
<section class="card mt-5 p-6" aria-labelledby="h-awaiting">
    <div class="flex items-center gap-3">
        <span class="grid size-10 place-items-center rounded-xl bg-amber-tint text-amber-strong"><x-lucide name="timer" class="size-5" /></span>
        <div>
            <h2 id="h-awaiting" class="text-xl font-bold">Awaiting activation</h2>
            <p class="text-sm">Paid orders with something still to set up. Oldest first; the team chat is reminded until they are active.</p>
        </div>
    </div>
    <ul class="mt-4 space-y-2">
        @foreach ($orders as $order)
            <li>
                <a @if ($order['link']) href="{{ $order['link'] }}" @endif class="flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius-control)] border border-line-sky px-4 py-3 transition-colors hover:border-cobalt/40 hover:bg-ice">
                    <span class="min-w-0">
                        <span class="block truncate font-semibold text-ink">{{ $order['number'] }} · {{ $order['client'] }}</span>
                        <span class="block truncate text-sm">{{ implode('; ', array_merge($order['pending_services'], $order['pending_domains'])) }}</span>
                    </span>
                    <span class="flex items-center gap-3 text-sm">
                        <span>{{ $order['placed_at']?->diffForHumans() }}</span>
                        <span class="pill-warn"><span class="pill-dot" aria-hidden="true"></span>Not active</span>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</section>
