<?php

namespace App\Services\Auth;

use App\Mail\EmailVerificationCode;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * 6-digit email verification code, required before checkout (EnsureEmailVerified). The code is stored hashed,
 * expires after 15 minutes, allows 5 tries, and a new one can be sent once a minute.
 */
class EmailCode
{
    public const TTL_MINUTES = 15;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    public function send(User $user): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $user->forceFill([
            'email_code' => Hash::make($code),
            'email_code_expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'email_code_attempts' => 0,
            'email_code_sent_at' => now(),
        ])->save();

        Mail::to($user->email)->send(new EmailVerificationCode($user, $code));
    }

    /** Seconds until another code may be sent (0 = now). */
    public function waitSeconds(User $user): int
    {
        if (! $user->email_code_sent_at) {
            return 0;
        }

        return max(0, self::RESEND_SECONDS - (int) $user->email_code_sent_at->diffInSeconds(now()));
    }

    /** @return string|null an error message, or null when the code is right and the email is now verified */
    public function verify(User $user, string $code): ?string
    {
        if (! $user->email_code || ! $user->email_code_expires_at || $user->email_code_expires_at->isPast()) {
            return 'This code has expired. Send a new one.';
        }
        if ($user->email_code_attempts >= self::MAX_ATTEMPTS) {
            return 'Too many wrong tries. Send a new code.';
        }
        if (! Hash::check($code, $user->email_code)) {
            $user->forceFill(['email_code_attempts' => $user->email_code_attempts + 1])->save();

            return 'That code is not right. Check the latest email from us and try again.';
        }

        $user->forceFill(['email_verified_at' => now(), 'email_code' => null, 'email_code_expires_at' => null, 'email_code_attempts' => 0])->save();

        return null;
    }
}
