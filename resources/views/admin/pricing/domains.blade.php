@extends('layouts.admin', ['title' => 'Domain pricing'])

@php
    $fmt = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $defaultCurrency = $currencies->firstWhere('is_default', true)?->code ?? 'INR';
@endphp

@section('admin')
<x-ui.page-header icon="globe" tone="rose" title="Domain pricing" :breadcrumb="[['Products & pricing', route('admin.pricing')], ['Domain pricing']]" description="Register, renew and transfer prices for every extension, and the exchange rates used where a price is left empty." />

@include('admin.pricing.nav')

<form method="POST" action="{{ route('admin.pricing.tlds') }}" id="tlds" class="card scroll-mt-32 overflow-hidden" novalidate>
    @csrf
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-sky px-6 py-4">
        <div>
            <h2 class="font-display text-lg font-semibold text-ink">Domain extensions</h2>
            <p class="text-sm">Per year, before tax. Type only the {{ $defaultCurrency }} prices: the grey {{ $currencies->where('is_default', false)->pluck('code')->implode(' and ') }} figures fill in by themselves from the exchange rate, here and on the site. Type in a grey box only to fix a different price. Empty renew or transfer copies the register price. Buying for 2 or 3 years costs the register price for each year.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($currencies->count() > 1)<x-ui.button type="button" variant="outline" icon="refresh-cw" data-auto-clear>Make all {{ $currencies->where('is_default', false)->pluck('code')->implode(' / ') }} automatic</x-ui.button>@endif
            <x-ui.button variant="primary" icon="check">Save domain prices</x-ui.button>
        </div>
    </div>
    <p class="px-6 pt-4 text-sm">Manual or automatic buying and the registrar of each extension are set under <a href="{{ route('admin.registrars') }}#buying" class="font-semibold text-cobalt hover:underline">Registrars: How each extension is bought</a>.</p>
    <div class="m-6 mt-4 max-h-[36rem] overflow-auto rounded-lg border border-line-sky" role="region" aria-label="Domain prices" tabindex="0">
        <table class="ui-table min-w-[56rem]" data-sticky>
            <caption class="sr-only">Domain prices</caption>
            <thead>
                <tr>
                    <th scope="col">TLD</th><th scope="col">Active</th><th scope="col">Featured</th>
                    @foreach ($currencies as $currency)<th scope="col">{{ $currency->code }} register / renew / transfer</th>@endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($tlds as $tld)
                    <tr>
                        <th scope="row" class="sticky left-0 z-[5] bg-paper text-sm font-semibold text-ink">.{{ $tld->tld }}</th>
                        <td><input type="checkbox" name="tlds[{{ $tld->id }}][is_active]" value="1" class="ui-checkbox" @checked($tld->is_active) aria-label=".{{ $tld->tld }} active"></td>
                        <td><input type="checkbox" name="tlds[{{ $tld->id }}][is_featured]" value="1" class="ui-checkbox" @checked($tld->is_featured) aria-label=".{{ $tld->tld }} featured"></td>
                        @foreach ($currencies as $currency)
                            @php $row = $tld->prices->firstWhere('currency_code', $currency->code); $n = "tlds[{$tld->id}][prices][{$currency->code}]"; @endphp
                            <td>
                                <div class="flex gap-1.5">
                                    @foreach (['register', 'renew', 'transfer'] as $action)
                                        @php $main = "tld-{$tld->id}-{$defaultCurrency}-{$action}"; @endphp
                                        @if ($currency->is_default)
                                            <input id="{{ $main }}" name="{{ $n }}[{{ $action }}]" value="{{ $row ? $fmt($row->{$action}) : '' }}" inputmode="decimal" @if ($action !== 'register') placeholder="same" @endif class="h-8 w-20 rounded-md border border-input bg-paper px-2 text-right text-sm tabular-nums text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] placeholder:text-ink-soft/60 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25" aria-label=".{{ $tld->tld }} {{ $currency->code }} {{ $action }}">
                                        @else
                                            <input name="{{ $n }}[{{ $action }}]" value="{{ $row ? $fmt($row->{$action}) : '' }}" inputmode="decimal" data-auto-from="{{ $main }}" @if ($action !== 'register') data-auto-fallback="tld-{{ $tld->id }}-{{ $defaultCurrency }}-register" @endif data-rate="{{ (float) $currency->exchange_rate }}" class="h-8 w-20 rounded-md border border-input bg-ice/70 px-2 text-right text-sm tabular-nums text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] placeholder:italic placeholder:text-ink-soft focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25" aria-label=".{{ $tld->tld }} {{ $currency->code }} {{ $action }} (empty = converted from {{ $defaultCurrency }})">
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
        <p class="mt-1 text-sm">Every grey (automatic) price for domains and hosting is converted with these rates. 1 {{ $defaultCurrency }} equals:</p>
        <div class="mt-4 flex flex-wrap items-end gap-3">
            @foreach ($currencies->where('is_default', false) as $currency)
                <x-form.field class="w-40" :name="'rates['.$currency->code.']'" :id="'rate-'.$currency->code" :label="$currency->code" :value="rtrim(rtrim((string) $currency->exchange_rate, '0'), '.')" inputmode="decimal" required />
            @endforeach
            <x-ui.button variant="outline" icon="check">Save rates</x-ui.button>
        </div>
    </form>
</div>
@endsection
