@extends('layouts.client', ['title' => 'Order a new service'])

@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $products = config('ambition.products');
    $icons = ['shared' => 'server', 'wordpress' => 'layout-template', 'reseller' => 'users', 'cloud' => 'cloud', 'vps' => 'cpu', 'ai' => 'sparkles', 'email' => 'mail', 'ssl' => 'lock'];
@endphp

@section('client')
<h1 class="text-3xl font-bold">Order a new service</h1>
<p class="mt-1">Pick a product to compare plans. Prices update with the currency switch at the top; GST is added at checkout for Indian billing addresses.</p>

<section class="card mt-8 p-6" aria-labelledby="h-domain">
    <h2 id="h-domain" class="text-xl font-bold">Find a domain</h2>
    <x-domain-search class="mt-4" />
</section>

<section class="mt-8" aria-labelledby="h-products">
    <h2 id="h-products" class="text-xl font-bold">Hosting, servers and add-ons</h2>
    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($pricing->groups() as $group => $info)
            @php $slug = $pricing->cheapestPlan($group); @endphp
            @continue(! $slug)
            <a href="{{ $pricing->groupUrl($group) }}" class="card group flex flex-col p-5 transition hover:border-cobalt">
                <span class="grid size-10 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icons[$group] ?? 'server'" class="size-5" /></span>
                <span class="mt-3 font-display text-lg font-semibold text-ink group-hover:text-cobalt">{{ $info['name'] }}</span>
                <span class="mt-1 text-sm">{{ $products[$group]['menu'] ?? '' }}</span>
                <span class="mt-auto pt-4 text-sm">From <x-price :plan="$slug" class="font-semibold text-ink" />{{ ($info['per'] ?? 'month') === 'year' ? '/yr' : '/mo' }}</span>
            </a>
        @endforeach
    </div>
</section>
@endsection
