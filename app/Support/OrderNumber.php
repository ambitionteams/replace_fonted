<?php

namespace App\Support;

use App\Models\Order;

/**
 * Numbers of new orders (owner 2026-12-25): short and in sequence, from the "next order number" an admin sets at
 * /{admin}/settings#order-number (site_settings.order_next). It may carry text in front, e.g. "AH-1001" => AH-1001, AH-1002…
 * Never set: plain numbers going on from the highest order ID. Orders already placed (and WHMCS ones) keep their number.
 */
final class OrderNumber
{
    public const KEY = 'order_next';

    /** What staff may type: letters, digits and - _ / . #, at most 9 digits at the end. */
    public const PATTERN = '~^(?=.{1,20}$)[A-Za-z0-9#][A-Za-z0-9\-_/.#]*$~';

    /** The number the next order gets (shown in Settings; nothing is used up). */
    public static function preview(): string
    {
        return self::sequence()->preview();
    }

    /** Takes the next number, inside the order's transaction. */
    public static function take(): string
    {
        return self::sequence()->take();
    }

    public static function set(string $next): string
    {
        return self::sequence()->set($next);
    }

    private static function sequence(): NumberSequence
    {
        return new NumberSequence(self::KEY, fn (string $n) => Order::where('number', $n)->exists(), fn () => (string) ((int) Order::max('id') + 1));
    }
}
