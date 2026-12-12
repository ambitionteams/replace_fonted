<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transfers to an account billed in another currency (e.g. INR service -> USD account) cannot finish on their own:
 * the client asks staff (a billing ticket is opened), the recipient accepts, then staff set the new currency and
 * renewal price and complete the move (owner, 2026-12-12).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_transfers', function (Blueprint $table) {
            $table->boolean('needs_admin')->default(false)->after('status');
            $table->foreignId('ticket_id')->nullable()->after('needs_admin')->constrained()->nullOnDelete();
            $table->string('old_currency', 3)->nullable()->after('ticket_id');
            $table->decimal('old_recurring_amount', 12, 2)->nullable()->after('old_currency');
            $table->string('new_currency', 3)->nullable()->after('old_recurring_amount');
            $table->decimal('new_recurring_amount', 12, 2)->nullable()->after('new_currency');
            $table->string('admin_note', 500)->nullable()->after('new_recurring_amount');
        });
    }

    public function down(): void
    {
        Schema::table('service_transfers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ticket_id');
            $table->dropColumn(['needs_admin', 'old_currency', 'old_recurring_amount', 'new_currency', 'new_recurring_amount', 'admin_note']);
        });
    }
};
