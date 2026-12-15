<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fraud check (owner 2026-12-15): each client order gets a risk score 0-100 with its reasons and the visitor's IP country.
 * Win-back offers: a coupon can be limited to an audience ("no_active_service" = clients with nothing active).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedTinyInteger('risk_score')->nullable();
            $table->json('risk_reasons')->nullable();
            $table->string('ip_country', 2)->nullable();
        });
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->string('audience', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['risk_score', 'risk_reasons', 'ip_country']));
        Schema::table('promo_codes', fn (Blueprint $table) => $table->dropColumn('audience'));
    }
};
