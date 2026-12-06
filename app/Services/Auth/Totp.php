<?php

namespace App\Services\Auth;

use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;

/** RFC 6238 time-based one-time passwords (30 s, 6 digits, SHA-1): works with any authenticator app. */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public const PERIOD = 30;

    public function generateSecret(int $bytes = 20): string
    {
        return $this->base32Encode(random_bytes($bytes));
    }

    public function code(string $secret, ?int $timestep = null): string
    {
        $timestep ??= intdiv(time(), self::PERIOD);
        $hash = hash_hmac('sha1', pack('J', $timestep), $this->base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($value % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Accepts the current code or one step either side (clock drift). With $replayKey set, a code that was
     * already accepted for that key cannot be used again.
     */
    public function verify(string $secret, string $code, ?string $replayKey = null): bool
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) {
            return false;
        }

        $now = intdiv(time(), self::PERIOD);
        foreach ([0, -1, 1] as $drift) {
            $step = $now + $drift;
            if (! hash_equals($this->code($secret, $step), $code)) {
                continue;
            }
            if ($replayKey !== null) {
                $key = "totp-used:{$replayKey}";
                if ((int) Cache::get($key, 0) >= $step) {
                    return false;
                }
                Cache::put($key, $step, self::PERIOD * 4);
            }

            return true;
        }

        return false;
    }

    public function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode("{$issuer}:{$account}")
            .'?'.http_build_query(['secret' => $secret, 'issuer' => $issuer, 'digits' => 6, 'period' => self::PERIOD], '', '&', PHP_QUERY_RFC3986);
    }

    /** QR code as inline SVG (ink modules on white, so it scans and stays within the light theme). */
    public function qrSvg(string $uri, int $size = 192): string
    {
        $fill = Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(15, 23, 42));
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1, null, null, $fill), new SvgImageBackEnd));

        return trim(preg_replace('/^<\?xml[^>]*>\s*/', '', $writer->writeString($uri)));
    }

    private function base32Encode(string $data): string
    {
        $bits = '';
        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    private function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $secret));
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
