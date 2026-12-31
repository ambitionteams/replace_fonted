@php
    $invoice->loadMissing('items', 'user');
    $money = fn ($amount) => app(\App\Services\Pricing\PricingService::class)->format((float) $amount, $invoice->currency, 2);
@endphp
Dear {{ $invoice->billing['name'] ?? $invoice->user->name }},

Thank you for your order {{ $order->number }}. Here is what it includes:

@foreach ($invoice->billedItems() as $item)
- {{ $item->publicDescription() }}: {{ $money($item->amount) }}
@endforeach

Total{{ $invoice->taxTotal() > 0 ? ' incl. GST' : '' }}: {{ $money($invoice->total) }}
@if ($invoice->isPaid())
Status: paid. Thank you, we are setting it up and will email you when it is ready.
@else
Status: waiting for payment, due {{ $invoice->due_at->format('j M Y') }}.

To pay{{ $invoice->currency === 'INR' ? ' online (UPI, cards, net banking or wallet)' : '' }}, log in to your {{ config('ambition.brand') }} client area and open Invoices.
@endif

Your services and invoices are always in your {{ config('ambition.brand') }} client area.

{{ config('ambition.brand') }}
