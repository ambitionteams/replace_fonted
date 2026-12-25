<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A phone number people type: digits, spaces, dashes, brackets, optional +. An Indian one must have 10 digits after +91 or 0. */
class PhoneNumber implements ValidationRule
{
    public function __construct(private readonly bool $india) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = trim((string) $value);
        if (! preg_match('/^\+?[0-9 ()-]{7,20}$/', $value)) {
            $fail('Enter a phone number with country code, for example +91 98765 43210.');

            return;
        }
        $digits = preg_replace('/\D/', '', $value);
        $foreign = str_starts_with($value, '+') && ! str_starts_with($digits, '91');
        if ($this->india && ! $foreign && ! preg_match('/^(?:91|0)?[1-9]\d{9}$/', $digits)) {
            $fail('An Indian number has 10 digits, for example +91 98765 43210.');
        }
    }
}
