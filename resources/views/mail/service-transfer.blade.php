Hello {{ $recipient->name }},

@switch($event)
@case('requested')
{{ $transfer->from_email }} wants to move this to your {{ config('ambition.brand') }} account:

{{ $transfer->item_label }}

@if ($transfer->note)
Their note: {{ $transfer->note }}

@endif
Log in and open Transfers in your client area to accept or decline. The request expires on {{ $transfer->expires_at->format('j M Y') }}.
Once you accept, the next renewal invoices for it come to you.
@if ($transfer->needs_admin)
Your account is billed in {{ $transfer->new_currency }}, so after you accept our team sets the renewal price in {{ $transfer->new_currency }} and completes the move.
@endif
@break
@case('review')
{{ $transfer->to_email }} accepted the transfer of:

{{ $transfer->item_label }}

The accounts are billed in different currencies ({{ $transfer->old_currency }} and {{ $transfer->new_currency }}), so our team will set the new renewal price and complete it. We will email you when it is done.
@break
@case('rejected')
Our team could not complete the transfer of:

{{ $transfer->item_label }}

@if ($transfer->admin_note)Reason: {{ $transfer->admin_note }}

@endif
Nothing changed: it stays in {{ $transfer->from_email }}'s account.
@break
@case('accepted')
{{ $transfer->to_email }} accepted your transfer. This is now in their account and no longer in yours:

{{ $transfer->item_label }}

Invoices issued before the transfer stay in your account.
@break
@case('received')
This is now in your account:

{{ $transfer->item_label }}

It came from {{ $transfer->from_email }}. Renewal invoices for it will now come to you.
@if ($transfer->needs_admin && $transfer->new_recurring_amount)
Renewal price: {{ app(\App\Services\Pricing\PricingService::class)->format((float) $transfer->new_recurring_amount, $transfer->new_currency) }} ({{ $transfer->new_currency }}).
@endif
@break
@case('declined')
{{ $transfer->to_email }} declined your transfer. Nothing changed and this stays in your account:

{{ $transfer->item_label }}
@break
@default
{{ $transfer->from_email }} cancelled the transfer of this to you. Nothing changed:

{{ $transfer->item_label }}
@endswitch

If you did not expect this email, contact our support team.

--
{{ config('ambition.brand') }}
