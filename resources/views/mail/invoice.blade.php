@php
    $money = fn ($amount) => app(\App\Services\Pricing\PricingService::class)->format((float) $amount, $invoice->currency, 2).' '.$invoice->currency;
@endphp
Dear {{ $invoice->billing['name'] ?? $invoice->user->name }},

@if ($invoice->isPaid())
Here is your invoice {{ \App\Mail\InvoiceMail::number($invoice) }}. It is paid, thank you.
@else
Your invoice {{ \App\Mail\InvoiceMail::number($invoice) }} is ready. Please pay it by {{ $invoice->due_at->format('j M Y') }}.
@endif

@foreach ($invoice->billedItems() as $item)
{{ str_replace(' | ', ' / ', $item->publicDescription()) }} | {{ $money($item->amount) }}
@endforeach

Sub total: {{ $money($invoice->subtotal) }}
@foreach ($invoice->taxLines() as [$label, $amount])
{{ $label }}: {{ $money($amount) }}
@endforeach
Total: {{ $money($invoice->total) }}
@if ($invoice->isPaid())
Status: Paid
@else
@if ($invoice->balance() < (float) $invoice->total)
Already paid: {{ $money((float) $invoice->total - $invoice->balance()) }}
Amount due: {{ $money($invoice->balance()) }}
@endif
Due date: {{ $invoice->due_at->format('j M Y') }}
Status: Unpaid

To pay, log in to your client area, open Invoices and choose this invoice.
@if ($invoice->paysRenewal())

After payment, please contact our support team. It is mandatory, so that our team completes your renewal.
@endif
@endif

The invoice is attached as a PDF. Questions? Write to {{ config('ambition.contact.support_email') }}.

{{ config('ambition.brand') }} billing
