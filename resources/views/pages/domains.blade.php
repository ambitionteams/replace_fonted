@extends('layouts.app', [
    'title' => 'Domain Names: Register .in, .com, .co.in',
    'description' => 'Search and register .in, .com, .co.in and 20+ domain extensions. Transparent registration, renewal and transfer prices.',
])

@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $categories = config('ambition.domains.categories');
@endphp

@section('content')
<x-page-hero title="Find the domain your business deserves." intro="Search .in, .com, .co.in and 20+ more extensions. Renewal prices are shown up front, so there are no surprises in year two.">
    <x-domain-search id="domains-page" :value="request('domain', '')" :autorun="filled(request('domain'))" class="mt-9 max-w-2xl" />
    <x-slot:aside>
        {{-- Example of what a search returns: live status pills, register and renewal price from PricingService. --}}
        <figure class="rounded-[calc(var(--radius-panel)+6px)] border border-line-sky bg-paper/60 p-2 shadow-[var(--shadow-mock)] backdrop-blur" aria-label="Example search results">
            <div class="overflow-hidden rounded-[var(--radius-panel)] bg-paper">
                <div class="flex items-center gap-2 border-b border-line bg-ice px-4 py-3 text-sm text-ink-soft"><x-lucide name="search" class="size-4 text-cobalt" />Results for <span class="font-semibold text-ink">mybrand</span></div>
                <ul class="divide-y divide-line">
                    @foreach ([['in', 'available'], ['co.in', 'available'], ['com', 'registered'], ['store', 'available']] as [$tld, $status])
                        @if ($pricing->tld($tld))
                            <li class="flex items-center gap-3 px-4 py-3.5">
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-display text-lg font-semibold text-ink">mybrand.{{ $tld }}</span>
                                    @if ($status === 'available')
                                        <span class="mt-0.5 inline-flex items-center gap-1.5 rounded-md bg-emerald-tint px-2 py-0.5 text-xs font-bold text-emerald-strong"><span class="size-1.5 rounded-full bg-emerald" aria-hidden="true"></span>Available</span>
                                    @else
                                        <span class="mt-0.5 inline-flex items-center gap-1.5 rounded-md bg-ice px-2 py-0.5 text-xs font-bold text-ink-soft"><span class="size-1.5 rounded-full bg-ink-soft/50" aria-hidden="true"></span>Taken</span>
                                    @endif
                                </span>
                                @if ($status === 'available')
                                    <span class="text-right text-sm"><x-tld-price :tld="$tld" class="font-bold text-ink" /><span class="text-ink-soft">/yr</span><span class="block text-xs text-ink-soft">Renews at <x-tld-price :tld="$tld" action="renew" /></span></span>
                                    <span class="grid size-9 place-items-center rounded-lg bg-cobalt text-paper" aria-hidden="true"><x-lucide name="shopping-cart" class="size-4" /></span>
                                @else
                                    <span class="text-sm text-ink-soft">Try another</span>
                                @endif
                            </li>
                        @endif
                    @endforeach
                </ul>
                <p class="border-t border-line px-4 py-2.5 text-xs text-ink-soft">Example results. Search above for live availability.</p>
            </div>
        </figure>
    </x-slot:aside>
</x-page-hero>
<x-tld-ticker for="domains-page" />

<section class="border-b border-line bg-paper py-16" aria-label="Included with every domain">
    <ul class="mx-auto grid max-w-7xl gap-x-8 gap-y-8 px-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ([
            ['network', 'Free DNS management', 'A, CNAME, MX, TXT and SRV records, edited from your dashboard.'],
            ['lock', 'Transfer lock', 'Your domain stays locked against unauthorised transfers until you unlock it.'],
            ['refresh-cw', 'Auto-renew with reminders', 'Renewal reminders by email before expiry, so you never lose your name.'],
            ['forward', 'Email forwarding', 'Forward hello@yourbrand.in to the inbox you already use.'],
            ['badge-indian-rupee', 'Renewal price up front', 'The renewal rate is shown next to every price. No surprise in year two.'],
            ['arrow-right-left', 'Easy transfers in', 'Bring domains from another registrar and add a year to each.'],
        ] as [$icon, $t, $d])
            <li class="flex gap-4">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>
                <span><span class="block font-semibold text-ink">{{ $t }}</span><span class="block text-[0.9375rem]">{{ $d }}</span></span>
            </li>
        @endforeach
    </ul>
</section>

<section id="pricing" class="scroll-mt-20 mx-auto max-w-7xl px-4 py-20">
    <div class="flex flex-wrap items-end justify-between gap-6">
        <div>
            <h2 class="text-4xl font-bold">Domain pricing</h2>
            <p class="mt-3 text-lg">Prices per year. <x-tax-note /></p>
        </div>
        <label class="block w-full max-w-xs">
            <span class="sr-only">Filter extensions</span>
            <input type="search" placeholder="Filter, e.g. .in" data-tld-filter
                   class="w-full rounded-[var(--radius-control)] border border-line bg-paper px-4 py-2.5 text-ink placeholder:text-ink-soft/70 focus:border-cobalt focus:outline-none">
        </label>
    </div>

    <div class="mt-6 flex flex-wrap gap-2" role="group" aria-label="Filter by category">
        <button type="button" data-tld-category="" aria-pressed="true" class="rounded-full border border-line px-4 py-1.5 text-sm font-semibold text-ink-soft aria-pressed:border-cobalt aria-pressed:bg-cobalt aria-pressed:text-paper">All</button>
        @foreach ($categories as $key => $label)
            <button type="button" data-tld-category="{{ $key }}" aria-pressed="false" class="rounded-full border border-line px-4 py-1.5 text-sm font-semibold text-ink-soft aria-pressed:border-cobalt aria-pressed:bg-cobalt aria-pressed:text-paper">{{ $label }}</button>
        @endforeach
    </div>

    <div class="relative mt-6 overflow-x-auto rounded-[var(--radius-panel)] border border-line">
        <table class="w-full min-w-[640px] text-left">
            <thead class="bg-ice text-sm">
                <tr>
                    <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Extension</th>
                    <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Register</th>
                    <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Renew</th>
                    <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Transfer</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($tlds as $t)
                    <tr data-tld-row="{{ $t['tld'] }}" data-category="{{ $t['category'] }}">
                        <th scope="row" class="px-5 py-3.5">
                            <span class="font-display text-lg font-semibold text-ink">.{{ $t['tld'] }}</span>
                            @if ($t['promo'])<span class="badge-save ml-2 text-xs">Offer</span>@endif
                            @if ($t['min_years'] > 1)<span class="ml-2 text-xs text-ink-soft">{{ $t['min_years'] }}-year minimum</span>@endif
                        </th>
                        <td class="px-5 py-3.5 font-semibold text-ink"><x-tld-price :tld="$t['tld']" /></td>
                        <td class="px-5 py-3.5 text-ink-soft"><x-tld-price :tld="$t['tld']" action="renew" /></td>
                        <td class="px-5 py-3.5 text-ink-soft"><x-tld-price :tld="$t['tld']" action="transfer" /></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p data-tld-empty class="px-5 py-6 text-ink-soft" hidden>No extensions match that filter. Clear it to see all {{ count($tlds) }}.</p>
    </div>
</section>

<x-product.why-us set="domains" class="border-t border-line-sky" />

<section class="border-y border-line-sky bg-cloud py-20" aria-labelledby="guide-title">
    <div class="mx-auto max-w-7xl px-4">
        <h2 id="guide-title" class="text-3xl font-bold md:text-4xl">Pick the right extension</h2>
        <p class="mt-3 max-w-2xl text-lg">The ending of your domain tells visitors who you are and where you work. Here is how the popular ones compare.</p>
        <ul class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach (config('ambition.domain_guide') as $tld => $text)
                @if ($pricing->tld($tld))
                    <li class="flex flex-col rounded-[var(--radius-panel)] border border-line-sky bg-paper p-6">
                        <p class="font-display text-3xl font-bold text-cobalt">.{{ $tld }}</p>
                        <p class="mt-3 flex-1">{{ $text }}</p>
                        <p class="mt-5 flex flex-wrap items-baseline justify-between gap-2 border-t border-line pt-4 text-sm text-ink-soft">
                            <span><x-tld-price :tld="$tld" class="font-display text-xl font-bold text-ink" />/yr</span>
                            <span>Renews at <x-tld-price :tld="$tld" action="renew" class="font-semibold text-ink-strong" /></span>
                        </p>
                    </li>
                @endif
            @endforeach
        </ul>
    </div>
</section>

<x-product.cross-sell :items="['shared', 'wordpress', 'email', 'transfer']" title="Put your domain to work" intro="A domain is the start. Add hosting and email on the same account and one GST invoice." />

<x-product.faq-section :items="config('ambition.domain_faq')" title="Domain name questions" />

<script>
    (() => {
        const rows = [...document.querySelectorAll('[data-tld-row]')];
        const input = document.querySelector('[data-tld-filter]');
        const buttons = [...document.querySelectorAll('[data-tld-category]')];
        const empty = document.querySelector('[data-tld-empty]');
        let category = '';
        const apply = () => {
            const q = input.value.trim().toLowerCase().replace(/^\./, '');
            let shown = 0;
            rows.forEach((r) => {
                const ok = (!category || r.dataset.category === category) && r.dataset.tldRow.includes(q);
                r.hidden = !ok;
                shown += ok;
            });
            empty.hidden = shown > 0;
        };
        input.addEventListener('input', apply);
        buttons.forEach((b) => b.addEventListener('click', () => {
            category = b.dataset.tldCategory;
            buttons.forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
            apply();
        }));
    })();
</script>
@endsection
