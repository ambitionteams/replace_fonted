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
<div {{ $attributes->class('relative overflow-hidden border-y border-line-dark bg-navy') }} data-ticker="{{ $for }}" aria-label="Domain prices per year">
    <div class="pointer-events-none absolute inset-y-0 left-0 z-10 w-16 bg-gradient-to-r from-navy to-transparent"></div>
    <div class="pointer-events-none absolute inset-y-0 right-0 z-10 w-16 bg-gradient-to-l from-navy to-transparent"></div>
    <div class="ticker-track flex w-max">
        @foreach ([false, true] as $copy)
            <ul class="flex shrink-0 items-center" @if ($copy) aria-hidden="true" @endif>
                @foreach ($tlds as $tld)
                    @php $entry = $pricing->tld($tld); @endphp
                    <li>
                        <button type="button" data-ticker-tld="{{ $tld }}" @if ($copy) tabindex="-1" @endif
                                class="group flex items-center gap-2.5 whitespace-nowrap px-5 py-3 text-sm text-mute transition-colors hover:text-paper">
                            <span class="font-display text-base font-bold text-paper group-hover:text-cobalt-bright">.{{ $tld }}</span>
                            <x-tld-price :tld="$tld" class="font-semibold text-paper" /><span>/yr</span>
                            @if (($entry['category'] ?? null) === 'india')
                                <span class="rounded bg-emerald-bright/15 px-1.5 py-0.5 text-[11px] font-bold text-emerald-bright">India</span>
                            @endif
                            <span class="ml-3 h-4 w-px bg-line-dark" aria-hidden="true"></span>
                        </button>
                    </li>
                @endforeach
            </ul>
        @endforeach
    </div>
</div>
@endif
