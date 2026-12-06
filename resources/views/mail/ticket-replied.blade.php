Hello {{ $ticket->user->name }},

{{ $reply->author_name }} from {{ config('ambition.brand') }} support replied to your ticket #{{ $ticket->number }} ({{ $ticket->subject }}):

{{ $reply->body }}

@if ($reply->attachments()->exists())
This reply has attachments. Download them from the ticket page.

@endif
View or reply: {{ route('dashboard.tickets.show', $ticket) }}

{{ config('ambition.brand') }} support
