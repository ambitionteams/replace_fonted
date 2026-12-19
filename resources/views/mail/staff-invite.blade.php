Hello {{ $staffName }},

You have been added to the {{ config('ambition.brand') }} team.

Login email: {{ $email }}
Role: {{ $roleName }}

To choose your password:
- Open the staff login page (the person who added you will share its address).
- Press "Forgot password?" and enter this email.
- Enter the 6-digit code we email you and choose a new password.

After you sign in, turn on two-step sign-in from Security in the admin area.

If you were not expecting this, please ignore this email.

Regards,
{{ config('ambition.brand') }}
