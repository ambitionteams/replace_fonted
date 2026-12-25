@extends('layouts.admin', ['title' => 'Products & pricing'])

@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $code = $currency?->code ?? 'INR';
    $canEdit = auth()->user()->can('pricing.manage');
@endphp

@section('admin')
<x-ui.page-header icon="tags" tone="rose" title="Products & pricing" description="Every product sold on the website. Open a plan to change its prices, its details, and whether orders are set up by hand or automatically on a server." />

@include('admin.pricing.nav')

@if ($hiddenRetired)
    <x-ui.alert variant="info" icon="archive" class="mb-4">{{ $hiddenRetired }} old {{ \Illuminate\Support\Str::plural('plan', $hiddenRetired) }} no longer sold {{ $hiddenRetired === 1 ? 'is' : 'are' }} hidden here: existing client services still renew on {{ $hiddenRetired === 1 ? 'it' : 'them' }} at their own recurring amount.</x-ui.alert>
@endif

{{-- Jump to a product group: stays under the top bar while scrolling. --}}
<nav aria-label="Product groups" class="sticky top-16 z-20 -mx-4 mb-2 border-b border-line-sky bg-cloud/90 px-4 py-2 backdrop-blur lg:-mx-8 lg:px-8">
    <ul class="flex gap-1 overflow-x-auto">
        @foreach ($groups as $key => $group)
            <li><a href="#group-{{ $key }}" class="inline-flex h-8 items-center gap-1.5 whitespace-nowrap rounded-lg px-3 text-sm font-semibold text-ink-strong transition-colors hover:bg-paper hover:text-cobalt">{{ $group['name'] }} <span class="text-xs font-medium text-ink-soft">{{ $plans[$key]->count() }}</span></a></li>
        @endforeach
    </ul>
</nav>

@foreach ($groups as $key => $group)
    @php $perYear = ($group['per'] ?? 'month') === 'year'; $siteUrl = $pricing->groupUrl($key); @endphp
    <section id="group-{{ $key }}" class="mt-6 scroll-mt-32" aria-labelledby="h-group-{{ $key }}">
        <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
            <div>
                <h2 id="h-group-{{ $key }}" class="font-display text-lg font-semibold text-ink">{{ $group['name'] }}</h2>
                <p class="text-sm">{{ $plans[$key]->count() }} {{ \Illuminate\Support\Str::plural('plan', $plans[$key]->count()) }} · prices per {{ $perYear ? 'year' : 'month' }} in {{ $code }}, before tax</p>
            </div>
            @if ($siteUrl)<a href="{{ $siteUrl }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 text-sm font-semibold text-cobalt hover:underline"><x-lucide name="external-link" class="size-4" />See it on the website</a>@endif
        </div>
        <x-ui.table :label="$group['name'].' plans'">
            <x-slot:head><th scope="col">Plan</th><th scope="col">Price</th><th scope="col">Set-up after payment</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
            @foreach ($plans[$key] as $plan)
                @php
                    $rows = $plan->prices->where('currency_code', $code)->sortBy(fn ($r) => $r->billing_cycle->months());
                    $first = $rows->first();
                    $units = $first ? $first->billing_cycle->months() / ($perYear ? 12 : 1) : 1;
                @endphp
                <tr>
                    <td class="min-w-48">
                        <a href="{{ route('admin.pricing.plan', $plan) }}" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $plan->name }}</a>
                        @if ($plan->is_featured)<x-ui.badge variant="popular" class="ml-1">Most popular</x-ui.badge>@endif
                        <span class="block font-mono text-xs">{{ $plan->slug }}</span>
                    </td>
                    <td class="min-w-40 tabular-nums">
                        @if ($first)
                            <span class="font-semibold text-ink"><x-money :amount="$first->price / $units" :currency="$code" /></span><span class="text-sm">/{{ $perYear ? 'yr' : 'mo' }}</span>
                            <span class="block text-xs">{{ $n = max($rows->count(), count(app(\App\Services\Pricing\PricingService::class)->cycles($plan->slug))) }} billing {{ \Illuminate\Support\Str::plural('cycle', $n) }}</span>
                        @else
                            <x-ui.badge variant="warning" icon="triangle-alert">No {{ $code }} price</x-ui.badge>
                        @endif
                    </td>
                    <td class="min-w-52">
                        @if ($plan->server_module)
                            <x-ui.badge variant="success" icon="zap">Automatic</x-ui.badge>
                            <span class="mt-1 block text-xs text-ink-strong">{{ $modules[$plan->server_module]['label'] ?? $plan->server_module }}@if ($plan->server) · {{ $plan->server->name }}@elseif (isset(\App\Models\Server::MODULES[$plan->server_module])) · any server @endif</span>
                            @if ($plan->server_package)<span class="block font-mono text-xs">{{ $plan->server_package }}</span>@else<span class="block text-xs font-semibold text-amber-strong">No package chosen</span>@endif
                        @else
                            <x-ui.badge variant="muted" icon="hand">Manual</x-ui.badge>
                            <span class="mt-1 block text-xs">Your team sets it up</span>
                        @endif
                    </td>
                    <td>@if ($plan->is_active)<x-ui.badge variant="success" dot>On sale</x-ui.badge>@else<x-ui.badge variant="muted" dot>Off sale</x-ui.badge>@endif</td>
                    <td class="text-right"><x-ui.button variant="outline" size="sm" :icon="$canEdit ? 'pencil' : 'eye'" :href="route('admin.pricing.plan', $plan)">{{ $canEdit ? 'Edit' : 'View' }}<span class="sr-only"> {{ $plan->name }}</span></x-ui.button></td>
                </tr>
            @endforeach
        </x-ui.table>
    </section>
@endforeach
@endsection
