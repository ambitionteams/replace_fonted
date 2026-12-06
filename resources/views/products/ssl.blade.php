@php
    $copy = config('ambition.products.ssl');
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $plans = $pricing->plans('ssl');
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <x-product.hero-cta group="ssl" label="Compare certificates" />
    <x-slot:aside>
        <figure class="overflow-hidden rounded-[var(--radius-panel)] border border-line-dark bg-paper shadow-2xl shadow-black/50" aria-label="Example: how a secured site appears in the browser">
            <div class="flex items-center gap-2 border-b border-line bg-ice px-4 py-3">
                <span class="size-3 rounded-full bg-line"></span><span class="size-3 rounded-full bg-line"></span><span class="size-3 rounded-full bg-line"></span>
                <div class="ml-3 flex flex-1 items-center gap-2 rounded-full border border-line bg-paper px-3 py-1.5 text-sm text-ink">
                    <svg class="size-4 text-emerald" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M6 11h12v9H6zM9 11V8a3 3 0 0 1 6 0v3"/></svg>
                    https://mybrand.in
                </div>
            </div>
            <dl class="space-y-3 p-6 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-ink-soft">Connection</dt><dd class="font-semibold text-emerald-strong">Secure (TLS 1.3)</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-ink-soft">Issued to</dt><dd class="font-semibold text-ink">MyBrand Private Limited</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-ink-soft">Validation</dt><dd class="font-semibold text-ink">Organisation validated</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-ink-soft">Valid for</dt><dd class="font-semibold text-ink">12 months</dd></div>
            </dl>
            <p class="border-t border-line px-6 py-3 text-xs text-ink-soft">Example certificate details.</p>
        </figure>
    </x-slot:aside>
</x-page-hero>

<x-product.plans group="ssl" title="SSL certificates" intro="Priced per year. Installation help and unlimited reissues included." />

<section class="border-b border-line bg-paper py-16" aria-label="Included with every certificate">
    <ul class="mx-auto grid max-w-7xl gap-6 px-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            ['lock', '256-bit encryption', 'Logins, forms and payments encrypted between browser and server.'],
            ['badge-check', 'Trusted by every browser', 'No "Not secure" warning in Chrome, Safari, Firefox or Edge.'],
            ['wrench', 'Installed for you', 'We install it on AmbitionHost servers, or guide you anywhere else.'],
            ['refresh-cw', 'Unlimited reissues', 'Changed server or lost the key? Reissue at no cost.'],
        ] as [$icon, $t, $d])
            <li class="flex gap-4">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>
                <span><span class="block font-semibold text-ink">{{ $t }}</span><span class="block text-[15px]">{{ $d }}</span></span>
            </li>
        @endforeach
    </ul>
</section>

<section class="mx-auto max-w-7xl px-4 py-20">
    <h2 class="text-3xl font-bold md:text-4xl">Which certificate do you need?</h2>
    <div class="relative mt-8 overflow-x-auto rounded-[var(--radius-panel)] border border-line shadow-[var(--shadow-card)]">
        <table class="w-full min-w-[760px] text-left">
            <thead class="bg-ice">
                <tr>
                    <th scope="col" class="px-5 py-4"><span class="sr-only">Detail</span></th>
                    @foreach ($plans as $p)
                        <th scope="col" class="px-5 py-4">
                            <span class="block font-display font-semibold text-ink">{{ $p['name'] }}</span>
                            <span class="text-sm font-normal text-ink-soft"><x-price :plan="$p['slug']" class="font-semibold text-ink" />/yr</span>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($copy['validation'] as $row)
                    <tr>
                        <th scope="row" class="px-5 py-3.5 font-medium text-ink-soft">{{ $row[0] }}</th>
                        @foreach (array_slice($row, 1, count($plans)) as $cell)
                            <td class="px-5 py-3.5 font-semibold text-ink">{{ $cell }}</td>
                        @endforeach
                    </tr>
                @endforeach
                <tr>
                    <th scope="row" class="px-5 py-3.5 font-medium text-ink-soft">Warranty</th>
                    @foreach ($plans as $p)<td class="px-5 py-3.5 font-semibold text-ink">{{ $p['specs']['warranty'] ?? '' }}</td>@endforeach
                </tr>
            </tbody>
        </table>
    </div>
    <p class="mt-4">Hosting with us? Every plan already includes free SSL for all your domains. <a href="{{ $pricing->groupUrl('shared') }}" class="font-semibold text-cobalt hover:underline">See hosting plans</a>.</p>
</section>

<x-product.faq-section :items="$copy['faq']" title="SSL questions" />
<x-product.schema group="ssl" :description="$copy['intro']" />
@endsection
