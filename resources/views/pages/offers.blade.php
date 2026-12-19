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
        <x-ui.button :href="$claim" variant="primary" size="lg" icon="message-circle" :target="$wa ? '_blank' : null" :rel="$wa ? 'noopener' : null">Claim an offer</x-ui.button>
        <x-ui.button href="#check" variant="outline" size="lg" icon="search">Check availability</x-ui.button>
    </div>
</x-page-hero>

<section id="special-offers" class="scroll-mt-20 border-b border-line-sky bg-cloud py-20 md:py-24" aria-labelledby="deals-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="deals-title" title="Current deals" />
        <div class="mt-10 grid gap-6 lg:grid-cols-[1fr_1.4fr] [&>*]:min-w-0">
            <div class="relative flex flex-col rounded-xl border border-emerald bg-paper p-6 shadow-[var(--shadow-lift)] ring-1 ring-emerald sm:p-7">
                <x-ui.badge variant="popular" icon="flame" class="absolute -top-3 left-6 px-3 py-1 text-[0.8125rem]">Hot deal</x-ui.badge>
                <h3 class="mt-2 font-display text-2xl font-semibold text-ink">.in domain</h3>
                <p class="mt-3 flex flex-wrap items-baseline gap-x-1"><x-converted-price :amount="$offers['in_first_year']" class="font-display text-5xl font-bold tracking-tight text-ink" /><span class="font-semibold text-ink-soft">/ first year</span></p>
                <p class="mt-3">Perfect for Indian businesses, with full DNS management. Renews at <x-tld-price tld="in" action="renew" class="font-semibold text-ink" />/yr.</p>
                <x-ui.alert variant="warning" icon="id-card" class="mt-5">KYC is required: the .in registry (NIXI) asks for identity documents to register a .in domain.</x-ui.alert>
                <x-ui.button :href="$claim" variant="primary" size="lg" class="mt-6 w-full" :target="$wa ? '_blank' : null" :rel="$wa ? 'noopener' : null">Order this deal</x-ui.button>
            </div>
            <div class="feature-tile tile flex flex-col">
                <div class="px-6 pb-5 pt-6 sm:px-7">
                    <h3 class="font-display text-2xl font-semibold text-ink">.com bulk pricing</h3>
                    <p class="mt-1.5">The more you buy, the more you save. First-year price per domain.</p>
                </div>
                <div class="overflow-x-auto border-y border-line-sky" role="region" aria-label=".com bulk prices" tabindex="0">
                    <table class="w-full min-w-[20rem] text-left">
                        <thead class="border-b border-line bg-ice/80 text-xs text-ink-soft"><tr><th scope="col" class="px-6 py-3 font-semibold sm:px-7">Quantity</th><th scope="col" class="px-4 py-3 font-semibold">Per domain</th><th scope="col" class="px-4 py-3 font-semibold">Total</th></tr></thead>
                        <tbody>
                            @foreach ($offers['com_bulk'] as [$qty, $each])
                                <tr class="border-b border-line transition-colors last:border-0 hover:bg-ice/60">
                                    <th scope="row" class="px-6 py-3.5 font-semibold text-ink sm:px-7"><span class="inline-flex flex-wrap items-center gap-2">{{ $qty }}{{ $loop->last ? '+' : '' }} .com @if ($loop->last)<x-ui.badge variant="info" icon="tag">Best value</x-ui.badge>@endif</span></th>
                                    <td class="px-4 py-3.5"><span @class(['inline-flex rounded-lg px-3 py-1 font-display text-lg font-bold', 'bg-indigo-tint text-indigo' => ! $loop->last, 'bg-indigo text-white' => $loop->last])><x-converted-price :amount="$each" /></span></td>
                                    <td class="px-4 py-3.5">
                                        @if ($loop->last)
                                            Depends on quantity
                                        @else
                                            <x-converted-price :amount="$each" :quantity="$qty" />
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="px-6 py-4 text-sm sm:px-7"><x-tax-note /> Offer prices are for the first year; renewals are at our standard rates.</p>
            </div>
        </div>
    </div>
</section>

<section class="bg-paper py-20 md:py-24" aria-labelledby="how-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="how-title" title="How to claim an offer" />
        <ol class="mt-12 grid gap-5 md:grid-cols-2 lg:grid-cols-4">
            @foreach ($copy['steps'] as [$icon, $what, $note])
                <x-feature-card :icon="$icon" :title="$what">{{ $note }}</x-feature-card>
            @endforeach
        </ol>
    </div>
</section>

<section id="check" class="scroll-mt-20 border-y border-line-sky bg-cloud py-20 md:py-24" aria-labelledby="check-title">
    <div class="mx-auto max-w-3xl px-4">
        <x-section-heading id="check-title" align="center" title="Check domain availability" intro="Make sure the name is free before you message our team." />
        <x-domain-search id="offers-search" class="mt-8" />
    </div>
</section>

<x-product.faq-section :items="$copy['faq']" title="Offer questions" surface="bg-paper" />

<x-cta-band copy="offers" :primary-href="$claim" primary-icon="message-circle" secondary-href="#check" secondary-icon="search" />
@endsection
