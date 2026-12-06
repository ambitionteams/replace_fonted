<?php

namespace App\Support;

/**
 * Verifies a password against a hash imported from WHMCS (tblclients.password / tblusers.password):
 *
 *   $2y$… / $2a$… / $argon2…   modern WHMCS (password_hash)          -> password_verify
 *   <32 hex>:<salt>             WHMCS 3.x-5.x salted MD5: md5(salt . password)
 *   <32 hex>                    very old unsalted MD5
 *
 * Any other format returns false, so the client uses "Forgot password" once.
 */
final class WhmcsPassword
{
    public static function verify(string $plain, ?string $hash): bool
    {
        $hash = trim((string) $hash);
        if ($hash === '' || $plain === '') {
            return false;
        }

        if (str_starts_with($hash, '$')) {
            return password_verify($plain, $hash);
        }

        if (preg_match('/^([a-f0-9]{32}):(.+)$/i', $hash, $m)) {
            return hash_equals(strtolower($m[1]), md5($m[2].$plain));
        }

        if (preg_match('/^[a-f0-9]{32}$/i', $hash)) {
            return hash_equals(strtolower($hash), md5($plain));
        }

        return false;
    }
}
