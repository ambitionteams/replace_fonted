Here is your {{ config('ambition.brand') }} verification code:

{{ $code }}

This code is valid for {{ \App\Services\Auth\EmailCode::TTL_MINUTES }} minutes and can only be used once. Enter it on the verification page to confirm your email address.

Please don't share this code with anyone: we will never ask for it on the phone or by email.

If you did not create an account, you can ignore this email.

--
{{ config('ambition.brand') }}
