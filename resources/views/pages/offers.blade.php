@php
    $copy = config('ambition.offers');
    $offers = config('ambition_pricing.domain_offers');
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $wa = config('ambition.contact.sales_whatsapp');
    $claim = $wa ? 'https://wa.me/'.preg_replace('/\D/', '', $wa).'?text='.rawurlencode('Hello Sales Team, I would like to claim a domain offer.') : route('sales');
@endphp
@extends('layouts.app', ['title' => 'Domain Offers: .IN and .COM Deals', 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <div class="mt-8 flex flex-wrap gap-3">
        <a href="{{ $claim }}" class="btn-primary" @if ($wa) target="_blank" rel="noopener" @endif><x-lucide name="message-circle" class="size-4" />Claim an offer</a>
        <a href="#check" class="btn-outline">Check availability</a>
    </div>
</x-page-hero>

<section class="bg-cloud py-20" aria-labelledby="deals-title">
    <div class="mx-auto grid max-w-7xl gap-6 px-4 lg:grid-cols-[1fr_1.4fr]">
        <h2 id="deals-title" class="sr-only">Current deals</h2>
        <div class="card flex flex-col p-7">
            <span class="badge-save w-fit">Hot deal</span>
            <h3 class="mt-4 text-2xl font-bold">.in domain</h3>
            <p class="mt-2 flex items-baseline gap-1"><span class="price font-display text-5xl font-bold text-ink">{{ $pricing->format($offers['in_first_year'], 'INR') }}</span><span class="font-semibold">/ first year</span></p>
            <p class="mt-3">Perfect for Indian businesses, with full DNS management. Renews at <x-tld-price tld="in" action="renew" class="font-semibold text-ink" />/yr.</p>
            <p class="mt-4 rounded-[var(--radius-control)] bg-amber-tint px-4 py-3 text-sm text-amber-strong">KYC is required: the .in registry (NIXI) asks for identity documents to register a .in domain.</p>
            <a href="{{ $claim }}" class="btn-primary mt-6" @if ($wa) target="_blank" rel="noopener" @endif>Order this deal</a>
        </div>
        <div class="card overflow-x-auto p-7">
            <h3 class="text-2xl font-bold">.com bulk pricing</h3>
            <p class="mt-2">The more you buy, the more you save. First-year price per domain.</p>
            <table class="mt-6 w-full min-w-[20rem] text-left">
                <thead class="bg-ice text-sm"><tr><th scope="col" class="px-4 py-3">Quantity</th><th scope="col" class="px-4 py-3">Per domain</th><th scope="col" class="px-4 py-3">Total</th></tr></thead>
                <tbody class="divide-y divide-line">
                    @foreach ($offers['com_bulk'] as [$qty, $each])
                        <tr>
                            <th scope="row" class="px-4 py-3 font-semibold text-ink">{{ $qty }}{{ $loop->last ? '+' : '' }} .com</th>
                            <td class="price px-4 py-3 text-ink">{{ $pricing->format($each, 'INR') }}</td>
                            <td class="price px-4 py-3">{{ $loop->last ? 'Depends on quantity' : $pricing->format($each * $qty, 'INR') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="mt-4 text-sm"><x-tax-note /> Offer prices are for the first year; renewals are at our standard rates.</p>
        </div>
    </div>
</section>

<section class="bg-paper py-20" aria-labelledby="how-title">
    <div class="mx-auto max-w-7xl px-4">
        <h2 id="how-title" class="text-3xl font-bold md:text-4xl">How to claim an offer</h2>
        <ol class="mt-10 grid gap-6 md:grid-cols-2 lg:grid-cols-4">
            @foreach ($copy['steps'] as [$icon, $what, $note])
                <li class="card p-6">
                    <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>
                    <h3 class="mt-4 text-xl font-bold">{{ $what }}</h3>
                    <p class="mt-2">{{ $note }}</p>
                </li>
            @endforeach
        </ol>
    </div>
</section>

<section id="check" class="scroll-mt-20 border-y border-line-sky bg-cloud py-20" aria-labelledby="check-title">
    <div class="mx-auto max-w-3xl px-4">
        <h2 id="check-title" class="text-3xl font-bold md:text-4xl">Check domain availability</h2>
        <p class="mt-3 text-lg">Make sure the name is free before you message our team.</p>
        <x-domain-search id="offers-search" class="mt-8" />
    </div>
</section>

<x-product.faq-section :items="$copy['faq']" title="Offer questions" />
@endsection
