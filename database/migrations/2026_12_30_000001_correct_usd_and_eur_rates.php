<?php

use App\Models\Currency;
use Illuminate\Database\Migrations\Migration;

/** 1 USD was still counted as about ₹84 (owner 2026-12-30: it is ₹93+). Market rates of 28/29 Dec 2026; staff edit them at Domain pricing. */
return new class extends Migration
{
    public function up(): void
    {
        if (Currency::where('is_default', true)->value('code') !== 'INR') {
            return;
        }
        foreach (['USD' => 93.60, 'EUR' => 99.80] as $code => $inr) {
            Currency::where('code', $code)->first()?->update(['exchange_rate' => round(1 / $inr, 8)]); // the model flushes the price cache
        }
    }

    public function down(): void {}
};
