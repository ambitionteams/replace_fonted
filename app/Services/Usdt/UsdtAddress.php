<?php

namespace App\Services\Usdt;

use phpseclib3\Crypt\Hash;

/** Checks a receiving address, its checksum included, so a typing mistake is never saved. */
final class UsdtAddress
{
    private const BASE58 = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    public static function valid(string $network, string $address): bool
    {
        return $network === 'trc20' ? self::tron($address) : self::evm($address);
    }

    /** Tron: Base58Check, 21 bytes starting with 0x41. */
    private static function tron(string $address): bool
    {
        if (! preg_match('/^T[1-9A-HJ-NP-Za-km-z]{33}$/', $address)) {
            return false;
        }
        $bytes = [0];
        foreach (str_split($address) as $char) {
            $carry = strpos(self::BASE58, $char);
            foreach ($bytes as $i => $b) {
                $carry += $b * 58;
                $bytes[$i] = $carry & 0xFF;
                $carry >>= 8;
            }
            while ($carry > 0) {
                $bytes[] = $carry & 0xFF;
                $carry >>= 8;
            }
        }
        $raw = implode('', array_map('chr', array_reverse($bytes)));
        if (strlen($raw) !== 25 || $raw[0] !== "\x41") {
            return false;
        }

        return hash_equals(substr(hash('sha256', hash('sha256', substr($raw, 0, 21), true), true), 0, 4), substr($raw, 21));
    }

    /** BNB Smart Chain: 20 bytes in hex; mixed capitals must carry the EIP-55 checksum. */
    private static function evm(string $address): bool
    {
        if (! preg_match('/^0x[0-9a-fA-F]{40}$/', $address)) {
            return false;
        }
        $hex = substr($address, 2);
        $lower = strtolower($hex);
        if ($hex === $lower || $hex === strtoupper($hex)) {
            return ! preg_match('/^0+$/', $hex);
        }
        $hash = bin2hex((new Hash('keccak256'))->hash($lower));
        for ($i = 0; $i < 40; $i++) {
            if (ctype_alpha($lower[$i]) && ctype_upper($hex[$i]) !== (hexdec($hash[$i]) >= 8)) {
                return false;
            }
        }

        return true;
    }
}
