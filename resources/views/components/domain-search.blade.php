@props([
    'id' => 'domain-search',
    'value' => '',
    'autorun' => false,
    'glow' => false,   // animated gradient ring around the search bar (homepage hero)
    'center' => false, // centre the TLD chips under the bar (centred hero)
    'freeTlds' => [],  // endings a yearly plan in the cart gives free: results say "Free for the first year"
    'chips' => true,   // quick TLD chips under the bar (off where the page shows TLD cards instead)
])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $showChips = $chips;
    $chips = array_filter(config('ambition.domains.hero_tlds'), fn ($t) => $pricing->tld($t));
@endphp
<div {{ $attributes }} data-cart-endpoint="{{ route('cart.add') }}" data-transfer-url="{{ route('domains.transfer') }}" @if ($freeTlds) data-free-tlds="{{ implode(' ', $freeTlds) }}" @endif
     @if ($sales = \App\Support\Phone::whatsapp(config('ambition.contact.sales_whatsapp'), 'Hello Sales Team, I am looking for the domain')) data-sales-url="{{ $sales }}" @endif>
    <form action="{{ route('domains.index') }}" method="GET" role="search"
          data-domain-search data-endpoint="{{ route('domains.check') }}" data-results="{{ $id }}-results" @if ($autorun) data-autorun @endif>
        <label for="{{ $id }}-input" class="sr-only">Search for a domain name</label>
        <div @class(['flex items-center gap-1.5 rounded-2xl border border-line-sky bg-paper p-1.5 shadow-[var(--shadow-lift)] ring-indigo/15 transition-shadow focus-within:border-indigo focus-within:ring-4', 'ring-spin border-transparent' => $glow])>
            <x-lucide name="globe" class="ml-3 hidden size-5 shrink-0 text-ink-soft sm:block" />
            <input id="{{ $id }}-input" name="domain" type="text" value="{{ $value }}" autocomplete="off" autocapitalize="none" spellcheck="false"
                   placeholder="Find your domain name"
                   class="min-w-0 flex-1 bg-transparent px-3 py-3 text-lg text-ink placeholder:text-ink-soft/70 focus:outline-none sm:pl-1">
            <x-ui.button variant="primary" size="lg" icon="search" class="h-12 rounded-xl px-5 max-sm:px-4">Search</x-ui.button>
        </div>
        @if ($chips && $showChips)
            <div @class(["mt-4 flex flex-wrap items-center gap-2 text-sm", "justify-center" => $center])>
                @foreach ($chips as $tld)
                    <button type="button" data-tld-chip="{{ $tld }}" class="rounded-full border border-line-sky bg-paper/80 px-3 py-1.5 font-medium text-ink-soft shadow-xs transition-colors hover:border-cobalt hover:text-cobalt">
                        <span class="font-bold text-ink">.{{ $tld }}</span>
                        @if (in_array($tld, $freeTlds, true))<span class="font-semibold text-emerald-strong">free</span>@else<x-tld-price :tld="$tld" />@endif
                    </button>
                @endforeach
            </div>
        @endif
    </form>
    <div id="{{ $id }}-results" class="mt-4 overflow-hidden rounded-xl border border-line-sky bg-paper text-left shadow-[var(--shadow-card)]" aria-live="polite" hidden></div>
</div>
