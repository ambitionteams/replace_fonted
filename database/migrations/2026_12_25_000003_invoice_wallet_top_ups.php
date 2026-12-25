<?php

use App\Models\WalletTransaction;
use App\Services\Billing\WalletService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Owner 2026-12-25: funds added to a wallet have an invoice. Top-ups made before get theirs, dated as the top-up. Balances do not change. */
return new class extends Migration
{
    public function up(): void
    {
        WalletTransaction::with('user')->where('source', 'topup')->whereNull('invoice_id')->lazyById(200)
            ->each(fn (WalletTransaction $line) => DB::transaction(fn () => app(WalletService::class)->invoiceTopUp($line)));
    }

    public function down(): void
    {
        // The invoices stay: they are records of money received.
    }
};
