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
        <div class="mock p-6" data-mail-calc>
            <p class="font-display text-lg font-semibold text-ink">Cost for your team</p>
            <label class="mt-4 block text-sm font-semibold text-ink" for="mail-plan">Plan</label>
            <select id="mail-plan" name="mail-plan" class="mt-1.5 w-full rounded-[var(--radius-control)] border border-line bg-paper px-3 py-2.5 text-ink focus:border-cobalt focus:outline-none">
                @foreach ($plans as $p)
                    <option value="{{ $p['slug'] }}" @selected($p['featured'])>{{ $p['name'] }} ({{ $p['specs']['storage'] ?? '' }})</option>
                @endforeach
            </select>
            <div class="mt-4 flex items-center justify-between gap-4">
                <label for="mail-count" class="text-sm font-semibold text-ink">Mailboxes</label>
                <div class="flex items-center rounded-[var(--radius-control)] border border-line">
                    <button type="button" data-step="-1" class="px-3.5 py-2 text-lg font-bold text-ink hover:text-cobalt" aria-label="One fewer mailbox">−</button>
                    <input id="mail-count" name="mail-count" type="number" min="1" max="500" value="5" inputmode="numeric" class="w-16 border-x border-line py-2 text-center font-semibold text-ink focus:outline-none">
                    <button type="button" data-step="1" class="px-3.5 py-2 text-lg font-bold text-ink hover:text-cobalt" aria-label="One more mailbox">+</button>
                </div>
            </div>
            <div class="mt-5 rounded-lg bg-ice p-4" aria-live="polite">
                <p class="text-sm text-ink-soft">Per month, billed {{ strtolower(\App\Enums\BillingCycle::from($pricing->defaultCycle($plans[0]['slug']))->label()) }}</p>
                <p class="price font-display text-4xl font-bold text-ink" data-mail-total></p>
                <p class="mt-1 text-sm text-ink-soft"><span data-mail-each></span> per mailbox. <x-tax-note /></p>
            </div>
        </div>
    </x-slot:aside>
</x-page-hero>

<x-product.plans group="email" title="Business email plans" intro="Priced per mailbox, per month. Mix and match mailbox counts at checkout." />

<section class="relative overflow-hidden border-b border-line-sky bg-paper py-24" aria-labelledby="inbox-title">
    <div aria-hidden="true" class="pointer-events-none absolute -right-32 top-0 size-[30rem] rounded-full bg-indigo/10 blur-[120px]"></div>
    <div class="relative mx-auto grid max-w-7xl grid-cols-1 gap-12 px-4 lg:grid-cols-[1.1fr_1fr] lg:items-center [&>*]:min-w-0">
        <x-art.inbox />
        <div>
            <h2 id="inbox-title" class="text-4xl font-bold">An inbox that looks like a business</h2>
            <p class="mt-4 text-lg">Customers trust accounts@yourbrand.in more than a free webmail address. Read it in the browser or on any phone and laptop.</p>
            <ul class="mt-8 grid gap-5 sm:grid-cols-2">
                @foreach ([
                    ['globe', 'Webmail anywhere', 'A fast web inbox at webmail.yourbrand.in.'],
                    ['smartphone', 'Phone and laptop sync', 'IMAP and SMTP for Gmail app, Outlook and Apple Mail.'],
                    ['send', 'Generous sending limits', 'Up to 1,000 messages a day on Enterprise.'],
                    ['inbox', 'Free import', 'We bring over mail from Gmail, Microsoft 365 or any IMAP host.'],
                ] as [$icon, $t, $d])
                    <li class="flex gap-3.5">
                        <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>
                        <span><span class="block font-semibold text-ink">{{ $t }}</span><span class="block text-sm">{{ $d }}</span></span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>

<section class="mx-auto max-w-7xl px-4 py-20">
    <div class="grid gap-12 lg:grid-cols-[1fr_1.4fr] [&>*]:min-w-0">
        <div>
            <h2 class="text-3xl font-bold md:text-4xl">Mail that lands in the inbox, not spam</h2>
            <ul class="mt-8 space-y-6">
                @foreach ($copy['deliverability'] as $row)
                    @php [$t, $d] = $row; @endphp
                    <li class="flex gap-4"><span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$row[2] ?? 'check'" /></span><span><span class="block font-semibold text-ink">{{ $t }}</span>{{ $d }}</span></li>
                @endforeach
            </ul>
        </div>
        <div>
            <h3 class="text-xl font-bold">DNS records we set up for you</h3>
            <p class="mt-2">If your domain uses our nameservers, these are added automatically. Elsewhere, copy them into your DNS provider.</p>
            <div class="relative mt-5 overflow-x-auto rounded-[var(--radius-panel)] border border-line">
                <table class="w-full min-w-[560px] text-left text-sm">
                    <thead class="bg-ice text-ink-soft">
                        <tr><th scope="col" class="px-4 py-3 font-semibold">Type</th><th scope="col" class="px-4 py-3 font-semibold">Host</th><th scope="col" class="px-4 py-3 font-semibold">Value</th><th scope="col" class="px-4 py-3 font-semibold">Priority</th></tr>
                    </thead>
                    <tbody class="divide-y divide-line font-mono text-[0.8125rem] text-ink">
                        @foreach ($copy['dns'] as [$type, $host, $value, $prio])
                            <tr><td class="px-4 py-3 font-semibold">{{ $type }}</td><td class="px-4 py-3">{{ $host }}</td><td class="break-all px-4 py-3">{{ $value }}</td><td class="px-4 py-3">{{ $prio }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-sm">Your exact DKIM key is shown in the client area after setup.</p>
        </div>
    </div>
</section>

<x-product.why-us set="email" class="border-t border-line-sky" />

<x-product.use-cases :items="$copy['use_cases'] ?? []" title="Who uses business email" />

<x-product.compare group="email" :rows="$copy['compare']" />

<x-product.cross-sell :items="['domains', 'shared', 'workspace']" class="border-t border-line-sky" />
<x-product.faq-section :items="$copy['faq']" title="Business email questions" />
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
