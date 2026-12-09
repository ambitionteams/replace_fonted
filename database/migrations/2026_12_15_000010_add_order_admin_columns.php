<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WHMCS-style orders module: the IP the order came from, the staff member who placed it (admin "Add new order"),
 * and when / by whom it was accepted. orders.status gains "active" (accepted) and "fraud" next to pending / paid / cancelled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('ip_address', 45)->nullable();
            $table->foreignId('placed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropConstrainedForeignId('placed_by_id');
            $table->dropConstrainedForeignId('accepted_by_id');
            $table->dropColumn(['ip_address', 'accepted_at']);
        });
    }
};
