<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Support\Facades\DB;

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
        return self::free(self::saved() ?? self::start());
    }

    /** Takes the next number. Call inside the order's transaction: the row lock keeps two checkouts apart. */
    public static function take(): string
    {
        DB::table('site_settings')->insertOrIgnore(['key' => self::KEY, 'value' => self::start(), 'created_at' => now(), 'updated_at' => now()]);
        $row = DB::table('site_settings')->where('key', self::KEY)->lockForUpdate()->value('value');
        $number = self::free((string) $row);
        // Straight to the table: a model save would flush the brand cache at every order.
        DB::table('site_settings')->where('key', self::KEY)->update(['value' => self::after($number), 'updated_at' => now()]);

        return $number;
    }

    /** Saves the number the next order starts from. Text without digits at the end goes on from the current count. */
    public static function set(string $next): string
    {
        $next = trim($next);
        if (! preg_match('/\d$/', $next)) {
            $next .= self::parts(self::preview())[1];
        }
        DB::table('site_settings')->updateOrInsert(['key' => self::KEY], ['value' => $next, 'updated_at' => now()]);

        return self::preview();
    }

    private static function saved(): ?string
    {
        return DB::table('site_settings')->where('key', self::KEY)->value('value');
    }

    private static function start(): string
    {
        return (string) ((int) Order::max('id') + 1);
    }

    /** Goes past numbers already in use (an old order, or one that came from WHMCS). */
    private static function free(string $number): string
    {
        while (Order::where('number', $number)->exists()) {
            $number = self::after($number);
        }

        return $number;
    }

    private static function after(string $number): string
    {
        [$text, $digits] = self::parts($number);

        return $text.str_pad((string) ((int) $digits + 1), strlen($digits), '0', STR_PAD_LEFT);
    }

    /** @return array{0: string, 1: string} the text and the digits at the end */
    private static function parts(string $number): array
    {
        preg_match('/^(.*?)(\d{1,9})$/', $number, $m);

        return [$m[1] ?? $number, $m[2] ?? '0'];
    }
}
