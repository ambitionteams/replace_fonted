Hello {{ $service->user->name }},

Your server is ready: {{ $service->name() }}.

IP address: {{ $service->ip_address }}
Ticket: #{{ $ticket->number }}

Your login details (username and password) are in support ticket #{{ $ticket->number }}. Log in to your {{ config('ambition.brand') }} client area and open Support tickets, or VPS & cloud servers, to see them. For your security we never send passwords by email.

You can use them in PuTTY or any SSH client.

Regards,
{{ config('ambition.brand') }}
