<?php

namespace App\Services\Whmcs;

/**
 * WHMCS's own reversible encryption (its encrypt() / decrypt() helpers), keyed by $cc_encryption_hash from the WHMCS
 * configuration.php. WHMCS stores service passwords (tblhosting.password) this way. Used only by the importer, and only
 * when WHMCS_CC_ENCRYPTION_HASH is set; without that key the passwords cannot be read and are not imported.
 */
final class WhmcsCrypt
{
    public function __construct(private readonly string $hash) {}

    /** The plain text, or null when the value is empty, not WHMCS-encrypted or the key is wrong. */
    public function decrypt(?string $value): ?string
    {
        $raw = base64_decode(trim((string) $value), true);
        $hashKey = $this->hashKey();
        $length = strlen($hashKey);
        if ($this->hash === '' || $raw === false || strlen($raw) <= $length) {
            return null;
        }

        $key = substr($raw, 0, $length) ^ $hashKey; // the IV, stored masked with the hash key
        $cipher = substr($raw, $length);
        $out = '';
        for ($c = 0, $n = strlen($cipher); $c < $n; $c++) {
            if ($c !== 0 && $c % $length === 0) {
                $key = self::digest($key.substr($out, $c - $length, $length));
            }
            $out .= $key[$c % $length] ^ $cipher[$c];
        }

        // A wrong key gives bytes, not a password: accept printable text only.
        return $out !== '' && preg_match('/^[\x20-\x7E]+$/', $out) ? $out : null;
    }

    /** Same algorithm the other way round (used by the tests to build a WHMCS database). */
    public function encrypt(string $plain, ?string $iv = null): string
    {
        $hashKey = $this->hashKey();
        $length = strlen($hashKey);
        $key = $iv ?? random_bytes($length);
        $out = $key ^ $hashKey;
        for ($c = 0, $n = strlen($plain); $c < $n; $c++) {
            if ($c !== 0 && $c % $length === 0) {
                $key = self::digest($key.substr($plain, $c - $length, $length));
            }
            $out .= $key[$c % $length] ^ $plain[$c];
        }

        return base64_encode($out);
    }

    private function hashKey(): string
    {
        return self::digest(md5(md5($this->hash)).md5($this->hash));
    }

    /** Raw SHA-1 bytes (20). */
    private static function digest(string $value): string
    {
        return sha1($value, true);
    }
}
