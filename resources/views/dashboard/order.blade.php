@extends('layouts.client', ['title' => 'Order a new service'])

@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $products = config('ambition.products');
    $icons = ['shared' => 'server', 'wordpress' => 'layout-template', 'reseller' => 'users', 'cloud' => 'cloud', 'vps' => 'cpu', 'ai' => 'sparkles', 'email' => 'mail', 'ssl' => 'lock'];
    $groupIcons = config('ambition.group_icons', []);
@endphp

@section('client')
<x-ui.page-header icon="shopping-bag" tone="cobalt" title="Order a new service" description="Pick a product to compare plans. Prices follow the currency switch at the top; GST is added at checkout for Indian billing addresses.">
    <x-slot:actions>
        <x-ui.button variant="outline" icon="shopping-cart" :href="route('cart.index')">View cart</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<x-ui.card as="section" aria-labelledby="h-domain">
    <x-ui.card.header>
        <x-ui.card.title id="h-domain" class="flex items-center gap-2"><x-lucide name="globe" class="size-5 text-cobalt" />Find a domain</x-ui.card.title>
        <x-ui.card.description>Check availability across popular extensions and add it to your cart.</x-ui.card.description>
    </x-ui.card.header>
    <x-ui.card.content><x-domain-search /></x-ui.card.content>
</x-ui.card>

<section class="mt-8" aria-labelledby="h-products">
    <h2 id="h-products" class="font-display text-lg font-semibold text-ink">Hosting, servers and add-ons</h2>
    <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($pricing->groups() as $group => $info)
            @php $slug = $pricing->cheapestPlan($group); @endphp
            @continue(! $slug)
            <a href="{{ $pricing->groupUrl($group) }}" class="group flex min-w-0 flex-col rounded-xl border border-line-sky bg-paper p-5 shadow-[var(--shadow-card)] transition-[border-color,box-shadow,transform] duration-200 hover:-translate-y-0.5 hover:border-cobalt/40 hover:shadow-[var(--shadow-lift)]">
                <span class="flex items-start justify-between gap-3">
                    <span class="grid size-10 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$groupIcons[$group] ?? ($icons[$group] ?? 'server')" class="size-5" /></span>
                    <x-lucide name="arrow-up-right" class="size-4 text-line-strong transition-colors group-hover:text-cobalt" />
                </span>
                <span class="mt-3 font-display text-lg font-semibold text-ink group-hover:text-cobalt">{{ $info['name'] }}</span>
                <span class="mt-1 text-sm">{{ $products[$group]['menu'] ?? '' }}</span>
                <span class="mt-auto flex items-baseline gap-1 border-t border-line-sky pt-4 text-sm">From <x-price :plan="$slug" class="font-display text-lg font-bold text-ink" />{{ ($info['per'] ?? 'month') === 'year' ? '/yr' : '/mo' }}</span>
            </a>
        @endforeach
    </div>
</section>
@endsection
