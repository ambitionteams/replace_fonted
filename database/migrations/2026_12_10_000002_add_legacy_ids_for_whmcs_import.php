<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lets whmcs:import upsert invoice lines and ticket replies, so re-running it never duplicates them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->unsignedBigInteger('legacy_whmcs_item_id')->nullable()->unique()->after('meta');
        });
        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->unsignedBigInteger('legacy_whmcs_reply_id')->nullable()->unique()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropUnique(['legacy_whmcs_item_id']);
            $table->dropColumn('legacy_whmcs_item_id');
        });
        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->dropUnique(['legacy_whmcs_reply_id']);
            $table->dropColumn('legacy_whmcs_reply_id');
        });
    }
};
