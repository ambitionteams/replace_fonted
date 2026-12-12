Hello {{ $ticket->user->name }},

@if ($opened ?? false)
{{ $reply->author_name }} from {{ config('ambition.brand') }} support opened ticket #{{ $ticket->number }} ({{ $ticket->subject }}) for you:
@else
{{ $reply->author_name }} from {{ config('ambition.brand') }} support replied to your ticket #{{ $ticket->number }} ({{ $ticket->subject }}):
@endif

{{ $reply->body }}

@if ($reply->attachments()->exists())
This reply has attachments. Download them from the ticket page.

@endif
View or reply: {{ route('dashboard.tickets.show', $ticket) }}

{{ config('ambition.brand') }} support
