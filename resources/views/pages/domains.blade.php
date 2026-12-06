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
    <x-domain-search id="domains-page" on-dark :value="request('domain', '')" :autorun="filled(request('domain'))" class="mt-9 max-w-2xl" />
</x-page-hero>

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
