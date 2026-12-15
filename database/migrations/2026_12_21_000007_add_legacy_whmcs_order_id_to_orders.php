<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** WHMCS orders (tblorders) imported by whmcs:import / live sync, matched on this id. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('legacy_whmcs_order_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['legacy_whmcs_order_id']);
            $table->dropColumn('legacy_whmcs_order_id');
        });
    }
};
