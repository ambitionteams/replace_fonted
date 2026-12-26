{{-- Register / renew / transfer price of every extension: on /domains and on its own page /domains/pricing. Needs $tlds. --}}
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
            @foreach (config('ambition.domains.categories') as $key => $label)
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
