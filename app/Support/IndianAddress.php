<?php

namespace App\Support;

/** Checks and lists for Indian addresses: PIN code against the GST state, and the cities of a state (config/india.php). */
class IndianAddress
{
    /** GST codes of the states a PIN code can be in; null = any state (army post); [] = no such PIN code. @return list<string>|null */
    public static function statesForPin(string $pin): ?array
    {
        return $pin !== '' && $pin[0] === '9' ? null : (config('india.pin_states')[substr($pin, 0, 2)] ?? []);
    }

    /** Null when the PIN code fits the state, else the message for the person. */
    public static function pinError(string $pin, string $state): ?string
    {
        $states = self::statesForPin($pin);
        if ($states === null || $state === '97' || in_array($state, $states, true)) {
            return null;
        }
        if ($states === []) {
            return "PIN code {$pin} does not exist. Check the number.";
        }
        $names = config('billing.states');
        $where = implode(' or ', array_slice(array_map(fn ($c) => $names[$c] ?? $c, $states), 0, 3));

        return "PIN code {$pin} is in {$where}, not ".($names[$state] ?? 'the state you chose').'. Check the state or the PIN code.';
    }

    /** What the address form needs in the browser. */
    public static function forForm(): array
    {
        return ['cities' => config('india.cities'), 'pins' => config('india.pin_states'), 'states' => config('billing.states')];
    }
}
