{{-- One VPS plan card (live ambitionhost.in layout: region + storage chips, name, monthly price, specs, order). --}}
@props(['plan', 'cycle' => 'monthly', 'region' => null])
@php
    ['suffix' => $suffix, 'billed' => $billed] = app(\App\Services\Pricing\PricingService::class)->cycleTexts($plan['slug']);
@endphp
@php
    $s = $plan['specs'];
    $storageType = str_contains($s['storage'] ?? '', 'NVMe') ? 'NVMe' : 'SSD';
    $name = preg_replace('/\s*\([^)]*\)$/', '', $plan['name']);
    $specs = array_filter([
        ['cpu', ($s['cpu'] ?? '').' cores'],
        ['memory-stick', ($s['ram'] ?? '').' RAM'],
        ['hard-drive', ($s['storage'] ?? '').' storage'],
        isset($s['bandwidth']) ? ['activity', $s['bandwidth'].(str_contains($s['bandwidth'], 'Gbps') ? ' network port' : ' bandwidth')] : ['map-pin', ($s['location'] ?? '').' server location'],
    ]);
@endphp
<article data-vps-card {{ $attributes->class('vps-tile relative flex w-[min(20rem,calc(100vw-3rem))] shrink-0 snap-start flex-col rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-card)] transition-[border-color,box-shadow] hover:border-cobalt/50 hover:shadow-[var(--shadow-lift)]') }}>
    <span aria-hidden="true" class="absolute inset-x-0 top-0 h-1.5 rounded-t-xl bg-linear-to-r from-(--tile) to-indigo"></span>
    <div class="p-5 pb-4 pt-6">
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.badge variant="info" icon="map-pin">{{ $region ?? ($s['location'] ?? '') }}</x-ui.badge>
            <x-ui.badge :variant="$storageType === 'NVMe' ? 'secondary' : 'muted'" icon="hard-drive">{{ $storageType }} storage</x-ui.badge>
        </div>
        <h3 class="mt-4 font-display text-xl font-semibold text-ink">{{ $name }}</h3>
        <p class="mt-3 flex items-baseline gap-1">
            <x-price :plan="$plan['slug']" :cycle="$cycle" field="price" all-cycles class="font-display text-4xl font-bold tracking-tight text-ink" />
            <span class="font-semibold text-ink-soft" data-cycle-text='@json($suffix)'>{{ $suffix[$cycle] ?? '/mo' }}</span>
        </p>
        <p class="mt-1 text-sm"><x-price :plan="$plan['slug']" :cycle="$cycle" all-cycles class="font-semibold text-ink" />/mo, <span data-cycle-text='@json($billed)'>{{ $billed[$cycle] ?? '' }}</span>. <x-tax-note /></p>
    </div>
    <ul class="flex-1 space-y-3 border-t border-line-sky px-6 py-5 text-[0.9375rem]" role="list">
        @foreach ($specs as [$icon, $label])
            <li class="flex items-center gap-3"><span class="grid size-8 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt ring-1 ring-inset ring-cobalt/10" aria-hidden="true"><x-lucide :name="$icon" class="size-4" /></span><span class="font-medium text-ink">{{ $label }}</span></li>
        @endforeach
    </ul>
    <div class="px-6 pb-6">
        <x-add-to-cart :plan="$plan['slug']" :cycle="$cycle" variant="default">Add to cart<span class="sr-only">: {{ $plan['name'] }}</span></x-add-to-cart>
        <p class="mt-3 text-center text-xs">Self-managed · <a href="#panel" class="font-semibold text-cobalt hover:underline">add cPanel &amp; WHM</a></p>
    </div>
</article>
