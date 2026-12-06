{{--
    GST invoice. Unpaid: "Proforma invoice" (no tax invoice number yet). Paid: "Tax invoice" with the sequential
    financial-year number, when we have a GSTIN; without one it is titled "Invoice". Print / Save as PDF uses
    the browser (the header, footer, side navigation and pay box are print:hidden).
--}}
@extends('layouts.dashboard', ['title' => $invoice->displayNumber()])

@php
    $b = $invoice->billing;
    $sellerGstin = config('ambition.gstin');
    $sellerState = config('billing.seller_state');
    $states = config('billing.states');
    $title = ! $invoice->isPaid() ? 'Proforma invoice' : ($sellerGstin ? 'Tax invoice' : 'Invoice');
    $words = null;
    if (class_exists(\NumberFormatter::class)) {
        $f = new \NumberFormatter($invoice->currency === 'INR' ? 'en_IN' : 'en_US', \NumberFormatter::SPELLOUT);
        $major = (int) floor((float) $invoice->total);
        $minor = (int) round(((float) $invoice->total - $major) * 100);
        [$unit, $sub] = $invoice->currency === 'INR' ? ['rupees', 'paise'] : ['US dollars', 'cents'];
        $words = ucfirst($f->format($major)).' '.$unit.($minor ? ' and '.$f->format($minor).' '.$sub : '').' only';
    }
@endphp

@section('dashboard')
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
        @if ($gateways)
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
                </fieldset>
                <button class="btn-primary"><x-lucide name="lock" class="size-4" />Pay now</button>
            </form>
        @else
            <p class="mt-4 text-sm">Online payment isn't available for {{ $invoice->currency }} right now. Email <a href="mailto:{{ config('ambition.contact.billing_email') }}" class="font-semibold text-cobalt hover:underline">{{ config('ambition.contact.billing_email') }}</a> and we'll send bank transfer details.</p>
        @endif
    </section>
@endif

<article class="card mt-6 p-6 sm:p-10 print:mt-0 print:border-0 print:p-0" aria-labelledby="h-invoice">
    <header class="flex flex-wrap items-start justify-between gap-6 border-b border-line-sky pb-6">
        <div>
            <x-logo class="h-8" />
            <p class="mt-4 font-semibold text-ink">{{ config('ambition.legal_name') }}</p>
            <p class="max-w-xs text-sm">{{ config('ambition.address') }}</p>
            @if ($sellerGstin)<p class="mt-1 text-sm">GSTIN <span class="font-semibold text-ink">{{ $sellerGstin }}</span></p>@endif
            @if ($sellerState && isset($states[$sellerState]))<p class="text-sm">State {{ $states[$sellerState] }} ({{ $sellerState }})</p>@endif
            <p class="text-sm">{{ config('ambition.contact.billing_email') }}</p>
        </div>
        <div class="text-left sm:text-right">
            <h1 id="h-invoice" class="text-2xl font-bold">{{ $title }}</h1>
            <p class="mt-1 font-semibold text-ink">{{ $invoice->displayNumber() }}</p>
            <div class="mt-2"><x-status :status="$invoice->status" /></div>
            <dl class="mt-3 space-y-0.5 text-sm">
                <div><dt class="inline">Issued</dt> <dd class="inline font-semibold text-ink">{{ ($invoice->paid_at ?? $invoice->created_at)->format('j M Y') }}</dd></div>
                @if (! $invoice->isPaid())<div><dt class="inline">Due</dt> <dd class="inline font-semibold text-ink">{{ $invoice->due_at->format('j M Y') }}</dd></div>@endif
                <div><dt class="inline">Place of supply</dt> <dd class="inline font-semibold text-ink">{{ $invoice->place_of_supply }}</dd></div>
                <div><dt class="inline">Reverse charge</dt> <dd class="inline font-semibold text-ink">No</dd></div>
            </dl>
        </div>
    </header>

    <section class="grid grid-cols-1 gap-6 border-b border-line-sky py-6 sm:grid-cols-2" aria-label="Billed to">
        <div>
            <h2 class="text-sm font-semibold text-ink-soft">Billed to</h2>
            <p class="mt-1 font-semibold text-ink">{{ $b['company'] ?: $b['name'] }}</p>
            @if ($b['company'])<p class="text-sm">{{ $b['name'] }}</p>@endif
            @foreach ($b['address'] ?? [] as $line)<p class="text-sm">{{ $line }}</p>@endforeach
            @if (! empty($b['gstin']))<p class="mt-1 text-sm">GSTIN <span class="font-semibold text-ink">{{ $b['gstin'] }}</span></p>@endif
            <p class="text-sm">{{ $b['email'] }}</p>
        </div>
        @if ($invoice->order)
            <div class="sm:text-right">
                <h2 class="text-sm font-semibold text-ink-soft">Order</h2>
                <p class="mt-1 font-semibold text-ink">{{ $invoice->order->number }}</p>
            </div>
        @endif
    </section>

    <div class="overflow-x-auto">
        <table class="mt-6 w-full min-w-[30rem] text-left text-sm">
            <caption class="sr-only">Invoice items</caption>
            <thead class="border-b border-line-sky text-xs text-ink-soft">
                <tr><th scope="col" class="py-2 pr-3 font-semibold">#</th><th scope="col" class="py-2 pr-3 font-semibold">Description</th><th scope="col" class="py-2 pr-3 font-semibold">SAC</th><th scope="col" class="py-2 text-right font-semibold">Taxable value</th></tr>
            </thead>
            <tbody>
                @foreach ($invoice->items as $item)
                    <tr class="border-b border-line-sky align-top">
                        <td class="py-3 pr-3">{{ $loop->iteration }}</td>
                        <td class="py-3 pr-3 text-ink">{{ $item->description }}</td>
                        <td class="py-3 pr-3">{{ $item->sac }}</td>
                        <td class="py-3 text-right text-ink"><x-money :amount="$item->amount" :currency="$invoice->currency" /></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mt-6 flex flex-wrap justify-between gap-6">
        <div class="max-w-md text-sm">
            @if ($words)<p><span class="text-ink-soft">Amount in words:</span> <span class="font-semibold text-ink">{{ $words }}</span></p>@endif
            @if ($invoice->tax_type === 'export')
                <p class="mt-2">Supply meant for export of services under LUT without payment of integrated tax.@if (config('billing.lut_arn')) LUT ARN {{ config('billing.lut_arn') }}.@endif</p>
            @endif
        </div>
        <dl class="w-full max-w-xs space-y-2 text-sm">
            <div class="flex justify-between gap-4"><dt>Taxable value</dt><dd class="text-ink"><x-money :amount="$invoice->subtotal" :currency="$invoice->currency" /></dd></div>
            @foreach ($invoice->taxLines() as [$label, $amount])
                <div class="flex justify-between gap-4"><dt>{{ $label }}</dt><dd class="text-ink"><x-money :amount="$amount" :currency="$invoice->currency" /></dd></div>
            @endforeach
            <div class="flex justify-between gap-4 border-t border-line-sky pt-2 text-base font-bold text-ink"><dt>Total</dt><dd><x-money :amount="$invoice->total" :currency="$invoice->currency" /></dd></div>
        </dl>
    </div>

    @php $captured = $invoice->payments->where('status', 'captured'); @endphp
    @if ($captured->isNotEmpty())
        <section class="mt-8 border-t border-line-sky pt-6" aria-labelledby="h-payments">
            <h2 id="h-payments" class="text-sm font-semibold text-ink-soft">Payments</h2>
            <ul class="mt-2 space-y-1 text-sm">
                @foreach ($captured as $payment)
                    <li class="flex flex-wrap justify-between gap-3"><span>{{ $payment->updated_at->format('j M Y, g:i a') }} · {{ ucfirst($payment->gateway) }} · {{ $payment->gateway_payment_id }}</span><x-money :amount="$payment->amount" :currency="$payment->currency" class="font-semibold text-ink" /></li>
                @endforeach
            </ul>
        </section>
    @endif

    <p class="mt-8 border-t border-line-sky pt-6 text-xs">This is a computer-generated invoice and needs no signature. Questions? {{ config('ambition.contact.billing_email') }}</p>
</article>
@endsection
