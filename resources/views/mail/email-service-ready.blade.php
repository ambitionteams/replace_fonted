Dear {{ $service->user->name }},

Your business email for {{ $service->domain }} is ready: {{ $service->name() }}, {{ $service->quantity }} {{ str('mailbox')->plural((int) $service->quantity) }}.

Log in to your {{ config('ambition.brand') }} client area and open My services > {{ $service->name() }} to see your login details, open webmail and copy the DNS records (MX, SPF) for your domain.

For your security we never send passwords by email.

{{ config('ambition.brand') }}
