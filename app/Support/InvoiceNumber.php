<?php

namespace App\Support;

use App\Models\Invoice;
use Illuminate\Support\Carbon;

/**
 * Numbers of paid invoices (owner 2026-12-30), set by an admin at /{admin}/settings#invoice-number. Two series, so the GST
 * series has no gaps:
 *   normal invoice (client without a GSTIN): plain numbers like WHMCS. They start in the next free lakh after the highest
 *     WHMCS invoice, so a number is never used twice while WHMCS still raises invoices.
 *   GST invoice (client with a GSTIN): "AH/2026-27/00001" per financial year, or the series staff set.
 */
final class InvoiceNumber
{
    public const KEY = 'invoice_next';

    public const GST_KEY = 'gst_invoice_next';

    /** GST allows at most 16 characters. */
    public const PATTERN = '~^(?=.{1,16}$)[A-Za-z0-9#][A-Za-z0-9\-_/.#]*$~';

    /** Takes the next number, inside the payment's transaction. */
    public static function take(bool $gst): string
    {
        return $gst && ! self::sequence(true)->saved() ? self::ofYear() : self::sequence($gst)->take();
    }

    public static function preview(bool $gst): string
    {
        return $gst && ! self::sequence(true)->saved() ? self::ofYear() : self::sequence($gst)->preview();
    }

    /** Empty GST number = back to the yearly series. */
    public static function set(bool $gst, ?string $next): string
    {
        if ($gst && blank($next)) {
            self::sequence(true)->forget();
        } else {
            self::sequence($gst)->set((string) $next);
        }

        return self::preview($gst);
    }

    /** True while GST invoices use the yearly series (AH/2026-27/00001). */
    public static function gstIsYearly(): bool
    {
        return self::sequence(true)->saved() === null;
    }

    public static function isUsed(string $number, ?int $exceptId = null): bool
    {
        return Invoice::where(fn ($q) => $q->where('number', $number)
            ->when(ctype_digit($number) && strlen($number) < 10, fn ($w) => $w->orWhere('legacy_whmcs_invoice_id', (int) $number)))
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists();
    }

    /** "AH/2026-27/00001": sequential per Indian financial year (April to March). */
    public static function ofYear(?Carbon $at = null): string
    {
        $at ??= now('Asia/Kolkata');
        $start = $at->month >= 4 ? $at->year : $at->year - 1;
        $prefix = config('billing.invoice_prefix').'/'.$start.'-'.substr((string) ($start + 1), 2).'/';
        $last = Invoice::where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 5, '0', STR_PAD_LEFT);
    }

    private static function sequence(bool $gst): NumberSequence
    {
        return new NumberSequence($gst ? self::GST_KEY : self::KEY, fn (string $n) => self::isUsed($n),
            fn () => $gst ? self::ofYear() : (string) ((intdiv((int) Invoice::max('legacy_whmcs_invoice_id'), 100000) + 1) * 100000 + 1));
    }
}
