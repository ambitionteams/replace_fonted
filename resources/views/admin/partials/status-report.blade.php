{{-- Status report (SalesReport::status()): active clients and services, near renewal, suspended. Links need services.view. --}}
@php
    $staff = auth()->user();
    $canServices = $staff->hasPermission('services.view');
    $tiles = [
        ['Active clients', $status['active_clients'], 'user-check', 'bg-cobalt-tint text-cobalt', $staff->hasPermission('clients.view') ? route('admin.clients') : null, number_format($status['client_accounts']).' open client accounts'],
        ['Active services', $status['active_services'], 'server', 'bg-indigo-tint text-indigo', $canServices ? route('admin.services', ['status' => 'active']) : null, 'Hosting, VPS and email'],
        ['Renewing in 10 days', $status['renewing_10'], 'clock', 'bg-amber-tint text-amber-strong', $canServices ? route('admin.services', ['renewing' => 10]) : null, 'Active, next due date soon'],
        ['Renewing in 30 days', $status['renewing_30'], 'history', 'bg-cobalt-tint text-cobalt', $canServices ? route('admin.services', ['renewing' => 30]) : null, number_format($status['domains_expiring_30']).' '.\Illuminate\Support\Str::plural('domain', $status['domains_expiring_30']).' expiring too'],
        ['Suspended', $status['suspended_count'], 'pause-circle', $status['suspended_count'] ? 'bg-danger-tint text-danger' : 'bg-emerald-tint text-emerald-strong', $canServices ? route('admin.services', ['status' => 'suspended']) : null, 'Waiting for payment or review'],
    ];
@endphp
<section id="status-report" class="mt-5 scroll-mt-24" aria-labelledby="h-status">
    <h2 id="h-status" class="text-xl font-bold">Status report</h2>
    <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
        @foreach ($tiles as [$label, $value, $icon, $tint, $href, $hint])
            @php $tag = $href ? 'a' : 'div'; @endphp
            <{{ $tag }} @if ($href) href="{{ $href }}" @endif class="kpi group">
                <div class="flex items-center justify-between">
                    <span class="grid size-10 place-items-center rounded-xl {{ $tint }}"><x-lucide :name="$icon" class="size-5" /></span>
                    @if ($href)<x-lucide name="arrow-up-right" class="size-4 text-line-strong transition-colors group-hover:text-cobalt" />@endif
                </div>
                <p class="mt-4 font-display text-3xl font-bold text-ink tabular-nums">{{ number_format($value) }}</p>
                <p class="font-semibold text-ink-strong">{{ $label }}</p>
                <p class="mt-0.5 text-sm">{{ $hint }}</p>
            </{{ $tag }}>
        @endforeach
    </div>

    <div class="mt-5 grid grid-cols-1 gap-5 xl:grid-cols-2">
        <article class="card p-6" aria-labelledby="h-renewing">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 id="h-renewing" class="text-lg font-bold">Near renewal</h3>
                @if ($canServices)<a href="{{ route('admin.services', ['renewing' => 30]) }}" class="btn-soft px-3 py-2 text-sm">All renewing in 30 days</a>@endif
            </div>
            <ul class="mt-3 divide-y divide-line-sky">
                @forelse ($status['renewing'] as $service)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <span class="min-w-0">
                            <span class="block truncate font-semibold text-ink">@if ($canServices)<a href="{{ route('admin.services.show', $service) }}" class="hover:text-cobalt hover:underline">{{ $service->name() }}</a>@else{{ $service->name() }}@endif</span>
                            <span class="block truncate text-sm">{{ $service->domain ?: $service->user?->email }} · <x-money :amount="$service->recurring_amount" :currency="$service->currency" /> {{ strtolower($service->cycleLabel()) }}</span>
                        </span>
                        <span class="text-sm font-semibold text-ink-strong"><time datetime="{{ $service->next_due_at->toDateString() }}">{{ $service->next_due_at->format('j M Y') }}</time> <span class="font-normal">({{ $service->next_due_at->diffForHumans(['parts' => 1]) }})</span></span>
                    </li>
                @empty
                    <li class="py-3 text-sm">No active service renews in the next 30 days.</li>
                @endforelse
            </ul>
        </article>

        <article class="card p-6" aria-labelledby="h-suspended">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 id="h-suspended" class="text-lg font-bold">Suspended services</h3>
                @if ($canServices)<a href="{{ route('admin.services', ['status' => 'suspended']) }}" class="btn-soft px-3 py-2 text-sm">All suspended</a>@endif
            </div>
            <ul class="mt-3 divide-y divide-line-sky">
                @forelse ($status['suspended'] as $service)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <span class="min-w-0">
                            <span class="block truncate font-semibold text-ink">@if ($canServices)<a href="{{ route('admin.services.show', $service) }}" class="hover:text-cobalt hover:underline">{{ $service->name() }}</a>@else{{ $service->name() }}@endif</span>
                            <span class="block text-sm">{{ $service->suspension_reason ?: 'No reason recorded' }} · since {{ $service->suspended_at ? $service->suspended_at->format('j M Y') : 'unknown' }}</span>
                        </span>
                        <x-status status="suspended" />
                    </li>
                @empty
                    <li class="py-3 text-sm">No suspended services.</li>
                @endforelse
            </ul>
        </article>
    </div>
</section>
