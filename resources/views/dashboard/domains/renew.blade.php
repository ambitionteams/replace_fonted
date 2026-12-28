@extends('layouts.client', ['title' => 'Renew '.$domain->name])

@php
    $selected = (int) old('years', $openYears ?: 1);
    $expired = $domain->expires_at?->isPast();
@endphp

@section('client')
<x-ui.page-header :title="'Renew '.$domain->name" icon="refresh-cw" tone="emerald-strong" class="[&_h1]:break-all"
    :breadcrumb="[['My domains', route('dashboard.domains')], [$domain->name, route('dashboard.domains.show', $domain)], ['Renew']]"
    description="Choose how many years to add. The new expiry date and price are shown before you pay." />

@if (! $renewal['open'])
    <x-ui.alert variant="warning" icon="calendar-x" title="Renewal is not open for this domain" data-renewal-closed>
        {{ $renewal['reason'] }}
        <x-slot:actions>
            <x-ui.button size="sm" variant="outline" icon="life-buoy" :href="route('dashboard.tickets.create')">Get help</x-ui.button>
            <x-ui.button size="sm" variant="ghost" :href="route('dashboard.domains.show', $domain)">Back to {{ $domain->name }}</x-ui.button>
        </x-slot:actions>
    </x-ui.alert>
@else
    @if ($openInvoice)
        <x-ui.alert variant="info" icon="receipt-indian-rupee" class="mb-6" :title="'Invoice '.$openInvoice->displayNumber().' is waiting for payment'">
            It renews {{ $domain->name }} for {{ $openYears ?: 1 }} {{ str('year')->plural($openYears ?: 1) }}. Pay it, or choose another length below to replace it.
            <x-slot:actions><x-ui.button size="sm" variant="outline" :href="route('dashboard.invoices.show', $openInvoice)">View and pay</x-ui.button></x-slot:actions>
        </x-ui.alert>
    @endif

    <form method="POST" action="{{ route('dashboard.domains.renew', $domain) }}" class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]" novalidate>
        @csrf
        <x-ui.card as="section" aria-labelledby="h-years">
            <x-ui.card.header>
                <x-ui.card.title id="h-years">How long?</x-ui.card.title>
                <x-ui.card.description>You can add up to {{ $renewal['max_years'] }} {{ str('year')->plural($renewal['max_years']) }} now. The years are added to the current expiry date, so renewing early loses nothing.</x-ui.card.description>
            </x-ui.card.header>
            <x-ui.card.content>
                @error('years')<p class="mb-3 text-sm font-semibold text-danger" role="alert">{{ $message }}</p>@enderror
                <fieldset>
                    <legend class="sr-only">Renewal length</legend>
                    <div class="grid gap-2.5">
                        @foreach ($options as $years => $option)
                            <label class="flex cursor-pointer items-center gap-4 rounded-xl border border-line-strong bg-paper px-4 py-3 shadow-xs transition-colors hover:border-cobalt/50 has-checked:border-cobalt has-checked:bg-cobalt-tint/50 has-checked:ring-1 has-checked:ring-cobalt has-focus-visible:ring-[3px] has-focus-visible:ring-ring/25">
                                <input type="radio" name="years" value="{{ $years }}" class="ui-radio" @checked($selected === $years)>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-ink">{{ $years }} {{ str('year')->plural($years) }}</span>
                                    <span class="block text-sm">New expiry {{ $option['expires']->format('j M Y') }}</span>
                                </span>
                                <span class="text-right font-semibold text-ink"><x-money :amount="$option['amount']" :currency="$domain->currency" /></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </x-ui.card.content>
        </x-ui.card>

        <aside class="min-w-0">
            <x-ui.card as="section" title="Summary" class="lg:sticky lg:top-24">
                <dl class="space-y-2.5 text-sm">
                    <div class="flex justify-between gap-3"><dt>Domain</dt><dd class="break-all text-right font-semibold text-ink">{{ $domain->name }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>Status</dt><dd><x-status :status="$domain->status" /></dd></div>
                    <div class="flex justify-between gap-3"><dt>{{ $expired ? 'Expired on' : 'Expires' }}</dt><dd class="font-semibold text-ink">{{ $domain->expires_at?->format('j M Y') ?? 'Not set' }}</dd></div>
                    @if ($renewal['grace_until'])
                        <div class="flex justify-between gap-3"><dt>Renew before</dt><dd class="font-semibold text-amber-strong">{{ $renewal['grace_until']->format('j M Y') }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-3"><dt>Price per year</dt><dd class="font-semibold text-ink"><x-money :amount="$perYear" :currency="$domain->currency" /> <span class="font-normal text-ink-soft">+ tax</span></dd></div>
                </dl>
                @if ($renewal['grace_until'])
                    <x-ui.alert variant="warning" icon="clock" class="mt-4">This domain has expired. Renew it before {{ $renewal['grace_until']->format('j M Y') }} to keep it; after that it may be lost or cost extra to restore.</x-ui.alert>
                @endif
                <x-renewal-notice class="mt-4" />
                <x-ui.button size="lg" icon="arrow-right" class="mt-5 w-full">Continue to payment</x-ui.button>
                <p class="mt-3 text-sm">Next you choose how to pay (UPI, card, net banking or wallet). The expiry date changes as soon as the registry confirms the renewal.</p>
            </x-ui.card>
        </aside>
    </form>
@endif
@endsection
