@extends('layouts.app', [
    'title' => 'Domain Names: Register .in, .com, .co.in',
    'description' => 'Search and register .in, .com, .co.in and 20+ domain extensions. Transparent registration, renewal and transfer prices.',
])

@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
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
            ['lock', 'Transfer lock', 'Your domain stays protected against unauthorised transfers. Our team unlocks it when you ask.'],
            ['refresh-cw', 'Renewal reminders', 'We email you 15, 7 and 1 day before expiry, so you never lose your name.'],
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

@include('pages.partials.domain-prices')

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

<x-product.cross-sell :items="['shared', 'wordpress', 'email', 'transfer']" title="Put your domain to work" intro="A domain is the start. Add hosting and email on the same account and one invoice." />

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
