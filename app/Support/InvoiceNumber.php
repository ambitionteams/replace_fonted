<?php

namespace App\Support;

use App\Models\Invoice;

/**
 * Numbers of paid invoices (owner 2026-12-30): plain numbers like WHMCS (133818), one series for GST and normal invoices, set
 * by an admin at /{admin}/settings#invoice-number. Never set: they start in the next free lakh after the highest WHMCS invoice,
 * so a number is never used twice while WHMCS still raises invoices.
 */
final class InvoiceNumber
{
    public const KEY = 'invoice_next';

    /** GST allows at most 16 characters. */
    public const PATTERN = '~^(?=.{1,16}$)[A-Za-z0-9#][A-Za-z0-9\-_/.#]*$~';

    /** Takes the next number, inside the payment's transaction. */
    public static function take(): string
    {
        return self::sequence()->take();
    }

    public static function preview(): string
    {
        return self::sequence()->preview();
    }

    public static function set(string $next): string
    {
        return self::sequence()->set($next);
    }

    public static function isUsed(string $number, ?int $exceptId = null): bool
    {
        return Invoice::where(fn ($q) => $q->where('number', $number)
            ->when(ctype_digit($number) && strlen($number) < 10, fn ($w) => $w->orWhere('legacy_whmcs_invoice_id', (int) $number)))
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists();
    }

    private static function sequence(): NumberSequence
    {
        return new NumberSequence(self::KEY, fn (string $n) => self::isUsed($n),
            fn () => (string) ((intdiv((int) Invoice::max('legacy_whmcs_invoice_id'), 100000) + 1) * 100000 + 1));
    }
}
