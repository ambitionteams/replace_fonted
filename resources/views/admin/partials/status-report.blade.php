{{--
    Status report (SalesReport::status()): active clients and services, near renewal, suspended. Links need services.view.
    $tiles (default true): the KPI row. The dashboard passes false because its own KPI row already shows these figures.
--}}
@php
    $staff = auth()->user();
    $canServices = $staff->hasPermission('services.view');
    $tiles = ($tiles ?? true) ? [
        ['Active clients', $status['active_clients'], 'user-check', 'cobalt', $staff->hasPermission('clients.view') ? route('admin.clients') : null, number_format($status['client_accounts']).' open client accounts'],
        ['Active services', $status['active_services'], 'server', 'indigo', $canServices ? route('admin.services', ['status' => 'active']) : null, 'Hosting, VPS and email'],
        ['Renewing in 10 days', $status['renewing_10'], 'clock', 'amber', $canServices ? route('admin.services', ['renewing' => 10]) : null, 'Active, next due date soon'],
        ['Renewing in 30 days', $status['renewing_30'], 'history', 'cobalt', $canServices ? route('admin.services', ['renewing' => 30]) : null, number_format($status['domains_expiring_30']).' '.\Illuminate\Support\Str::plural('domain', $status['domains_expiring_30']).' expiring too'],
        ['Suspended', $status['suspended_count'], 'circle-pause', $status['suspended_count'] ? 'danger' : 'emerald', $canServices ? route('admin.services', ['status' => 'suspended']) : null, 'Waiting for payment or review'],
    ] : [];
@endphp
<section id="status-report" class="mt-8 scroll-mt-24" aria-labelledby="h-status">
    <div class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h2 id="h-status" class="font-display text-xl font-semibold text-ink">Status report</h2>
            <p class="text-sm">Services that renew soon and services on hold.</p>
        </div>
    </div>
    @if ($tiles)
        <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
            @foreach ($tiles as [$label, $value, $icon, $tone, $href, $hint])
                <x-ui.stat :label="$label" :value="number_format($value)" :icon="$icon" :tone="$tone" :href="$href" :hint="$hint" />
            @endforeach
        </div>
    @endif

    <div class="mt-4 grid grid-cols-1 gap-6 xl:grid-cols-2">
        <x-ui.card as="article" class="min-w-0" aria-labelledby="h-renewing" :padding="false">
            <x-ui.card.header border>
                <x-ui.card.title as="h3" id="h-renewing">Near renewal</x-ui.card.title>
                <x-ui.card.description>{{ number_format($status['renewing_30']) }} active {{ \Illuminate\Support\Str::plural('service', $status['renewing_30']) }} due in the next 30 days.</x-ui.card.description>
                @if ($canServices)<x-ui.card.action><x-ui.button variant="secondary" size="sm" :href="route('admin.services', ['renewing' => 30])">View all</x-ui.button></x-ui.card.action>@endif
            </x-ui.card.header>
            <ul class="divide-y divide-line-sky">
                @forelse ($status['renewing'] as $service)
                    <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-6 py-3">
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-semibold text-ink">@if ($canServices)<a href="{{ route('admin.services.show', $service) }}" class="hover:text-cobalt hover:underline">{{ $service->name() }}</a>@else{{ $service->name() }}@endif</span>
                            <span class="block truncate text-xs">{{ $service->domain ?: $service->user?->email }} · <x-money :amount="$service->recurring_amount" :currency="$service->currency" /> {{ strtolower($service->cycleLabel()) }}</span>
                        </span>
                        <span class="text-right text-sm font-semibold text-ink-strong"><time datetime="{{ $service->next_due_at->toDateString() }}">{{ $service->next_due_at->format('j M Y') }}</time> <span class="block text-xs font-normal">{{ $service->next_due_at->diffForHumans(['parts' => 1]) }}</span></span>
                    </li>
                @empty
                    <li><x-ui.empty-state icon="calendar-check" title="Nothing renews soon" description="No active service renews in the next 30 days." class="border-0 py-8" /></li>
                @endforelse
            </ul>
        </x-ui.card>

        <x-ui.card as="article" class="min-w-0" aria-labelledby="h-suspended" :padding="false">
            <x-ui.card.header border>
                <x-ui.card.title as="h3" id="h-suspended" class="flex items-center gap-2">Suspended services <x-ui.badge :variant="$status['suspended_count'] ? 'danger' : 'success'">{{ number_format($status['suspended_count']) }}</x-ui.badge></x-ui.card.title>
                <x-ui.card.description>Waiting for payment or review.</x-ui.card.description>
                @if ($canServices)<x-ui.card.action><x-ui.button variant="secondary" size="sm" :href="route('admin.services', ['status' => 'suspended'])">View all</x-ui.button></x-ui.card.action>@endif
            </x-ui.card.header>
            <ul class="divide-y divide-line-sky">
                @forelse ($status['suspended'] as $service)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-6 py-3">
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-semibold text-ink">@if ($canServices)<a href="{{ route('admin.services.show', $service) }}" class="hover:text-cobalt hover:underline">{{ $service->name() }}</a>@else{{ $service->name() }}@endif</span>
                            <span class="block text-xs">{{ $service->suspension_reason ?: 'No reason recorded' }} · since {{ $service->suspended_at ? $service->suspended_at->timezone('Asia/Kolkata')->format('j M Y') : 'unknown' }}</span>
                        </span>
                        <x-status status="suspended" />
                    </li>
                @empty
                    <li><x-ui.empty-state icon="circle-check" title="No suspended services" description="Every service is running." class="border-0 py-8" /></li>
                @endforelse
            </ul>
        </x-ui.card>
    </div>
</section>
