@php
    $copy = config('ambition.products.reseller');
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $plans = $pricing->plans('reseller');
    $calcPlans = collect($plans)->map(fn ($p) => [
        'slug' => $p['slug'],
        'name' => $p['name'],
        'accounts' => (int) filter_var($p['specs']['accounts'] ?? '0', FILTER_SANITIZE_NUMBER_INT),
        'cost' => $pricing->amounts($p['slug'], $pricing->defaultCycle($p['slug'])),
    ])->values();
    $calc = $copy['calculator'];
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <div class="mt-8 flex flex-wrap items-center gap-3">
        <a href="#calculator" class="btn-primary">Calculate your profit</a>
        <a href="#plans" class="btn-outline">See reseller plans</a>
    </div>
    <x-slot:aside>
        <x-art.whm-panel />
    </x-slot:aside>
</x-page-hero>

{{-- Signature interaction: the white-label profit calculator. --}}
<section id="calculator" class="scroll-mt-20 mx-auto max-w-7xl px-4 py-20" data-reseller-calc>
    <div class="grid gap-10 lg:grid-cols-[1fr_1.1fr] lg:items-start">
        <div>
            <h2 class="text-4xl font-bold">How much could your hosting brand earn?</h2>
            <p class="mt-4 max-w-lg text-lg">Pick a plan, enter how many clients you host and what you charge each of them. Your cost is the plan price, billed {{ strtolower(\App\Enums\BillingCycle::from($pricing->defaultCycle($plans[0]['slug']))->label()) }}.</p>

            <fieldset class="mt-8">
                <legend class="font-semibold text-ink">Reseller plan</legend>
                <div class="mt-3 grid gap-2 sm:grid-cols-3">
                    @foreach ($calcPlans as $i => $p)
                        <label class="card cursor-pointer px-4 py-3 has-[:checked]:border-cobalt has-[:checked]:ring-2 has-[:checked]:ring-cobalt has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-cobalt">
                            <input type="radio" name="calc-plan" value="{{ $p['slug'] }}" class="sr-only" @checked($plans[$i]['featured'])>
                            <span class="block font-display font-semibold text-ink">{{ $p['name'] }}</span>
                            <span class="text-sm">{{ $p['accounts'] }} accounts, <x-price :plan="$p['slug']" class="font-semibold text-ink" />/mo</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="mt-6 grid gap-5 sm:grid-cols-2">
                <label class="block">
                    <span class="font-semibold text-ink">Number of clients</span>
                    <input type="number" name="calc-clients" min="1" step="1" value="{{ $calc['clients'] }}" inputmode="numeric"
                           class="mt-2 w-full rounded-[var(--radius-control)] border border-line bg-paper px-4 py-3 text-lg font-semibold text-ink focus:border-cobalt focus:outline-none">
                </label>
                <label class="block">
                    <span class="font-semibold text-ink">You charge each client, per month (<span data-calc-symbol></span>)</span>
                    <input type="number" name="calc-charge" min="0" step="any" inputmode="decimal"
                           class="mt-2 w-full rounded-[var(--radius-control)] border border-line bg-paper px-4 py-3 text-lg font-semibold text-ink focus:border-cobalt focus:outline-none">
                </label>
            </div>
            <p class="mt-3 text-sm font-medium text-danger" data-calc-warning hidden></p>
        </div>

        <div class="rounded-[var(--radius-panel)] border border-line-sky bg-linear-to-b from-paper to-cloud-deep p-8 shadow-[var(--shadow-lift)]" aria-live="polite">
            <p class="text-sm">Estimated monthly profit</p>
            <p class="price mt-1 font-display text-6xl font-bold text-emerald-strong" data-calc-profit></p>
            <p class="mt-2"><span data-calc-margin class="font-semibold text-ink"></span> margin</p>
            <dl class="mt-8 divide-y divide-line-sky border-y border-line-sky">
                <div class="flex justify-between py-3"><dt>Your revenue</dt><dd class="price font-semibold text-ink" data-calc-revenue></dd></div>
                <div class="flex justify-between py-3"><dt>Your {{ config('ambition.brand') }} cost</dt><dd class="price font-semibold text-ink" data-calc-cost></dd></div>
                <div class="flex justify-between py-3"><dt>Yearly profit</dt><dd class="price font-semibold text-ink" data-calc-yearly></dd></div>
            </dl>
            <a href="#plans" class="btn-primary mt-8 w-full">Choose this plan</a>
            <p class="mt-4 text-xs">Estimate before taxes and your own costs. Prices exclude GST.</p>
        </div>
    </div>
</section>

<section class="border-y border-line-sky bg-cloud py-20">
    <div class="mx-auto max-w-7xl px-4">
        <h2 class="max-w-2xl text-3xl font-bold md:text-4xl">Everything an agency needs to sell hosting</h2>
        <div class="mt-10 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($copy['agency'] as $row)
                @php [$title, $text] = $row; @endphp
                <div class="card p-7 transition-shadow hover:shadow-[var(--shadow-lift)]">
                    <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$row[2] ?? 'check'" /></span>
                    <h3 class="mt-5 text-xl font-bold">{{ $title }}</h3>
                    <p class="mt-2">{{ $text }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

<x-product.plans group="reseller" title="Reseller plans" intro="WHM, white-label nameservers and Imunify360 on every plan." surface="bg-paper" />

<x-product.architecture :layers="$copy['architecture']" title="Your brand on the outside, our stack on the inside" />

<x-product.compare group="reseller" :rows="$copy['compare']" />

<x-product.faq-section :items="$copy['faq']" title="Reseller hosting questions" />
<x-product.schema group="reseller" :description="$copy['intro']" />

<script type="module">
    const root = document.querySelector('[data-reseller-calc]');
    const plans = @json($calcPlans);
    const defaults = @json($calc['charge']);
    const $ = (s) => root.querySelector(s);
    const charge = $('[name=calc-charge]');
    let chargeEdited = false;

    const currency = () => window.AH.currentCurrency();
    const money = (v) => window.AH.formatMoney(v, currency());
    const resetCharge = () => { charge.value = defaults[currency()] ?? ''; };

    function render() {
        const plan = plans.find((p) => p.slug === $('[name=calc-plan]:checked').value);
        const clientsInput = $('[name=calc-clients]');
        let clients = Math.max(1, parseInt(clientsInput.value, 10) || 1);
        const warn = $('[data-calc-warning]');
        warn.hidden = clients <= plan.accounts;
        if (!warn.hidden) {
            warn.textContent = `${plan.name} holds up to ${plan.accounts} accounts. Showing ${plan.accounts}; choose a bigger plan for more.`;
            clients = plan.accounts;
        }
        const price = parseFloat(charge.value) || 0;
        const cost = plan.cost[currency()] ?? 0;
        const revenue = clients * price;
        const profit = revenue - cost;
        $('[data-calc-symbol]').textContent = window.AH.pricing.currencies[currency()].symbol;
        $('[data-calc-revenue]').textContent = money(revenue);
        $('[data-calc-cost]').textContent = money(cost);
        $('[data-calc-profit]').textContent = money(profit);
        $('[data-calc-yearly]').textContent = money(profit * 12);
        $('[data-calc-margin]').textContent = revenue > 0 ? `${Math.round((profit / revenue) * 100)}%` : '0%';
        $('[data-calc-profit]').classList.toggle('text-emerald-strong', profit >= 0);
        $('[data-calc-profit]').classList.toggle('text-danger', profit < 0);
    }

    charge.addEventListener('input', () => { chargeEdited = true; });
    root.addEventListener('input', render);
    root.addEventListener('change', render);
    window.addEventListener('currency:change', () => { if (!chargeEdited) resetCharge(); render(); });
    resetCharge();
    render();
</script>
@endsection
