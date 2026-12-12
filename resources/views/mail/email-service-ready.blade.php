Hello {{ $service->user->name }},

Your business email for {{ $service->domain }} is ready: {{ $service->name() }}, {{ $service->quantity }} {{ str('mailbox')->plural((int) $service->quantity) }}.

Open your dashboard to see your login details, open webmail in one click and copy the DNS records (MX, SPF) for your domain:

{{ route('dashboard.services.show', $service) }}

For your security we never send passwords by email.

{{ config('ambition.brand') }}
