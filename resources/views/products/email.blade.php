@php
    $copy = config('ambition.products.email');
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $plans = $pricing->plans('email');
    $mailPlans = collect($plans)->map(fn ($p) => ['slug' => $p['slug'], 'name' => $p['name'], 'price' => $pricing->amounts($p['slug'], $pricing->defaultCycle($p['slug']))])->values();
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <x-product.hero-cta group="email" label="See email plans" />
    <x-slot:aside>
        {{-- Signature interaction: mailbox cost calculator. --}}
        <div class="mock" data-mail-calc>
            <div class="mock-bar">
                <p class="flex items-center gap-2 font-display font-semibold text-ink"><x-lucide name="calculator" class="size-4.5 text-cobalt" />Cost for your team</p>
                <x-tax-note class="text-xs" />
            </div>
            <div class="p-6">
            <x-ui.label for="mail-plan">Plan</x-ui.label>
            <div class="mt-2"><x-ui.select id="mail-plan" name="mail-plan">
                @foreach ($plans as $p)
                    <option value="{{ $p['slug'] }}" @selected($p['featured'])>{{ $p['name'] }} ({{ $p['specs']['storage'] ?? '' }})</option>
                @endforeach
            </x-ui.select></div>
            <div class="mt-4 flex items-center justify-between gap-4">
                <x-ui.label for="mail-count">Mailboxes</x-ui.label>
                <div class="flex h-10 items-stretch overflow-hidden rounded-lg border border-input bg-paper shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/25">
                    <button type="button" data-step="-1" class="grid w-11 place-items-center text-ink transition-colors hover:bg-cloud hover:text-cobalt" aria-label="One fewer mailbox"><x-lucide name="minus" class="size-4" /></button>
                    <input id="mail-count" name="mail-count" type="number" min="1" max="500" value="5" inputmode="numeric" class="w-16 border-x border-line text-center font-semibold text-ink [appearance:textfield] focus:outline-none [&::-webkit-inner-spin-button]:appearance-none">
                    <button type="button" data-step="1" class="grid w-11 place-items-center text-ink transition-colors hover:bg-cloud hover:text-cobalt" aria-label="One more mailbox"><x-lucide name="plus" class="size-4" /></button>
                </div>
            </div>
            <div class="mt-5 rounded-lg border border-line-sky bg-cloud p-4" aria-live="polite">
                <p class="text-sm text-ink-soft">Per month, billed {{ strtolower(\App\Enums\BillingCycle::from($pricing->defaultCycle($plans[0]['slug']))->label()) }}</p>
                <p class="price font-display text-4xl font-bold tracking-tight text-ink" data-mail-total></p>
                <p class="mt-1 text-sm text-ink-soft"><span data-mail-each></span> per mailbox. <x-tax-note /></p>
            </div>
            </div>
        </div>
    </x-slot:aside>
</x-page-hero>

<x-product.plans group="email" title="Business email plans" intro="Priced per mailbox, per month. Mix and match mailbox counts at checkout." />

<section class="relative overflow-hidden bg-paper py-20 md:py-24" aria-labelledby="inbox-title">
    <div aria-hidden="true" class="pointer-events-none absolute -right-32 top-0 size-[30rem] rounded-full bg-indigo/10 blur-[120px]"></div>
    <div class="relative mx-auto grid max-w-7xl grid-cols-1 gap-12 px-4 lg:grid-cols-[1.1fr_1fr] lg:items-center [&>*]:min-w-0">
        <x-art.inbox />
        <div>
            <x-section-heading id="inbox-title" title="An inbox that looks like a business" intro="Customers trust accounts@yourbrand.in more than a free webmail address. Read it in the browser or on any phone and laptop." />
            <ul class="mt-8 grid gap-5 sm:grid-cols-2">
                @foreach ([
                    ['globe', 'Webmail anywhere', 'A fast web inbox at webmail.yourbrand.in.'],
                    ['smartphone', 'Phone and laptop sync', 'IMAP and SMTP for Gmail app, Outlook and Apple Mail.'],
                    ['send', 'Generous sending limits', 'Up to 1,000 messages a day on Enterprise.'],
                    ['inbox', 'Free import', 'We bring over mail from Gmail, Microsoft 365 or any IMAP host.'],
                ] as [$icon, $t, $d])
                    <li class="flex gap-3.5">
                        <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt ring-1 ring-inset ring-cobalt/10" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                        <span><span class="block font-semibold text-ink">{{ $t }}</span><span class="block text-sm">{{ $d }}</span></span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>

<section class="border-y border-line-sky bg-cloud py-20 md:py-24" aria-labelledby="deliver-title">
    <div class="mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1fr_1.4fr] [&>*]:min-w-0">
        <div>
            <x-section-heading id="deliver-title" title="Mail that lands in the inbox, not spam" />
            <ul class="mt-8 space-y-6">
                @foreach ($copy['deliverability'] as $row)
                    @php [$t, $d] = $row; @endphp
                    <li class="flex gap-4"><span class="grid size-10 shrink-0 place-items-center rounded-lg bg-paper text-cobalt shadow-xs ring-1 ring-inset ring-line-sky" aria-hidden="true"><x-lucide :name="$row[2] ?? 'check'" class="size-5" /></span><span><span class="block font-semibold text-ink">{{ $t }}</span>{{ $d }}</span></li>
                @endforeach
            </ul>
        </div>
        <div class="rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-card)]">
            <div class="border-b border-line-sky px-6 pb-5 pt-6">
                <h3 class="font-display text-lg font-semibold text-ink">DNS records we set up for you</h3>
                <p class="mt-1 text-sm">If your domain uses our nameservers, these are added automatically. Elsewhere, copy them into your DNS provider.</p>
            </div>
            <div class="overflow-x-auto" role="region" aria-label="Example email DNS records" tabindex="0">
                <table class="w-full min-w-[560px] text-left text-sm">
                    <thead class="border-b border-line bg-ice/80 text-xs text-ink-soft">
                        <tr><th scope="col" class="px-4 py-3 font-semibold">Type</th><th scope="col" class="px-4 py-3 font-semibold">Host</th><th scope="col" class="px-4 py-3 font-semibold">Value</th><th scope="col" class="px-4 py-3 font-semibold">Priority</th></tr>
                    </thead>
                    <tbody class="font-mono text-[0.8125rem] text-ink">
                        @foreach ($copy['dns'] as [$type, $host, $value, $prio])
                            <tr class="border-b border-line last:border-0 hover:bg-ice/60"><td class="px-4 py-3"><span class="zone-type zone-type-{{ strtolower($type) }}">{{ $type }}</span></td><td class="px-4 py-3">{{ $host }}</td><td class="break-all px-4 py-3">{{ $value }}</td><td class="px-4 py-3">{{ $prio }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="border-t border-line-sky bg-ice/50 px-6 py-3 text-sm">Your exact DKIM key is shown in the client area after setup.</p>
        </div>
    </div>
</section>

<x-product.why-us set="email" />

<x-product.use-cases :items="$copy['use_cases'] ?? []" title="Who uses business email" />

<x-product.compare group="email" :rows="$copy['compare']" />

<x-product.cross-sell :items="['domains', 'shared', 'workspace']" surface="bg-cloud" />

<x-product.faq-section :items="$copy['faq']" title="Business email questions" surface="bg-paper" />

<x-cta-band copy="email" primary-href="#plans" :secondary-href="route('sales')" />
<x-product.schema group="email" :description="$copy['intro']" />

<script type="module">
    const root = document.querySelector('[data-mail-calc]');
    const plans = @json($mailPlans);
    const count = root.querySelector('[name=mail-count]');
    const render = () => {
        const code = window.AH.currentCurrency();
        const plan = plans.find((p) => p.slug === root.querySelector('[name=mail-plan]').value);
        const n = Math.min(500, Math.max(1, parseInt(count.value, 10) || 1));
        const each = plan.price[code] ?? 0;
        root.querySelector('[data-mail-total]').textContent = window.AH.formatMoney(each * n, code);
        root.querySelector('[data-mail-each]').textContent = window.AH.formatMoney(each, code);
    };
    root.querySelectorAll('[data-step]').forEach((b) => b.addEventListener('click', () => {
        count.value = Math.min(500, Math.max(1, (parseInt(count.value, 10) || 1) + Number(b.dataset.step)));
        render();
    }));
    root.addEventListener('input', render);
    root.addEventListener('change', render);
    window.addEventListener('currency:change', render);
    render();
</script>
@endsection
