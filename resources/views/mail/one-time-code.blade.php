@if ($purpose === 'transfer_in')
Hello {{ $user->name }},

{{ $context['from'] ?? 'Another client' }} wants to move this into your {{ config('ambition.brand') }} account:

{{ $context['label'] ?? '' }}

This is a move between two {{ config('ambition.brand') }} accounts. If you agree to receive it, give them this 6-digit code:

{{ $code }}

The code works for {{ $ttl }} minutes. When they enter it, the service or domain moves to your account and its renewal invoices come to you.

If you do not know this person or do not want it, ignore this email: nothing moves without this code. Our team will never ask you for it.
@else
Here is your {{ config('ambition.brand') }} {{ $what }} code:

{{ $code }}

This code is valid for {{ $ttl }} minutes and can only be used once.

Please don't share this code with anyone: we will never ask for it on the phone or by email.

@if ($purpose === 'password_reset')
Enter it on the "Choose a new password" page. If you did not ask to reset your password, ignore this email: your password stays the same.
@elseif ($purpose === 'email_change')
Enter it on your profile page in the admin to make this address your login email. If you did not ask for this, ignore this email: nothing changes without the code.
@elseif ($purpose === 'login')
If you did not just try to log in, someone may know your password. Change it from Account in your client area.
@else
If you did not ask to transfer a service, change your password and contact support.
@endif
@endif

--
{{ config('ambition.brand') }}
