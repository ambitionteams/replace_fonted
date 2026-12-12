@extends('layouts.app', [
    'title' => 'Domain Names: Register .in, .com, .co.in',
    'description' => 'Search and register .in, .com, .co.in and 20+ domain extensions. Transparent registration, renewal and transfer prices.',
])

@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $categories = config('ambition.domains.categories');
@endphp

@section('content')
<x-page-hero center title="Find the domain your business deserves." intro="Search .in, .com, .co.in and 20+ more extensions. Renewal prices are shown up front, so there are no surprises in year two.">
    <x-domain-search id="domains-page" glow center :chips="false" :value="request('domain', '')" :autorun="filled(request('domain'))" class="mx-auto mt-9 max-w-3xl text-left" />

    {{-- Popular extensions: one coloured card each, register + renewal price from PricingService. --}}
    @php $popular = array_slice($pricing->tlds(featuredOnly: true), 0, 6); $tldColours = ['var(--color-cobalt)', 'var(--color-violet)', 'var(--color-emerald-strong)', 'var(--color-rose)', 'var(--color-cyan)', 'var(--color-amber-strong)']; @endphp
    <ul class="mx-auto mt-10 grid max-w-4xl grid-cols-2 gap-3 text-left sm:grid-cols-3 lg:grid-cols-6" aria-label="Popular extensions">
        @foreach ($popular as $i => $tld)
            <li>
                <a href="#pricing" class="tile block bg-paper/90 p-3 backdrop-blur" style="--tile: {{ $tldColours[$i % 6] }}">
                    <span aria-hidden="true" class="absolute inset-x-0 top-0 h-1 bg-(--tile)"></span>
                    <span class="block font-display text-xl font-bold text-(--tile)">.{{ $tld['tld'] }}</span>
                    <span class="mt-1 block text-sm text-ink-soft"><x-tld-price :tld="$tld['tld']" class="font-bold text-ink" />/yr</span>
                    <span class="block text-xs text-ink-soft">Renews <x-tld-price :tld="$tld['tld']" action="renew" /></span>
                </a>
            </li>
        @endforeach
    </ul>
</x-page-hero>
<x-tld-ticker for="domains-page" />

<section class="border-b border-line-sky bg-paper py-16" aria-label="Included with every domain">
    <ul class="mx-auto grid max-w-7xl gap-4 px-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ([
            ['network', 'Free DNS management', 'A, CNAME, MX, TXT and SRV records, edited from your dashboard.'],
            ['lock', 'Transfer lock', 'Your domain stays locked against unauthorised transfers until you unlock it.'],
            ['refresh-cw', 'Auto-renew with reminders', 'Renewal reminders by email before expiry, so you never lose your name.'],
            ['forward', 'Email forwarding', 'Forward hello@yourbrand.in to the inbox you already use.'],
            ['badge-indian-rupee', 'Renewal price up front', 'The renewal rate is shown next to every price. No surprise in year two.'],
            ['arrow-right-left', 'Easy transfers in', 'Bring domains from another registrar and add a year to each.'],
        ] as [$icon, $t, $d])
            <li class="feature-tile tile tile-wash flex gap-4 p-5">
                <span class="tile-chip" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                <span><span class="block font-semibold text-ink">{{ $t }}</span><span class="block text-[0.9375rem]">{{ $d }}</span></span>
            </li>
        @endforeach
    </ul>
</section>

<section id="pricing" class="scroll-mt-20 border-b border-line-sky bg-cloud py-16 md:py-20" aria-labelledby="tld-pricing-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="tld-pricing-title" title="Domain pricing">
            <p class="mt-3 text-lg text-ink-soft">Prices per year. <x-tax-note /></p>
            <x-slot:actions>
                <div class="w-full sm:w-72">
                    <label for="tld-filter" class="sr-only">Filter extensions</label>
                    <x-ui.input id="tld-filter" type="search" icon="search" placeholder="Filter, e.g. .in" data-tld-filter />
                </div>
            </x-slot:actions>
        </x-section-heading>

        <div class="mt-8 flex flex-wrap gap-2" role="group" aria-label="Filter by category">
            <button type="button" data-tld-category="" aria-pressed="true" class="zone-chip">All</button>
            @foreach ($categories as $key => $label)
                <button type="button" data-tld-category="{{ $key }}" aria-pressed="false" class="zone-chip">{{ $label }}</button>
            @endforeach
        </div>

        <div class="relative mt-6 max-h-[40rem] overflow-auto rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-card)]" role="region" aria-label="Domain prices per extension" tabindex="0">
            <table class="w-full min-w-[640px] text-left">
                <thead class="sticky top-0 z-10 border-b border-line bg-ice/95 text-xs backdrop-blur">
                    <tr>
                        <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Extension</th>
                        <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Register</th>
                        <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Renew</th>
                        <th scope="col" class="px-5 py-3 font-semibold text-ink-soft">Transfer</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tlds as $t)
                        <tr data-tld-row="{{ $t['tld'] }}" data-category="{{ $t['category'] }}" class="border-b border-line transition-colors last:border-0 hover:bg-ice/60">
                            <th scope="row" class="px-5 py-3.5">
                                <span class="font-display text-lg font-semibold text-ink">.{{ $t['tld'] }}</span>
                                @if ($t['promo'])<x-ui.badge variant="success" class="ml-2 align-middle">Offer</x-ui.badge>@endif
                                @if ($t['min_years'] > 1)<span class="ml-2 text-xs font-normal text-ink-soft">{{ $t['min_years'] }}-year minimum</span>@endif
                            </th>
                            <td class="px-5 py-3.5 font-semibold text-ink"><x-tld-price :tld="$t['tld']" /></td>
                            <td class="px-5 py-3.5 text-ink-soft"><x-tld-price :tld="$t['tld']" action="renew" /></td>
                            <td class="px-5 py-3.5 text-ink-soft"><x-tld-price :tld="$t['tld']" action="transfer" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div data-tld-empty hidden><x-ui.empty-state icon="search-x" title="No extensions match that filter" :description="'Clear it to see all '.count($tlds).'.'" class="m-4 border-0" /></div>
        </div>
    </div>
</section>

<x-product.why-us set="domains" />

<section class="border-y border-line-sky bg-cloud py-16 md:py-20" aria-labelledby="guide-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="guide-title" title="Pick the right extension" intro="The ending of your domain tells visitors who you are and where you work. Here is how the popular ones compare." />
        <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach (config('ambition.domain_guide') as $tld => $text)
                @if ($pricing->tld($tld))
                    <li class="feature-tile tile tile-wash flex flex-col p-5">
                        <span aria-hidden="true" class="absolute inset-x-0 top-0 h-1 bg-(--tile)"></span>
                        <p class="font-display text-3xl font-bold tracking-tight text-(--tile)">.{{ $tld }}</p>
                        <p class="mt-3 flex-1 text-[0.9375rem] leading-relaxed">{{ $text }}</p>
                        <p class="mt-5 flex flex-wrap items-baseline justify-between gap-2 border-t border-line-sky pt-4 text-sm text-ink-soft">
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

<x-cta-band copy="domains" primary-href="#domains-page-input" primary-icon="search" :secondary-href="route('offers')" secondary-icon="tag" />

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
