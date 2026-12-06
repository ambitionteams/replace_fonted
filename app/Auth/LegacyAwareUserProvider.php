<?php

namespace App\Auth;

use App\Support\WhmcsPassword;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Eloquent provider that also accepts a client's old WHMCS password. Accounts imported by `whmcs:import` keep their
 * WHMCS hash in users.legacy_password; on the first successful login it is replaced by a bcrypt hash of the same
 * password and cleared, so the legacy path is used at most once per account.
 */
class LegacyAwareUserProvider extends EloquentUserProvider
{
    public function validateCredentials(Authenticatable $user, array $credentials): bool
    {
        $legacy = $user->legacy_password ?? null;
        if (! $legacy) {
            return parent::validateCredentials($user, $credentials);
        }

        $plain = (string) ($credentials['password'] ?? '');
        if (! WhmcsPassword::verify($plain, $legacy)) {
            return false;
        }

        $user->forceFill([
            'password' => $this->hasher->make($plain),
            'legacy_password' => null,
        ])->save();

        return true;
    }
}
