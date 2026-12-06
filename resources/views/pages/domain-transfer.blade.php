@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $copy = config('ambition.transfer');
    $tlds = $pricing->tlds();
    $transferMap = collect($tlds)->mapWithKeys(fn ($t) => [$t['tld'] => $pricing->tldAmounts($t['tld'], 'transfer')]);
@endphp
@extends('layouts.app', [
    'title' => 'Transfer Your Domain to '.config('ambition.brand'),
    'description' => 'Transfer .in, .com, .co.in and 20+ domains with zero downtime. One year added to your registration, renewal prices shown up front.',
])

@section('content')
<x-page-hero title="Transfer your domain. Keep your site online." intro="Move .in, .com, .co.in and 20+ extensions to {{ config('ambition.brand') }}. The transfer adds a year to your registration, and your website and email keep working throughout.">
    <x-slot:aside>
        <form method="POST" action="{{ route('cart.add') }}" class="mock p-6 sm:p-8" data-transfer-form novalidate>
            @csrf
            <input type="hidden" name="type" value="domain">
            <input type="hidden" name="action" value="transfer">
            <h2 class="text-2xl font-bold">Start a transfer</h2>

            <label for="transfer-domain" class="mt-5 block text-sm font-semibold text-ink">Domain name</label>
            <input id="transfer-domain" name="domain" type="text" value="{{ old('domain', request('domain')) }}" placeholder="mybrand.in" autocomplete="off" autocapitalize="none" spellcheck="false" required
                   @error('domain') aria-invalid="true" @enderror aria-describedby="transfer-price @error('domain') transfer-domain-error @enderror"
                   class="mt-1.5 w-full rounded-[var(--radius-control)] border border-line bg-paper px-4 py-3 text-lg text-ink focus:border-cobalt focus:outline-none aria-invalid:border-danger">
            @error('domain')<p id="transfer-domain-error" class="mt-1.5 text-sm font-medium text-danger">{{ $message }}</p>@enderror

            <label for="transfer-epp" class="mt-4 block text-sm font-semibold text-ink">EPP / authorisation code</label>
            <input id="transfer-epp" name="epp_code" type="text" autocomplete="off" autocapitalize="none" spellcheck="false" required
                   @error('epp_code') aria-invalid="true" aria-describedby="transfer-epp-error" @enderror
                   class="mt-1.5 w-full rounded-[var(--radius-control)] border border-line bg-paper px-4 py-3 font-mono text-ink focus:border-cobalt focus:outline-none aria-invalid:border-danger">
            @error('epp_code')<p id="transfer-epp-error" class="mt-1.5 text-sm font-medium text-danger">{{ $message }}</p>@enderror
            <p class="mt-1.5 text-xs text-ink-soft">Stored encrypted and used only to request this transfer.</p>

            <div id="transfer-price" class="mt-5 rounded-lg bg-ice px-4 py-3 text-sm" aria-live="polite">
                <p data-transfer-idle>Enter your domain to see the transfer price.</p>
                <p data-transfer-ok hidden><span class="font-semibold text-ink">Transfer <span data-transfer-tld></span>:</span> <span class="price font-display text-xl font-bold text-ink" data-transfer-amount></span> <span class="text-ink-soft">including 1 year renewal.</span> <x-tax-note /></p>
                <p data-transfer-no hidden class="font-medium text-danger">We don't offer transfers for that extension yet. <a href="{{ route('contact') }}" class="underline">Ask us about it</a>.</p>
            </div>

            <button type="submit" class="btn-primary mt-5 w-full">Add transfer to cart</button>
        </form>
    </x-slot:aside>
</x-page-hero>

<x-product.steps :steps="$copy['steps']" title="How a zero-downtime transfer works" />

<section id="transfer-pricing" class="scroll-mt-20 border-y border-line-sky bg-cloud py-20">
    <div class="mx-auto max-w-7xl px-4">
        <h2 class="text-3xl font-bold md:text-4xl">Transfer pricing</h2>
        <p class="mt-3 text-lg">Each transfer includes a one-year renewal. Prices per year. <x-tax-note /></p>
        <div class="relative mt-8 overflow-x-auto rounded-[var(--radius-panel)] border border-line bg-paper">
            <table class="w-full min-w-[560px] text-left">
                <thead class="bg-ice text-sm"><tr>
                    <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Extension</th>
                    <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Transfer (incl. 1 year)</th>
                    <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Renewal after that</th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    @foreach ($tlds as $t)
                        <tr>
                            <th scope="row" class="px-5 py-3 font-display text-lg font-semibold text-ink">.{{ $t['tld'] }}</th>
                            <td class="px-5 py-3 font-semibold text-ink"><x-tld-price :tld="$t['tld']" action="transfer" /></td>
                            <td class="px-5 py-3"><x-tld-price :tld="$t['tld']" action="renew" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-4">Want a new domain instead? <a href="{{ route('domains.index') }}" class="font-semibold text-cobalt hover:underline">Search for a domain</a>.</p>
    </div>
</section>

<x-product.why-us set="domains" />

<x-product.cross-sell :items="['domains', 'shared', 'email']" title="While you are moving" intro="Bring your website and email along too. Our team migrates them for free." class="border-t border-line-sky" />

<x-product.faq-section :items="$copy['faq']" title="Domain transfer questions" />

<script type="module">
    const form = document.querySelector('[data-transfer-form]');
    const prices = @json($transferMap);
    const tlds = Object.keys(prices).sort((a, b) => b.length - a.length); // longest match first: co.in before in
    const input = form.querySelector('[name=domain]');
    const $ = (s) => form.querySelector(s);
    const render = () => {
        const d = input.value.trim().toLowerCase().replace(/^https?:\/\//, '').replace(/^www\./, '').replace(/\/.*$/, '');
        const tld = d.includes('.') ? tlds.find((t) => d.endsWith('.' + t) && d.length > t.length + 1) : null;
        $('[data-transfer-idle]').hidden = d.includes('.');
        $('[data-transfer-ok]').hidden = !tld;
        $('[data-transfer-no]').hidden = !d.includes('.') || !!tld;
        if (tld) {
            const code = window.AH.currentCurrency();
            $('[data-transfer-tld]').textContent = '.' + tld;
            $('[data-transfer-amount]').textContent = window.AH.formatMoney(prices[tld][code], code);
        }
    };
    input.addEventListener('input', render);
    window.addEventListener('currency:change', render);
    render();
</script>
@endsection
