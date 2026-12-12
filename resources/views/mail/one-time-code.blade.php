Hello {{ $user->name }},

Your {{ config('ambition.brand') }} {{ $what }} code is:

{{ $code }}

The code works for {{ $ttl }} minutes. Never share it with anyone: our team will never ask you for it.

@if ($purpose === 'login')
If you did not just try to log in, someone may know your password. Change it from Account in your client area.
@else
If you did not ask to transfer a service, change your password and contact support.
@endif

--
{{ config('ambition.brand') }}
