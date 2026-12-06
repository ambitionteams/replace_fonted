{{--
    Live TLD price ticker. Prices come from PricingService and follow the currency switcher.
    Each item is a button that fills the domain search named by `for` and runs it (resources/js/ui.js).
    Scrolls continuously; pauses on hover/focus; static and swipeable under prefers-reduced-motion.
--}}
@props(['for' => 'hero-domain', 'tlds' => config('ambition.home.ticker_tlds')])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $tlds = array_values(array_filter($tlds, fn ($t) => $pricing->tld($t)));
@endphp
@if ($tlds)
<div {{ $attributes->class('relative overflow-hidden border-y border-line-sky bg-paper/80 backdrop-blur') }} data-ticker="{{ $for }}" aria-label="Domain prices per year">
    <div class="pointer-events-none absolute inset-y-0 left-0 z-10 w-16 bg-gradient-to-r from-paper to-transparent"></div>
    <div class="pointer-events-none absolute inset-y-0 right-0 z-10 w-16 bg-gradient-to-l from-paper to-transparent"></div>
    <div class="ticker-track flex w-max">
        @foreach ([false, true] as $copy)
            <ul class="flex shrink-0 items-center" @if ($copy) aria-hidden="true" @endif>
                @foreach ($tlds as $tld)
                    @php $entry = $pricing->tld($tld); @endphp
                    <li>
                        <button type="button" data-ticker-tld="{{ $tld }}" @if ($copy) tabindex="-1" @endif
                                class="group flex items-center gap-2.5 whitespace-nowrap px-5 py-3 text-sm text-ink-soft transition-colors hover:text-cobalt">
                            <span class="font-display text-base font-bold text-ink group-hover:text-cobalt">.{{ $tld }}</span>
                            <x-tld-price :tld="$tld" class="font-semibold text-ink" /><span>/yr</span>
                            @if (($entry['category'] ?? null) === 'india')
                                <span class="pill-good px-1.5 text-[0.75rem]">India</span>
                            @endif
                            <span class="ml-3 h-4 w-px bg-line-sky" aria-hidden="true"></span>
                        </button>
                    </li>
                @endforeach
            </ul>
        @endforeach
    </div>
</div>
@endif
