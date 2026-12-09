@php
    $invoice->loadMissing('items', 'user');
    $money = fn ($amount) => app(\App\Services\Pricing\PricingService::class)->format((float) $amount, $invoice->currency, 2);
@endphp
Hello {{ $invoice->billing['name'] ?? $invoice->user->name }},

Thank you for your order {{ $order->number }}. Here is what it includes:

@foreach ($invoice->items as $item)
- {{ $item->description }}: {{ $money($item->amount) }}
@endforeach

Total{{ $invoice->taxTotal() > 0 ? ' incl. GST' : '' }}: {{ $money($invoice->total) }}
@if ($invoice->isPaid())
Status: paid. Thank you, we are setting it up and will email you when it is ready.
@else
Status: waiting for payment, due {{ $invoice->due_at->format('j M Y') }}.

Pay online (UPI, cards, net banking or wallet): {{ route('dashboard.invoices.show', $invoice) }}
@endif

See your services and invoices any time: {{ route('dashboard') }}

{{ config('ambition.brand') }}
