<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Years a new registration can be bought for, per extension (owner 2026-12-21): prices stay per year, the cart offers
 * only these terms and adds the shortest one (e.g. .ai = 2 years). Null = every term from min_years to max_years.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domain_tlds', function (Blueprint $table) {
            $table->json('sale_years')->nullable()->after('max_years');
        });
    }

    public function down(): void
    {
        Schema::table('domain_tlds', fn (Blueprint $table) => $table->dropColumn('sale_years'));
    }
};
