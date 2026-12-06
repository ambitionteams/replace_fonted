<?php

namespace App\Services\Registrars;

use App\Models\User;

/** Registrant contact from the client's billing details, in the shapes registrars expect. */
final class Contact
{
    public static function from(User $user): array
    {
        $name = trim((string) $user->name);
        $first = strtok($name, ' ') ?: $name;
        $last = trim(substr($name, strlen($first))) ?: $first;
        $digits = preg_replace('/\D/', '', (string) $user->phone);
        $cc = ($user->country ?: 'IN') === 'IN' ? '91' : '1';
        if (strlen($digits) > 10 && str_starts_with($digits, $cc)) {
            $digits = substr($digits, strlen($cc));
        }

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
