<?php

namespace App\Services\Domains;

use App\Models\Domain;
use App\Models\User;

/**
 * Owner's rule (2026-12-31): a domain that is already registered is never ordered again.
 *  - held or on order with us, in any account: no registration and no transfer;
 *  - registered anywhere else: no registration, only a transfer to us;
 *  - nobody could say (registry silent): no registration by a client until there is a clear answer; staff may go on (they are told).
 * Asked by the cart, the checkout, staff orders and "set back to pending". BillingService::placeOrder() repeats the first
 * point under a lock per name, so two orders at the same moment cannot both get it.
 */
class DomainOrderRule
{
    public function __construct(private readonly DomainAvailability $availability) {}

    /**
     * @param  list<array{domain: string, action: string}>  $lines
     * @param  bool  $final  the order is being placed: a remembered "available" does not count
     * @param  bool  $strict  refuse a name nobody could confirm as free
     * @return array<string, string> domain => why it cannot be ordered
     */
    public function errors(array $lines, ?User $user = null, bool $final = true, bool $strict = true): array
    {
        $errors = [];
        foreach ($lines as $line) {
            if ($held = Domain::held($line['domain'])->first()) {
                $errors[$line['domain']] = self::heldMessage($held, $user);
            }
        }

        $register = array_values(array_filter($lines, fn ($l) => $l['action'] === 'register' && ! isset($errors[$l['domain']])));
        foreach ($register ? $this->availability->checkMany(array_column($register, 'domain'), fresh: $final) : [] as $result) {
            $name = $result['domain'];
            if ($result['status'] === DomainAvailability::STATUS_REGISTERED) {
                $errors[$name] = "{$name} is already registered, so it cannot be ordered again. Choose another name, or transfer it to us if it is yours.";
            } elseif ($strict && $result['status'] !== DomainAvailability::STATUS_AVAILABLE) {
                $errors[$name] = "We could not confirm that {$name} is free, because its registry did not answer. Try again in a minute, or contact our sales team.";
            }
        }

        return $errors;
    }

    public static function heldMessage(Domain $held, ?User $user): string
    {
        return $user && $held->user_id === $user->id
            ? "{$held->name} is already in your account, so it cannot be ordered again. Open Domains in your client area to manage or renew it."
            : "{$held->name} is already on an account with us, so it cannot be ordered again.";
    }
}
