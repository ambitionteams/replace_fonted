@extends('layouts.client', ['title' => 'My services'])

@section('client')
<x-ui.page-header icon="server" tone="cobalt" title="My services" description="Shared, WordPress, VPS and cloud hosting on your account.">
    <x-slot:actions>
        <x-ui.button variant="outline" icon="plus" :href="route('dashboard.order')">Add a service</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@if ($services->total() > 0 || $searching)
    <x-ui.list-search label="Search your services" placeholder="Domain, plan or IP address" :count="$services->total()" />
@endif

@if ($services->isEmpty() && $searching)
    <x-ui.empty-state icon="search" title="No service matches" description="Check the spelling, or clear the search to see every service." />
@elseif ($services->isEmpty())
    <x-ui.empty-state icon="server" title="No services yet" description="Hosting you order appears here as soon as it's paid.">
        <x-ui.button variant="primary" :href="route('hosting.shared')">Shared hosting</x-ui.button>
        <x-ui.button variant="outline" :href="route('hosting.vps')">VPS</x-ui.button>
        <x-ui.button variant="outline" :href="route('hosting.agent')">AI Agent VPS</x-ui.button>
    </x-ui.empty-state>
@else
    <ul class="grid grid-cols-1 gap-4" aria-label="Your services">
        @foreach ($services as $service)
            @php $plan = $service->plan(); @endphp
            <li class="flex min-w-0 flex-col gap-4 rounded-xl border border-line-sky bg-paper p-5 shadow-[var(--shadow-card)] sm:p-6 md:flex-row md:items-center">
                <div class="flex min-w-0 flex-1 items-start gap-4">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="config('billing.group_icons')[$service->group] ?? 'server'" class="size-5" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-display text-lg font-semibold text-ink"><a href="{{ route('dashboard.services.show', $service) }}" class="hover:text-cobalt">{{ $service->name() }}</a></h2>
                            <x-status :status="$service->status" />
                        </div>
                        <p class="mt-0.5 truncate text-sm">{{ $service->domain ?: 'No domain set' }} · {{ $service->isRecurring() ? 'billed every '.$service->cycleLabel() : $service->cycleLabel() }}</p>
                        @if ($plan && $plan['specs'])
                            <p class="mt-2 flex flex-wrap gap-1.5">
                                @foreach (array_slice($plan['specs'], 0, 4, true) as $key => $spec)<x-ui.badge variant="muted">{{ $spec }} <span class="font-normal">{{ strtolower(config('ambition.spec_labels')[$key] ?? $key) }}</span></x-ui.badge>@endforeach
                            </p>
                        @endif
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-x-6 gap-y-3 md:flex-nowrap">
                    <div class="text-sm md:text-right">
                        @if ($service->next_due_at)
                            <p class="text-ink-soft">Renews</p>
                            <p class="font-semibold text-ink">{{ $service->next_due_at->format('j M Y') }}</p>
                        @else
                            <p class="text-ink-soft">{{ $service->status !== 'pending' ? '–' : ($service->openInvoice('new_service') ? 'Activates when paid' : 'Being set up') }}</p>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        @if (in_array($service->status, ['active', 'suspended'], true))
                            @if ($service->renewsThroughTeam())<x-ui.button size="sm" variant="secondary" icon="refresh-cw" :href="route('dashboard.services.show', $service).'#renew'">Renew<span class="sr-only"> {{ $service->name() }}</span></x-ui.button>@else<x-ui.button type="button" size="sm" variant="secondary" icon="refresh-cw" data-dialog-open="renew-{{ $service->id }}">Renew<span class="sr-only"> {{ $service->name() }}</span></x-ui.button>@endif
                        @endif
                        <x-ui.button size="sm" variant="outline" :href="route('dashboard.services.show', $service)">Manage<span class="sr-only"> {{ $service->name() }}</span></x-ui.button>
                    </div>
                </div>
            @if (in_array($service->status, ['active', 'suspended'], true) && ! $service->renewsThroughTeam())
                <x-ui.dialog.confirm :id="'renew-'.$service->id" :title="'Renew '.$service->name().'?'" :action="route('dashboard.services.renew', $service)"
                                     variant="primary" icon="refresh-cw" confirm="Raise renewal invoice">
                    We'll raise an invoice for the next {{ $service->cycleLabel() }} at <x-money :amount="$service->recurring_amount" :currency="$service->currency" class="font-semibold text-ink" /> + tax. Your renewal date moves forward once it's paid. <strong>After payment, please contact our support team. It is mandatory.</strong>
                </x-ui.dialog.confirm>
            @endif
            </li>
        @endforeach
    </ul>
    <x-ui.pagination :paginator="$services" />
@endif
@endsection
