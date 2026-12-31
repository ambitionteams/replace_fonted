<?php

namespace App\Services\Registrars;

use App\Models\User;

/** Registrant contact from the client's billing details, in the shapes registrars expect. */
final class Contact
{
    /** @return array{0: string, 1: string} [country code, national number] */
    private static function phone(string $phone, string $country): array
    {
        $codes = array_map(fn ($c) => preg_replace('/\D/', '', $c), config('dial_codes'));
        $digits = preg_replace('/\D/', '', $phone);
        $own = $codes[$country] ?? null;
        if (str_starts_with(trim($phone), '+')) {
            usort($codes, fn ($a, $b) => strlen($b) <=> strlen($a));
            foreach (array_filter([$own, ...$codes]) as $code) {
                if (str_starts_with($digits, $code)) {
                    return [$code, substr($digits, strlen($code))];
                }
            }
        }
        $own ??= '1';

        return [$own, strlen($digits) > 10 && str_starts_with($digits, $own) ? substr($digits, strlen($own)) : ltrim($digits, '0')];
    }

    public static function from(User $user): array
    {
        $name = trim((string) $user->name);
        $first = strtok($name, ' ') ?: $name;
        $last = trim(substr($name, strlen($first))) ?: $first;
        [$cc, $digits] = self::phone((string) $user->phone, $user->country ?: 'IN');

        return [
            'first_name' => $first,
            'last_name' => $last,
            'company' => $user->company,
            'email' => $user->email,
            'phone' => '+'.$cc.'.'.($digits ?: '0000000000'),     // registry E.164-ish form: +91.9876543210
            'address1' => $user->address_line1 ?: 'Not provided',
            'address2' => $user->address_line2,
            'city' => $user->city ?: 'Not provided',
            'state' => $user->stateName() ?: ($user->state ?: 'NA'),
            'postcode' => $user->postcode ?: '000000',
            'country' => $user->country ?: 'IN',
        ];
    }
}
