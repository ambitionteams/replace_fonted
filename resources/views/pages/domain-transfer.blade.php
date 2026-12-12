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
            <div class="flex items-center gap-3">
                <span class="tile-chip" aria-hidden="true"><x-lucide name="arrow-right-left" class="size-5" /></span>
                <h2 class="text-2xl font-bold tracking-tight">Start a transfer</h2>
            </div>

            <div class="mt-6 grid gap-2">
                <x-ui.label for="transfer-domain">Domain name</x-ui.label>
                <x-ui.input id="transfer-domain" name="domain" icon="globe" :value="old('domain', request('domain'))" placeholder="mybrand.in" autocomplete="off" autocapitalize="none" spellcheck="false" required
                            :aria-invalid="$errors->has('domain') ? 'true' : null" aria-describedby="transfer-price {{ $errors->has('domain') ? 'transfer-domain-error' : '' }}" />
                @error('domain')<p id="transfer-domain-error" class="flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />{{ $message }}</p>@enderror
            </div>

            <div class="mt-4 grid gap-2">
                <x-ui.label for="transfer-epp">EPP / authorisation code</x-ui.label>
                <x-ui.input id="transfer-epp" name="epp_code" icon="key-round" autocomplete="off" autocapitalize="none" spellcheck="false" required
                            :aria-invalid="$errors->has('epp_code') ? 'true' : null" aria-describedby="{{ $errors->has('epp_code') ? 'transfer-epp-error' : 'transfer-epp-hint' }}" class="font-mono" />
                @error('epp_code')<p id="transfer-epp-error" class="flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />{{ $message }}</p>@enderror
                <p id="transfer-epp-hint" class="flex items-center gap-1.5 text-xs text-ink-soft"><x-lucide name="lock" class="size-3.5" />Stored encrypted and used only to request this transfer.</p>
            </div>

            <div id="transfer-price" class="mt-5 rounded-lg border border-line-sky bg-cloud px-4 py-3 text-sm" aria-live="polite">
                <p data-transfer-idle>Enter your domain to see the transfer price.</p>
                <p data-transfer-ok hidden><span class="font-semibold text-ink">Transfer <span data-transfer-tld></span>:</span> <span class="price font-display text-xl font-bold text-ink" data-transfer-amount></span> <span class="text-ink-soft">including 1 year renewal.</span> <x-tax-note /></p>
                <p data-transfer-no hidden class="font-medium text-danger">We don't offer transfers for that extension yet. <a href="{{ route('contact') }}" class="underline">Ask us about it</a>.</p>
            </div>

            {{-- Live check (same source as the domain search): a transfer needs a registered name. --}}
            <div data-transfer-check hidden class="mt-3 flex items-start gap-2.5 rounded-lg border px-4 py-3 text-sm" aria-live="polite">
                <span data-check-spin hidden class="mt-0.5 size-4 shrink-0 animate-spin rounded-full border-2 border-cobalt/25 border-t-cobalt" aria-hidden="true"></span>
                <span data-check-ok hidden class="text-emerald-strong" aria-hidden="true"><x-lucide name="circle-check" class="size-5" /></span>
                <span data-check-free hidden class="text-amber-strong" aria-hidden="true"><x-lucide name="circle-alert" class="size-5" /></span>
                <p class="min-w-0 flex-1"><span data-check-text class="font-medium text-ink"></span>
                    <a data-check-register hidden href="{{ route('domains.index') }}" class="mt-1 block font-semibold text-cobalt hover:underline">Register it instead</a></p>
            </div>

            <x-ui.button variant="primary" size="lg" icon="shopping-cart" class="mt-5 w-full">Add transfer to cart</x-ui.button>
        </form>
    </x-slot:aside>
</x-page-hero>

<x-product.steps :steps="$copy['steps']" title="How a zero-downtime transfer works" />

<section id="transfer-pricing" class="scroll-mt-20 border-y border-line-sky bg-cloud py-20 md:py-24" aria-labelledby="transfer-pricing-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="transfer-pricing-title" title="Transfer pricing">
            <p class="mt-3 text-lg text-ink-soft">Each transfer includes a one-year renewal. Prices per year. <x-tax-note /></p>
        </x-section-heading>
        <div class="relative mt-10 max-h-[36rem] overflow-auto rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-card)]" role="region" aria-label="Transfer prices per extension" tabindex="0">
            <table class="w-full min-w-[560px] text-left">
                <thead class="sticky top-0 z-10 border-b border-line bg-ice/95 text-xs backdrop-blur"><tr>
                    <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Extension</th>
                    <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Transfer (incl. 1 year)</th>
                    <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Renewal after that</th>
                </tr></thead>
                <tbody>
                    @foreach ($tlds as $t)
                        <tr class="border-b border-line transition-colors last:border-0 hover:bg-ice/60">
                            <th scope="row" class="px-5 py-3 font-display text-lg font-semibold text-ink">.{{ $t['tld'] }}</th>
                            <td class="px-5 py-3 font-semibold text-ink"><x-tld-price :tld="$t['tld']" action="transfer" /></td>
                            <td class="px-5 py-3"><x-tld-price :tld="$t['tld']" action="renew" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-5">Want a new domain instead? <a href="{{ route('domains.index') }}" class="font-semibold text-cobalt hover:underline">Search for a domain</a>.</p>
    </div>
</section>

<x-product.why-us set="domains" />

<x-product.cross-sell :items="['domains', 'shared', 'email']" title="While you are moving" intro="Bring your website and email along too. Our team migrates them for free." surface="bg-cloud" />

<x-product.faq-section :items="$copy['faq']" title="Domain transfer questions" surface="bg-paper" />

<x-cta-band copy="transfer" primary-href="#transfer-domain" :secondary-href="route('sales')" />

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
    // Live check: registered names can be transferred; a free name should be registered instead.
    const box = form.querySelector('[data-transfer-check]');
    const show = (state, text) => {
        box.hidden = !state;
        if (!state) return;
        box.className = 'mt-3 flex items-start gap-2.5 rounded-lg border px-4 py-3 text-sm ' + ({ ok: 'border-emerald/40 bg-emerald-tint', free: 'border-amber/40 bg-amber-tint', busy: 'border-line-sky bg-paper' }[state]);
        box.querySelector('[data-check-spin]').hidden = state !== 'busy';
        box.querySelector('[data-check-ok]').hidden = state !== 'ok';
        box.querySelector('[data-check-free]').hidden = state !== 'free';
        box.querySelector('[data-check-text]').textContent = text;
    };
    let timer, seq = 0;
    const check = () => {
        clearTimeout(timer);
        const d = input.value.trim().toLowerCase().replace(/^https?:\/\//, '').replace(/^www\./, '').replace(/\/.*$/, '');
        const tld = d.includes('.') ? tlds.find((t) => d.endsWith('.' + t) && d.length > t.length + 1) : null;
        box.querySelector('[data-check-register]').hidden = true;
        if (!tld) return show(null);
        timer = setTimeout(async () => {
            const mine = ++seq;
            show('busy', `Checking ${d}…`);
            try {
                const res = await fetch(@json(route('domains.check')) + '?domain=' + encodeURIComponent(d), { headers: { Accept: 'application/json' } });
                const data = await res.json();
                if (mine !== seq) return;
                const status = res.ok ? data.results?.[0]?.status : null;
                if (status === 'registered') show('ok', `${d} is registered, so it can be transferred. Get the EPP code from your current registrar.`);
                else if (status === 'available') {
                    show('free', `${d} is not registered yet, so there is nothing to transfer.`);
                    const link = box.querySelector('[data-check-register]');
                    link.href = @json(route('domains.index')) + '?domain=' + encodeURIComponent(d);
                    link.hidden = false;
                } else show(null);
            } catch { if (mine === seq) show(null); }
        }, 600);
    };
    input.addEventListener('input', render);
    input.addEventListener('input', check);
    if (input.value.trim()) check();
    window.addEventListener('currency:change', render);
    render();
</script>
@endsection
