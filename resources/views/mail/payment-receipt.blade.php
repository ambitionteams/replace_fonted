@php
    $money = fn ($amount) => app(\App\Services\Pricing\PricingService::class)->format((float) $amount, $invoice->currency, 2).' '.$invoice->currency;
    $name = $invoice->billing['name'] ?? $invoice->user->name;
@endphp
Dear {{ $name }},

This is a payment receipt for invoice {{ $invoice->displayNumber() }}, paid on {{ ($invoice->paid_at ?? now())->timezone('Asia/Kolkata')->format('l, j F Y') }}.

@foreach ($lines as [$text, $amount])
{{ $text }} | {{ $money($amount) }}
@endforeach

Sub total: {{ $money($invoice->subtotal) }}
@foreach ($invoice->taxLines() as [$label, $amount])
{{ $label }}: {{ $money($amount) }}
@endforeach
Total: {{ $money($invoice->total) }}

@foreach ($payments as $payment)
Payment method: {{ $payment->methodLabel() }}
@if ($payment->reference() !== '')
Transaction ID: {{ $payment->reference() }}
@endif
@if ($payments->count() > 1)
Payment {{ $loop->iteration }}: {{ $money($payment->amount) }}
@endif
@endforeach
Amount paid: {{ $money($invoice->total) }}
Remaining balance: {{ $money(0) }}
Status: Paid

@if ($invoice->paysRenewal())
This payment is for a renewal. Please contact our support team now. It is mandatory, so that our team completes your renewal.

@endif
You may review your invoice history at any time by logging in to your client area.

This email is the official receipt for this payment.

{{ config('ambition.brand') }} billing
