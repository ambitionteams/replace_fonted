<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\User;

/**
 * Risk score for a new client order (owner 2026-12-15), worked out before the order is saved and kept on it
 * (orders.risk_score / risk_reasons / ip_country). It never blocks an order: staff see the score in the admin and in
 * the order alert and decide (Accept / Mark as fraud). Points come from config/fraud.php.
 */
class FraudCheck
{
    /**
     * @return array{score: int, level: string, reasons: list<string>, ip_country: ?string}
     */
    public function assess(User $user, ?string $ip, ?string $ipCountry): array
    {
        $points = (array) config('fraud.points');
        $reasons = [];
        $score = 0;
        $add = function (string $key, string $reason) use (&$score, &$reasons, $points) {
            $score += (int) ($points[$key] ?? 0);
            $reasons[] = $reason;
        };

        $billing = strtoupper((string) $user->country);
        $ipCountry = $ipCountry ? strtoupper($ipCountry) : null;
        if ($ipCountry && $billing && $ipCountry !== $billing) {
            $add('country_mismatch', "Ordered from {$this->country($ipCountry)}, billing country is {$this->country($billing)}");
        }

        $domain = strtolower((string) substr(strrchr((string) $user->email, '@') ?: '', 1));
        if ($domain !== '' && in_array($domain, (array) config('fraud.disposable_domains'), true)) {
            $add('disposable_email', "Temporary email address ({$domain})");
        }

        if (($phone = $this->digits($user->phone)) !== null) {
            $others = User::where('id', '!=', $user->id)->where('phone', 'like', '%'.substr($phone, -4))->get(['id', 'phone'])
                ->filter(fn (User $u) => $this->digits($u->phone) === $phone)->count();
            if ($others > 0) {
                $add('shared_phone', "Same phone number as {$others} other ".($others === 1 ? 'account' : 'accounts'));
            }
        }

        if ($ip) {
            $sameIp = Order::where('ip_address', $ip)->where('user_id', '!=', $user->id)->where('created_at', '>=', now()->subDays(30))
                ->distinct()->count('user_id');
            if ($sameIp > 0) {
                $add('shared_ip', "{$sameIp} other ".($sameIp === 1 ? 'account' : 'accounts').' ordered from the same IP in the last 30 days');
            }
        }

        if (Order::where('user_id', $user->id)->where('status', 'fraud')->exists()) {
            $add('past_fraud', 'An earlier order of this client was marked as fraud');
        }

        if ($user->created_at && $user->created_at->gt(now()->subMinutes(30)) && ! Order::where('user_id', $user->id)->exists()) {
            $add('new_account', 'Account made just before the order');
        }

        $score = min(100, $score);

        return ['score' => $score, 'level' => self::level($score), 'reasons' => $reasons, 'ip_country' => $ipCountry];
    }

    /** low | medium | high */
    public static function level(?int $score): string
    {
        return match (true) {
            $score === null => 'none',
            $score >= (int) config('fraud.high', 60) => 'high',
            $score >= (int) config('fraud.medium', 30) => 'medium',
            default => 'low',
        };
    }

    /** Last 10 digits (the national number), or null when too short to compare. */
    private function digits(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) >= 8 ? substr($digits, -10) : null;
    }

    private function country(string $code): string
    {
        return (string) (config('countries.'.$code) ?? $code);
    }
}
