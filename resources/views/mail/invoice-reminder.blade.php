@php
    $invoice->loadMissing('items', 'user');
    $hasService = $invoice->items->contains(fn ($i) => in_array($i->kind, ['renew_service', 'new_service', 'upgrade_service'], true));
    $graceDays = (int) config('billing.automation.suspend_after_days');
    $suspendWhen = $graceDays > 0 ? $graceDays.' '.\Illuminate\Support\Str::plural('day', $graceDays).' after the due date' : 'on the due date';
    $due = $invoice->due_at->format('j M Y');
    $left = $daysLeft === 1 ? 'tomorrow' : 'in '.$daysLeft.' days';
@endphp
Hello {{ $invoice->billing['name'] ?? $invoice->user->name }},

@if ($kind === 'raised')
Your renewal invoice {{ $invoice->displayNumber() }} is ready. It is due on {{ $due }} ({{ $left }}).
@elseif ($kind === 'reminder')
This is a reminder that invoice {{ $invoice->displayNumber() }} is due on {{ $due }} ({{ $left }}).
@elseif ($kind === 'final')
Final reminder: invoice {{ $invoice->displayNumber() }} is due on {{ $due }} ({{ $left }}) and is still unpaid. Please pay it now.
@elseif ($suspended)
Invoice {{ $invoice->displayNumber() }} was due on {{ $due }} and is unpaid, so the services on it are now suspended. Pay it to restore them straight away.
@else
Invoice {{ $invoice->displayNumber() }} was due on {{ $due }} and is still unpaid. Please pay it now.
@endif
@if ($kind !== 'overdue' && $hasService && config('billing.automation.suspend_unpaid'))
Unpaid services are suspended {{ $suspendWhen }}.
@endif

@foreach ($invoice->billedItems() as $item)
- {{ $item->publicDescription() }}
@endforeach

Amount due: {{ app(\App\Services\Pricing\PricingService::class)->format((float) $invoice->total, $invoice->currency, 2) }}
Due date: {{ $due }}

To pay online (UPI, cards, net banking or wallet), log in to your {{ config('ambition.brand') }} client area and open Invoices.

This is a proforma invoice. The tax invoice with its number is issued when the payment is received.

{{ config('ambition.brand') }} billing
