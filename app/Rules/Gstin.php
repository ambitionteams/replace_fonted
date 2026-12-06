<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A well-formed GSTIN (15 characters, valid check digit), optionally registered in a given state. */
class Gstin implements ValidationRule
{
    private const CHARS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public function __construct(private readonly ?string $state = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = strtoupper((string) $value);

        if (! preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $value) || ! self::checksumOk($value)) {
            $fail('Enter a valid 15-character GSTIN, for example 27ABCDE1234F1Z5.');

            return;
        }
        if ($this->state !== null && substr($value, 0, 2) !== $this->state) {
            $fail('This GSTIN is registered in another state. Choose the state on your GST certificate.');
        }
    }

    public static function checksumOk(string $gstin): bool
    {
        $sum = 0;
        for ($i = 0; $i < 14; $i++) {
            $product = strpos(self::CHARS, $gstin[$i]) * ($i % 2 + 1);
            $sum += intdiv($product, 36) + $product % 36;
        }

        return self::CHARS[(36 - $sum % 36) % 36] === $gstin[14];
    }
}
