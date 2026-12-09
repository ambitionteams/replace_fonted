<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Order alerts: when the team was told about the order / its payment, and the "not active yet" reminder cadence. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('alerted_at')->nullable();
            $table->timestamp('paid_alerted_at')->nullable();
            $table->timestamp('last_reminded_at')->nullable();
            $table->unsignedInteger('reminder_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['alerted_at', 'paid_alerted_at', 'last_reminded_at', 'reminder_count']);
        });
    }
};
