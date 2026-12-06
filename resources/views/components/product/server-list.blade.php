{{-- Filterable server rows for one pricing group (VPS tabs). Prices come from PricingService; the surrounding
     [data-server-filter] form hides rows below the chosen vCPU / RAM / NVMe minimums. --}}
@props(['group', 'id'])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $plans = $pricing->plans($group);
    $cycles = $plans ? $pricing->cycles($plans[0]['slug']) : [];
    $cycle = $plans ? $pricing->defaultCycle($plans[0]['slug']) : null;
@endphp
@if ($plans)
<div {{ $attributes->class('') }} data-cycle-scope data-cycle="{{ $cycle }}">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <p class="text-sm" data-server-count aria-live="polite">{{ count($plans) }} {{ \Illuminate\Support\Str::plural('server', count($plans)) }}</p>
        @if (count($cycles) > 1)
            <x-cycle-toggle :cycles="$cycles" :selected="$cycle" :name="$id.'-cycle'" :savings="$pricing->cycleSavings($group)" class="bg-paper" />
        @endif
    </div>

    <div class="mt-5 hidden grid-cols-[minmax(0,1.6fr)_repeat(4,minmax(0,1fr))_minmax(0,1.3fr)_9.5rem] gap-4 px-5 text-sm font-semibold text-ink-soft lg:grid" aria-hidden="true">
        <span>Server</span><span>vCPU</span><span>Memory</span><span>Storage</span><span>Transfer</span><span>Price</span><span></span>
    </div>
    <ul class="mt-3 space-y-3" role="list">
        @foreach ($plans as $plan)
            @php
                $s = $plan['specs'];
                $diskGb = (int) ($s['storage'] ?? 0) * (str_contains($s['storage'] ?? '', 'TB') ? 1000 : 1);
            @endphp
            <li data-server-row data-cpu="{{ (int) ($s['cpu'] ?? 0) }}" data-ram="{{ (int) ($s['ram'] ?? 0) }}" data-disk="{{ $diskGb }}" data-location="{{ $s['location'] ?? '' }}"
                @class([
                    'grid grid-cols-2 items-center gap-x-4 gap-y-3 rounded-[var(--radius-panel)] bg-paper p-5 sm:grid-cols-4 lg:grid-cols-[minmax(0,1.6fr)_repeat(4,minmax(0,1fr))_minmax(0,1.3fr)_9.5rem]',
                    'border-2 border-emerald shadow-[var(--shadow-lift)]' => $plan['featured'],
                    'border border-line-sky shadow-[var(--shadow-card)]' => ! $plan['featured'],
                ])>
                <div class="col-span-2 sm:col-span-4 lg:col-span-1">
                    <h3 class="text-lg font-bold">{{ $plan['name'] }}</h3>
                    <p class="text-sm">{{ $plan['tagline'] }}</p>
                    @if ($plan['featured'])<span class="mt-1 inline-block rounded-full bg-emerald-strong px-2.5 py-0.5 text-xs font-bold text-paper">Most popular</span>@endif
                </div>
                @foreach (['cpu' => 'vCPU', 'ram' => 'Memory', 'storage' => 'Storage', 'bandwidth' => 'Transfer'] as $key => $label)
                    <p class="text-sm"><span class="block text-xs lg:sr-only">{{ $label }}</span><span class="font-semibold text-ink">{{ $s[$key] ?? '—' }}</span></p>
                @endforeach
                <p class="col-span-2 sm:col-span-2 lg:col-span-1">
                    <span class="flex items-baseline gap-1"><x-price :plan="$plan['slug']" :cycle="$cycle" all-cycles class="font-display text-2xl font-bold text-ink" /><span class="text-sm font-semibold">/mo</span></span>
                    <span class="block text-xs"><x-price :plan="$plan['slug']" :cycle="$cycle" field="list_per_unit" all-cycles class="line-through decoration-1" /> <x-tax-note /></span>
                </p>
                <x-add-to-cart :plan="$plan['slug']" :cycle="$cycle" :variant="$plan['featured'] ? 'btn-primary' : 'btn-outline'" small class="col-span-2 sm:col-span-2 lg:col-span-1">
                    Add to cart<span class="sr-only">: {{ $plan['name'] }}</span>
                </x-add-to-cart>
            </li>
        @endforeach
    </ul>
    <p class="mt-4 rounded-[var(--radius-panel)] border border-dashed border-line-strong bg-paper p-6 text-center" data-server-empty hidden>
        No server matches those filters. Lower a filter, or <a href="{{ route('contact') }}" class="font-semibold text-cobalt underline">ask us for a custom size</a>.
    </p>
</div>
@endif
