@extends('layouts.client', ['title' => 'Pay with USDT'])

@section('client')
<x-ui.page-header icon="wallet" tone="emerald-strong" title="Pay with USDT" :breadcrumb="[['Invoices', route('dashboard.invoices')], [$invoice->displayNumber(), route('dashboard.invoices.show', $invoice)], ['USDT']]" />

<x-ui.card as="section" class="max-w-2xl" aria-labelledby="h-net">
    <x-ui.card.header border>
        <x-ui.card.title id="h-net">Invoice {{ $invoice->displayNumber() }}: <x-money :amount="$invoice->balance()" :currency="$invoice->currency" /></x-ui.card.title>
        <x-ui.card.description>About {{ number_format($usdt, 2) }} USDT. Choose the network you send from; the exact amount and address come next.</x-ui.card.description>
    </x-ui.card.header>
    <form method="POST" action="{{ route('dashboard.usdt.invoice.store', $invoice) }}">
        @csrf
        <x-ui.card.content class="pt-5">
            <x-usdt-networks :networks="$networks" />
            @error('amount')<p class="field-error">{{ $message }}</p>@enderror
        </x-ui.card.content>
        <x-ui.card.footer class="mt-5"><x-ui.button variant="primary" icon="arrow-right">Show address and QR code</x-ui.button></x-ui.card.footer>
    </form>
</x-ui.card>
@endsection
