@extends('layouts.admin', ['title' => 'Domain pricing'])

@php
    $fmt = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    // After a refused save the page shows what was typed, not what is stored.
    $typed = is_array(old('tlds'));
    $defaultCurrency = $currencies->firstWhere('is_default', true)?->code ?? 'INR';
@endphp

@section('admin')
<x-ui.page-header icon="globe" tone="rose" title="Domain pricing" :breadcrumb="[['Products & pricing', route('admin.pricing')], ['Domain pricing']]" description="Register, renew and transfer prices for every extension, and the exchange rates used where a price is left empty." />

@include('admin.pricing.nav')

@if ($errors->any())
    <x-ui.alert variant="destructive" title="Nothing was saved. Please correct this and save again:" class="mb-6">
        <ul class="list-disc pl-5">@foreach (array_slice(array_unique($errors->all()), 0, 12) as $message)<li>{{ $message }}</li>@endforeach</ul>
    </x-ui.alert>
@endif

<form method="POST" action="{{ route('admin.pricing.tlds') }}" id="tlds" class="card scroll-mt-32 overflow-hidden" novalidate>
    @csrf
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-sky px-6 py-4">
        <div>
            <h2 class="font-display text-lg font-semibold text-ink">Domain extensions</h2>
            <p class="text-sm">Per year, before tax. Type only the {{ $defaultCurrency }} prices: the grey {{ $currencies->where('is_default', false)->pluck('code')->implode(' and ') }} figures fill in by themselves from the exchange rate, here and on the site. Type in a grey box only to fix a different price. Empty renew or transfer copies the register price. Buying for 2 or 3 years costs the register price for each year.</p>
            <p class="mt-1 text-sm"><span class="font-semibold text-ink">Years sold:</span> tick the terms a new registration can be bought for. The site still shows the 1-year price; the cart adds the shortest ticked term (tick only 2, 3 and 5 and a client buys at least 2 years). Transfers always add 1 year.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($currencies->count() > 1)<x-ui.button type="button" variant="outline" icon="refresh-cw" data-auto-clear>Make all {{ $currencies->where('is_default', false)->pluck('code')->implode(' / ') }} automatic</x-ui.button>@endif
            <x-ui.button variant="primary" icon="check">Save domain prices</x-ui.button>
        </div>
    </div>
    <p class="px-6 pt-4 text-sm">Manual or automatic buying and the registrar of each extension are set under @can('registrars.view')<a href="{{ route('admin.registrars') }}#buying" class="font-semibold text-cobalt hover:underline">Registrars: How each extension is bought</a>@else<span class="font-semibold text-ink">Registrars: How each extension is bought</span>@endcan.</p>
    <div class="m-6 mt-4 max-h-[36rem] overflow-auto rounded-lg border border-line-sky" role="region" aria-label="Domain prices" tabindex="0">
        <table class="ui-table min-w-[72rem]" data-sticky>
            <caption class="sr-only">Domain prices</caption>
            <thead>
                <tr>
                    <th scope="col">TLD</th><th scope="col">Active</th><th scope="col">Featured</th><th scope="col">Years sold</th>
                    @foreach ($currencies as $currency)<th scope="col">{{ $currency->code }} register / renew / transfer</th>@endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($tlds as $tld)
                    <tr>
                        <th scope="row" class="sticky left-0 z-[5] bg-paper text-sm font-semibold text-ink">.{{ $tld->tld }}</th>
                        <td><input type="checkbox" name="tlds[{{ $tld->id }}][is_active]" value="1" class="ui-checkbox" @checked($typed ? old("tlds.{$tld->id}.is_active") : $tld->is_active) aria-label=".{{ $tld->tld }} active"></td>
                        <td><input type="checkbox" name="tlds[{{ $tld->id }}][is_featured]" value="1" class="ui-checkbox" @checked($typed ? old("tlds.{$tld->id}.is_featured") : $tld->is_featured) aria-label=".{{ $tld->tld }} featured"></td>
                        <td>
                            @php $sold = old("tlds.{$tld->id}.years", $tld->saleYears()); @endphp
                            <fieldset class="flex gap-1" data-sale-years>
                                <legend class="sr-only">.{{ $tld->tld }} can be bought for</legend>
                                <input type="hidden" name="tlds[{{ $tld->id }}][years_shown]" value="1">
                                @foreach (\App\Models\DomainTld::YEAR_CHOICES as $y)
                                    <label class="relative cursor-pointer" title="{{ $y }} {{ \Illuminate\Support\Str::plural('year', $y) }}">
                                        <input type="checkbox" name="tlds[{{ $tld->id }}][years][]" value="{{ $y }}" class="peer sr-only" @checked(in_array($y, array_map('intval', (array) $sold), true))>
                                        <span class="grid h-8 min-w-8 place-items-center rounded-md border border-line-strong bg-paper px-1.5 text-xs font-semibold text-ink-soft shadow-xs transition-colors hover:border-cobalt/60 peer-checked:border-cobalt peer-checked:bg-cobalt peer-checked:text-paper peer-focus-visible:ring-[3px] peer-focus-visible:ring-ring/25">{{ $y }}<span class="sr-only"> {{ \Illuminate\Support\Str::plural('year', $y) }}</span></span>
                                    </label>
                                @endforeach
                            </fieldset>
                            @error("tlds.{$tld->id}.years")<p class="field-error mt-1 whitespace-nowrap">{{ $message }}</p>@enderror
                        </td>
                        @foreach ($currencies as $currency)
                            @php $row = $tld->prices->firstWhere('currency_code', $currency->code); $n = "tlds[{$tld->id}][prices][{$currency->code}]"; @endphp
                            <td>
                                <div class="flex gap-1.5">
                                    @foreach (['register', 'renew', 'transfer'] as $action)
                                        @php
                                            $main = "tld-{$tld->id}-{$defaultCurrency}-{$action}";
                                            $key = "tlds.{$tld->id}.prices.{$currency->code}.{$action}";
                                            $shown = $typed ? old($key) : ($row ? $fmt($row->{$action}) : '');
                                            $wrong = $errors->has($key);
                                        @endphp
                                        @if ($currency->is_default)
                                            <input id="{{ $main }}" name="{{ $n }}[{{ $action }}]" value="{{ $shown }}" @if ($wrong) aria-invalid="true" style="border-color: var(--color-danger)" @endif inputmode="decimal" @if ($action !== 'register') placeholder="same" @endif class="h-8 w-20 rounded-md border border-input bg-paper px-2 text-right text-sm tabular-nums text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] placeholder:text-ink-soft/60 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25" aria-label=".{{ $tld->tld }} {{ $currency->code }} {{ $action }}">
                                        @else
                                            <input name="{{ $n }}[{{ $action }}]" value="{{ $shown }}" @if ($wrong) aria-invalid="true" style="border-color: var(--color-danger)" @endif inputmode="decimal" data-auto-from="{{ $main }}" @if ($action !== 'register') data-auto-fallback="tld-{{ $tld->id }}-{{ $defaultCurrency }}-register" @endif data-rate="{{ (float) $currency->exchange_rate }}" class="h-8 w-20 rounded-md border border-input bg-ice/70 px-2 text-right text-sm tabular-nums text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] placeholder:italic placeholder:text-ink-soft focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25" aria-label=".{{ $tld->tld }} {{ $currency->code }} {{ $action }} (empty = converted from {{ $defaultCurrency }})">
                                        @endif
                                    @endforeach
                                </div>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</form>

<div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
    <form method="POST" action="{{ route('admin.pricing.tlds.add') }}" class="card min-w-0 p-6" novalidate>
        @csrf
        <h2 class="font-display text-lg font-semibold text-ink">Add an extension</h2>
        <div class="mt-4 flex flex-wrap items-end gap-3">
            <x-form.field class="w-40" name="tld" label="Extension" placeholder=".store" bag="tld" required />
            <div>
                <label for="tld-cat" class="mb-2 block text-sm font-semibold text-ink">Category</label>
                <select id="tld-cat" name="category" class="h-9.5 w-full min-w-0 cursor-pointer rounded-lg border border-input bg-paper px-2.5 text-sm text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25">
                    @foreach (['popular' => 'Popular', 'india' => 'India', 'tech' => 'Tech', 'new' => 'New'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            <x-ui.button variant="outline" icon="plus">Add</x-ui.button>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.pricing.currencies') }}" id="currencies" class="card min-w-0 scroll-mt-32 p-6" novalidate>
        @csrf
        <h2 class="font-display text-lg font-semibold text-ink">Exchange rates</h2>
        <p class="mt-1 text-sm">Every grey (automatic) price for domains and hosting is converted with these rates, and so are USDT payments. Type how many {{ $defaultCurrency }} one dollar or euro costs today.</p>
        <div class="mt-4 flex flex-wrap items-end gap-3">
            @foreach ($currencies->where('is_default', false) as $currency)
                <x-form.field class="w-40" :name="'rates['.$currency->code.']'" :id="'rate-'.$currency->code" :label="'1 '.$currency->code.' in '.$defaultCurrency" :value="number_format(1 / max(0.00000001, (float) $currency->exchange_rate), 2, '.', '')" inputmode="decimal" required />
            @endforeach
            <x-ui.button variant="outline" icon="check">Save rates</x-ui.button>
        </div>
    </form>
</div>
@endsection
