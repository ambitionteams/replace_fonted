<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WHMCS-style amounts on services and domains: the first payment (what the first invoice charged, after promo)
 * next to the existing recurring amount. Backfilled from recurring_amount for existing rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->decimal('first_payment_amount', 12, 2)->nullable()->after('recurring_amount');
        });
        Schema::table('domains', function (Blueprint $table) {
            $table->decimal('first_payment_amount', 12, 2)->nullable()->after('recurring_amount');
        });
        DB::table('services')->whereNull('first_payment_amount')->update(['first_payment_amount' => DB::raw('recurring_amount')]);
        DB::table('domains')->whereNull('first_payment_amount')->update(['first_payment_amount' => DB::raw('recurring_amount')]);
    }

    public function down(): void
    {
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('first_payment_amount'));
        Schema::table('domains', fn (Blueprint $table) => $table->dropColumn('first_payment_amount'));
    }
};
