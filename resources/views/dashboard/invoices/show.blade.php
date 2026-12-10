{{--
    GST invoice. Unpaid: "Proforma invoice" (no tax invoice number yet). Paid: "Tax invoice" with the sequential
    financial-year number, when we have a GSTIN; without one it is titled "Invoice". Print / Save as PDF uses
    the browser (the header, footer, side navigation and pay box are print:hidden).
--}}
@extends('layouts.client', ['title' => $invoice->displayNumber()])

@section('client')
<x-ui.page-header :title="$invoice->displayNumber()" :breadcrumb="[['Invoices', route('dashboard.invoices')], [$invoice->displayNumber()]]" class="print:hidden">
    <p class="mt-2 flex flex-wrap items-center gap-2 text-sm">
        <x-status :status="$invoice->status" />
        <span>{{ $invoice->isPaid() ? 'Paid '.$invoice->paid_at?->format('j M Y') : 'Due '.$invoice->due_at->format('j M Y') }}</span>
    </p>
    <x-slot:actions>
        <x-ui.button type="button" variant="outline" icon="printer" data-print>Print / save as PDF</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@if ($invoice->status === 'unpaid')
    <x-ui.card as="section" class="print:hidden" aria-labelledby="h-pay">
        <x-ui.card.header border>
            <x-ui.card.title id="h-pay">Pay <x-money :amount="$invoice->total" :currency="$invoice->currency" /></x-ui.card.title>
            <x-ui.card.description>Due {{ $invoice->due_at->format('j M Y') }}. Services start as soon as payment clears.</x-ui.card.description>
            <x-ui.card.action><x-ui.badge variant="success" icon="shield-check">Secure payment</x-ui.badge></x-ui.card.action>
        </x-ui.card.header>
        @if ($gateways || $walletCanPay)
            <form method="POST" action="{{ route('invoices.pay', $invoice) }}">
                @csrf
                <x-ui.card.content class="pt-5">
                    <fieldset>
                        <legend class="text-sm font-semibold text-ink">Payment method</legend>
                        <div class="mt-3 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                            @foreach ($gateways as $key => $gateway)
                                <x-ui.radio variant="card" name="gateway" :value="$key" :id="'gw-'.$key" :label="$gateway->label()" :description="$gateway->methods()" :checked="$loop->first" />
                            @endforeach
                            <x-wallet-option :can-pay="$walletCanPay" :checked="! $gateways" />
                        </div>
                    </fieldset>
                    @error('gateway')<p class="mt-3 flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />{{ $message }}</p>@enderror
                </x-ui.card.content>
                <x-ui.card.footer class="justify-between">
                    <p class="text-sm">Total to pay <x-money :amount="$invoice->total" :currency="$invoice->currency" class="font-semibold text-ink" /></p>
                    <x-ui.button variant="primary" size="lg" icon="lock">Pay now</x-ui.button>
                </x-ui.card.footer>
            </form>
        @else
            <x-ui.card.content class="pt-5">
                <x-ui.alert variant="info">Online payment isn't available for {{ $invoice->currency }} right now. Email <a href="mailto:{{ config('ambition.contact.billing_email') }}">{{ config('ambition.contact.billing_email') }}</a> and we'll send bank transfer details.</x-ui.alert>
            </x-ui.card.content>
        @endif
    </x-ui.card>
@endif

@if ($invoice->isMassPay())
    @include('invoices.mass-pay', ['linkRoute' => 'dashboard.invoices.show'])
@else
    @include('invoices.document')
@endif
@endsection
