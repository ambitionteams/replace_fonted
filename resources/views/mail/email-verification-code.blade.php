Hello {{ $user->name }},

Your {{ config('ambition.brand') }} verification code is:

{{ $code }}

Enter it on the verification page to confirm your email address. The code works for {{ \App\Services\Auth\EmailCode::TTL_MINUTES }} minutes.

If you did not create an account, you can ignore this email.

--
{{ config('ambition.brand') }}
