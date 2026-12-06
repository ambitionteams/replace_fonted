@props([
    'id' => 'domain-search',
    'value' => '',
    'autorun' => false,
    'onDark' => false,
])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $chips = array_filter(config('ambition.domains.hero_tlds'), fn ($t) => $pricing->tld($t));
@endphp
<div {{ $attributes }} data-cart-endpoint="{{ route('cart.add') }}">
    <form action="{{ route('domains.index') }}" method="GET" role="search"
          data-domain-search data-endpoint="{{ route('domains.check') }}" data-results="{{ $id }}-results" @if ($autorun) data-autorun @endif>
        <label for="{{ $id }}-input" class="sr-only">Search for a domain name</label>
        <div class="flex rounded-[calc(var(--radius-panel)+4px)] border border-line bg-paper p-1.5 shadow-[var(--shadow-lift)] focus-within:border-cobalt">
            <input id="{{ $id }}-input" name="domain" type="text" value="{{ $value }}" autocomplete="off" autocapitalize="none" spellcheck="false"
                   placeholder="Find your domain name"
                   class="min-w-0 flex-1 bg-transparent px-4 py-3 text-lg text-ink placeholder:text-ink-soft/70 focus:outline-none">
            <button type="submit" class="btn-primary px-6">Search</button>
        </div>
        @if ($chips)
            <div class="mt-4 flex flex-wrap items-center gap-2 text-sm">
                @foreach ($chips as $tld)
                    <button type="button" data-tld-chip="{{ $tld }}" @class([
                        'rounded-full border px-3 py-1.5 font-medium transition-colors',
                        'border-line-dark text-mute hover:border-cobalt-bright hover:text-paper' => $onDark,
                        'border-line text-ink-soft hover:border-cobalt hover:text-cobalt' => ! $onDark,
                    ])>
                        <span @class(['font-bold', 'text-paper' => $onDark, 'text-ink' => ! $onDark])>.{{ $tld }}</span>
                        <x-tld-price :tld="$tld" />
                    </button>
                @endforeach
            </div>
        @endif
    </form>
    <div id="{{ $id }}-results" class="mt-4 overflow-hidden rounded-[var(--radius-panel)] border border-line bg-paper text-left shadow-[var(--shadow-card)]" aria-live="polite" hidden></div>
</div>
