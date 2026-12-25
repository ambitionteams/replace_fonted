Dear {{ $service->user->name }}{{ $service->user->company ? ' ('.$service->user->company.')' : '' }},

Your hosting account has been created and is active. The details are below:

Plan: {{ $service->name() }}
Primary domain: {{ $service->domain }}
Control panel: {{ $service->server->moduleLabel() === 'DirectAdmin' ? 'DirectAdmin' : 'cPanel' }}
Username: {{ $service->username }}
@if ($service->next_due_at)
Next due date: {{ $service->next_due_at->format('l, j F Y') }}
@endif
Status: Active

@if ($nameservers = $service->panelNameservers())
Set these nameservers at your domain so your website and email open from this hosting:

@foreach ($nameservers as $ns)
- {{ $ns }}
@endforeach

@endif
For your security we never send passwords by email. Log in to your client area, open My services and choose {{ $service->name() }}: @if (filled($service->password))
you can open the control panel in one click, or press "Show login details" for the address, username and password.
@else
you can set your control panel password there.
@endif

{{ config('ambition.brand') }}
