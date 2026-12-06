{{--
    GST invoice. Unpaid: "Proforma invoice" (no tax invoice number yet). Paid: "Tax invoice" with the sequential
    financial-year number, when we have a GSTIN; without one it is titled "Invoice". Print / Save as PDF uses
    the browser (the header, footer, side navigation and pay box are print:hidden).
--}}
@extends('layouts.client', ['title' => $invoice->displayNumber()])


@section('client')
<div class="flex flex-wrap items-center justify-between gap-4 print:hidden">
    <nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('dashboard.invoices') }}" class="font-semibold text-cobalt hover:underline">Invoices</a> <span aria-hidden="true">/</span> {{ $invoice->displayNumber() }}</nav>
    <button type="button" class="btn-outline py-2 text-sm" data-print><x-lucide name="printer" class="size-4" />Print / save as PDF</button>
</div>

@if ($invoice->status === 'unpaid')
    <section class="card mt-6 p-6 print:hidden" aria-labelledby="h-pay">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 id="h-pay" class="text-xl font-bold">Pay <x-money :amount="$invoice->total" :currency="$invoice->currency" /></h2>
                <p class="text-sm">Due {{ $invoice->due_at->format('j M Y') }}. Services start as soon as payment clears.</p>
            </div>
        </div>
        @if ($gateways || $walletCanPay)
            <form method="POST" action="{{ route('invoices.pay', $invoice) }}" class="mt-5 flex flex-wrap items-end gap-3">
                @csrf
                <fieldset class="flex flex-1 flex-wrap gap-3">
                    <legend class="sr-only">Payment method</legend>
                    @foreach ($gateways as $key => $gateway)
                        <label class="flex min-w-[14rem] flex-1 cursor-pointer items-start gap-3 rounded-[var(--radius-control)] border border-line-strong px-4 py-3 has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint">
                            <input type="radio" name="gateway" value="{{ $key }}" class="mt-1 size-4 accent-cobalt" @checked($loop->first)>
                            <span><span class="block font-semibold text-ink">{{ $gateway->label() }}</span><span class="block text-sm">{{ $gateway->methods() }}</span></span>
                        </label>
                    @endforeach
                    <x-wallet-option :can-pay="$walletCanPay" :checked="! $gateways" class="min-w-[14rem] flex-1" />
                </fieldset>
                <button class="btn-primary"><x-lucide name="lock" class="size-4" />Pay now</button>
            </form>
            @error('gateway')<p class="field-error">{{ $message }}</p>@enderror
        @else
            <p class="mt-4 text-sm">Online payment isn't available for {{ $invoice->currency }} right now. Email <a href="mailto:{{ config('ambition.contact.billing_email') }}" class="font-semibold text-cobalt hover:underline">{{ config('ambition.contact.billing_email') }}</a> and we'll send bank transfer details.</p>
        @endif
    </section>
@endif

@if ($invoice->isMassPay())
    @include('invoices.mass-pay', ['linkRoute' => 'dashboard.invoices.show'])
@else
    @include('invoices.document')
@endif
@endsection
