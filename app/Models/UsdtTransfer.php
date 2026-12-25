<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A USDT transfer to one of our addresses, as read from the public chain. */
class UsdtTransfer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:6', 'sent_at' => 'datetime'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(UsdtPayment::class, 'usdt_payment_id');
    }

    /** At least two decimals, no idle zeros behind them. */
    public static function plain(string|float $amount): string
    {
        [$int, $dec] = array_pad(explode('.', (string) $amount), 2, '');

        return $int.'.'.str_pad(rtrim($dec, '0'), 2, '0');
    }
}
