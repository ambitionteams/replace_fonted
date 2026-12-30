<?php

namespace App\Services\Auth;

use App\Mail\OneTimeCodeMail;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * 6-digit codes emailed for one purpose at a time: "login" (client two-step sign-in) and "transfer" (confirm a
 * service/domain transfer). Kept in the cache as an array (hash, expiry, tries, sent at): 10 minutes, 5 tries,
 * a new code once a minute. The plain code exists only in the email.
 */
class OneTimeCode
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    /** Wrong codes per account and purpose in an hour, over all codes sent: asking for new codes must not give endless tries. */
    public const MAX_ACCOUNT_FAILURES = 10;

    public const PURPOSES = [
        'login' => 'sign-in',
        'transfer' => 'transfer confirmation',
        // Emailed to the account that RECEIVES a service/domain; the sender types it in (owner, 2026-12-12).
        'transfer_in' => 'transfer',
        'password_reset' => 'password reset',
        // A staff member moving their login to a new mailbox: sent to the NEW address ($context['to']).
        'email_change' => 'email change',
    ];

    /** $context: extra lines for the mail (transfer_in: from, label; email_change: to = the address the code goes to). */
    public function send(User $user, string $purpose, array $context = []): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->key($user, $purpose), [
            'hash' => Hash::make($code),
            'expires' => now()->addMinutes(self::TTL_MINUTES)->timestamp,
            'attempts' => 0,
            'sent' => now()->timestamp,
        ], now()->addMinutes(self::TTL_MINUTES + 1));

        Mail::to($context['to'] ?? $user->email)->send(new OneTimeCodeMail($user, $code, $purpose, $context));
    }

    /** Seconds until another code may be sent (0 = now). */
    public function waitSeconds(User $user, string $purpose): int
    {
        $entry = Cache::get($this->key($user, $purpose));

        return is_array($entry) ? max(0, self::RESEND_SECONDS - (now()->timestamp - (int) $entry['sent'])) : 0;
    }

    /** @return string|null an error message, or null when the code is right (it is then used up) */
    public function verify(User $user, string $purpose, string $code): ?string
    {
        $key = $this->key($user, $purpose);
        $entry = Cache::get($key);
        if (RateLimiter::tooManyAttempts('tries:'.$key, self::MAX_ACCOUNT_FAILURES)) {
            return 'Too many wrong codes for this account. Try again in an hour.';
        }
        if (! is_array($entry) || $entry['expires'] < now()->timestamp) {
            return 'This code has expired. Send a new one.';
        }
        if ($entry['attempts'] >= self::MAX_ATTEMPTS) {
            return 'Too many wrong tries. Send a new code.';
        }
        if (! Hash::check(preg_replace('/\D/', '', $code), $entry['hash'])) {
            RateLimiter::hit('tries:'.$key, 3600);
            $entry['attempts']++;
            Cache::put($key, $entry, now()->addMinutes(self::TTL_MINUTES + 1));

            return 'That code is not right. Check the latest email from us and try again.';
        }
        Cache::forget($key);
        RateLimiter::clear('tries:'.$key);

        return null;
    }

    public function forget(User $user, string $purpose): void
    {
        Cache::forget($this->key($user, $purpose));
    }

    private function key(User $user, string $purpose): string
    {
        return "otc:{$purpose}:{$user->id}";
    }
}
