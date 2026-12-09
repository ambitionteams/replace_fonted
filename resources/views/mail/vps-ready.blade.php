Hello {{ $service->user->name }},

Your server is ready: {{ $service->name() }}.

@if ($service->ip_address)
IP address: {{ $service->ip_address }}
@endif
@if ($service->vpsNode?->location)
Location:   {{ $service->vpsNode->location }}
@endif

For your security we never send passwords by email. Open your server's control panel and choose "Reset root password" to get your root password (it is shown to you once), or reinstall it with your SSH keys:

{{ route('dashboard.vps.show', $service) }}

From the same page you can start, stop and reboot the server, open the console and watch its usage.

{{ config('ambition.brand') }}
