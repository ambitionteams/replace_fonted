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
To read the whole ticket or reply, log in to your {{ config('ambition.brand') }} client area and open Support > Ticket #{{ $ticket->number }}.

{{ config('ambition.brand') }} support
