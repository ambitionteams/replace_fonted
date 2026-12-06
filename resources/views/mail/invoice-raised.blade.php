Hello {{ $invoice->billing['name'] ?? $invoice->user->name }},

@if ($reminder)
Invoice {{ $invoice->displayNumber() }} was due on {{ $invoice->due_at->format('j M Y') }} and is still unpaid. Services on it are suspended {{ config('billing.automation.suspend_after_days') }} days after the due date, so please pay it soon.
@else
Your renewal invoice {{ $invoice->displayNumber() }} is ready. Pay it by {{ $invoice->due_at->format('j M Y') }} to keep everything running without a break.
@endif

@foreach ($invoice->items as $item)
- {{ $item->description }}
@endforeach

Total: {{ app(\App\Services\Pricing\PricingService::class)->format((float) $invoice->total, $invoice->currency, 2) }}

Pay online (UPI, cards, net banking): {{ route('dashboard.invoices.show', $invoice) }}

{{ config('ambition.brand') }} billing
