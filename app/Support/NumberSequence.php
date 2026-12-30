<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * A running number staff can set in Settings: optional text and digits at the end ("1001", "AH-1001"), kept in
 * site_settings under $key. Used for order numbers (OrderNumber) and invoice numbers (InvoiceNumber).
 */
final class NumberSequence
{
    /** @param Closure(string): bool $used  @param Closure(): string $start the first number when nothing is saved */
    public function __construct(private readonly string $key, private readonly Closure $used, private readonly Closure $start) {}

    public function saved(): ?string
    {
        return DB::table('site_settings')->where('key', $this->key)->value('value') ?: null;
    }

    /** The number that comes next (nothing is used up). */
    public function preview(): string
    {
        return $this->free($this->saved() ?? ($this->start)());
    }

    /** Takes the next number. Call inside a transaction: the row lock keeps two requests apart. */
    public function take(): string
    {
        // An upsert, not insertOrIgnore: that one takes only a shared lock on the row, and two payments at once then block each other (deadlock).
        DB::table('site_settings')->upsert([['key' => $this->key, 'value' => ($this->start)(), 'created_at' => now(), 'updated_at' => now()]], ['key'], ['updated_at']);
        $number = $this->free((string) DB::table('site_settings')->where('key', $this->key)->lockForUpdate()->value('value'));
        // Straight to the table: a model save would flush the brand cache every time.
        DB::table('site_settings')->where('key', $this->key)->update(['value' => self::after($number), 'updated_at' => now()]);

        return $number;
    }

    /** Saves the number to go on from. Text without digits at the end goes on from the current count. */
    public function set(string $next): string
    {
        $next = trim($next);
        if (! preg_match('/\d$/', $next)) {
            $next .= self::parts($this->preview())[1];
        }
        DB::table('site_settings')->updateOrInsert(['key' => $this->key], ['value' => $next, 'updated_at' => now()]);

        return $this->preview();
    }

    /** Goes past numbers already in use. */
    private function free(string $number): string
    {
        while (($this->used)($number)) {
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
