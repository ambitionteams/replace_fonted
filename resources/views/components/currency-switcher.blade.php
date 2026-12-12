@props(['align' => 'right'])
@php
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $current = $pricing->currency();
    $currencies = $pricing->currencies();
@endphp
{{-- Currency dropdown: the active currency on the button, one option per active currency (INR, USD, EUR, ...) in the list.
     <details> opens without JS; currency.js switches prices in place, updates the label and closes the list. --}}
<details {{ $attributes->class('currency-menu relative') }} data-currency-menu>
    <summary class="flex h-9.5 cursor-pointer list-none items-center gap-1.5 rounded-lg border border-line-strong bg-paper px-3 text-sm font-semibold text-ink shadow-xs transition-colors hover:border-cobalt/60 hover:bg-cobalt-tint/50 hover:text-cobalt [&::-webkit-details-marker]:hidden"
             aria-label="Currency: {{ $currencies[$current]['name'] ?? $current }}">
        <span data-currency-label>{{ ($currencies[$current]['symbol'] ?? '').' '.$current }}</span>
        <x-icon.chevron class="currency-chevron size-4 text-ink-soft transition-transform" />
    </summary>
    <div @class(['absolute top-full z-50 mt-2 grid w-52 gap-0.5 rounded-xl border border-line-sky bg-paper p-1.5 shadow-[var(--shadow-mock)]', $align === 'left' ? 'left-0' : 'right-0']) role="radiogroup" aria-label="Currency">
        @foreach ($currencies as $code => $c)
            <a href="{{ route('currency.switch', $code) }}"
               role="radio"
               aria-checked="{{ $code === $current ? 'true' : 'false' }}"
               aria-label="{{ $c['name'] }} ({{ $code }})"
               tabindex="{{ $code === $current ? '0' : '-1' }}"
               data-currency-option="{{ $code }}"
               data-currency-symbol="{{ $c['symbol'] }}"
               class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm text-ink transition-colors hover:bg-cloud hover:text-cobalt aria-checked:bg-cobalt-tint aria-checked:text-cobalt">
                <span class="grid size-7 shrink-0 place-items-center rounded-md bg-cloud font-bold group-aria-checked:bg-paper">{{ $c['symbol'] }}</span>
                <span class="min-w-0 flex-1"><span class="block font-semibold">{{ $code }}</span><span class="block text-xs text-ink-soft">{{ $c['name'] }}</span></span>
                <x-lucide name="check" class="size-4 shrink-0 opacity-0 group-aria-checked:opacity-100" />
            </a>
        @endforeach
    </div>
</details>
