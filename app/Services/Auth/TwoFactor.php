<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Str;

/** Two-factor sign-in for clients and staff: TOTP authenticator apps plus single-use recovery codes. */
class TwoFactor
{
    public function __construct(private readonly Totp $totp) {}

    /** Confirms setup with a first valid code; returns the plain recovery codes, shown to the user once. */
    public function enable(User $user, string $secret, string $code): ?array
    {
        if (! $this->totp->verify($secret, $code, "user:{$user->id}")) {
            return null;
        }
        $codes = $this->newRecoveryCodes();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => array_map([$this, 'hash'], $codes),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
    }

    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = $this->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => array_map([$this, 'hash'], $codes)])->save();

        return $codes;
    }

    /** An authenticator code, or a recovery code (which is then used up). */
    public function verify(User $user, string $input): bool
    {
        if (! $user->hasTwoFactor()) {
            return false;
        }
        $input = trim($input);
        if (preg_match('/^\d[\d\s]{5,8}$/', $input)) {
            return $this->totp->verify((string) $user->two_factor_secret, $input, "user:{$user->id}");
        }

        $hashes = (array) $user->two_factor_recovery_codes;
        $hash = $this->hash($input);
        foreach ($hashes as $i => $stored) {
            if (hash_equals($stored, $hash)) {
                unset($hashes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->save();

                return true;
            }
        }

        return false;
    }

    private function newRecoveryCodes(): array
    {
        return array_map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, 8));
    }

    private function hash(string $code): string
    {
        return hash('sha256', strtolower(trim($code)));
    }
}
