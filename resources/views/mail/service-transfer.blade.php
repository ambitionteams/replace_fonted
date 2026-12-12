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
