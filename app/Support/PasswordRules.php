<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * One password rule for every account password (owner 2026-12-25): 12 characters or more, with a letter, a number and a special character.
 * Used at sign-up, password reset, the client account page, the hosting panel password, staff security and accounts staff create. The page shows the
 * same four rules live with <x-password-checklist>. Signing in never checks it, so older passwords keep working.
 */
class PasswordRules
{
    public const MIN = 12;

    public static function account(): Password
    {
        return Password::min(self::MIN)->letters()->numbers()->symbols();
    }
}
