<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client wallet (credit balance, like WHMCS "credit"): staff add funds after the sales team takes payment, with a
 * mandatory transaction ID; clients pay invoices from it. Also the Personal / Business account type and the
 * 6-digit email verification code required before checkout.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('account_type', 12)->default('personal')->after('role');
            $table->string('tax_id', 40)->nullable()->after('gstin');          // VAT / tax ID outside India (GSTIN stays in gstin)
            $table->decimal('wallet_balance', 12, 2)->default(0)->after('tax_id');
            $table->string('wallet_currency', 3)->nullable()->after('wallet_balance');
            $table->string('email_code')->nullable();                           // hashed 6-digit code
            $table->timestamp('email_code_expires_at')->nullable();
            $table->unsignedTinyInteger('email_code_attempts')->default(0);
            $table->timestamp('email_code_sent_at')->nullable();
        });

        // Accounts that existed before email codes are treated as verified, so nobody is locked out of checkout.
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => DB::raw('created_at')]);

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);                                         // credit | debit
            $table->string('source', 20);                                       // topup | invoice | adjustment | refund
            $table->decimal('amount', 12, 2);                                   // always positive; type gives the sign
            $table->string('currency', 3);
            $table->decimal('balance_after', 12, 2);
            $table->string('method', 30)->nullable();                           // UPI, bank transfer, cash, …
            $table->string('reference', 120)->nullable()->index();              // payment transaction ID (required for top-ups)
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['account_type', 'tax_id', 'wallet_balance', 'wallet_currency', 'email_code', 'email_code_expires_at', 'email_code_attempts', 'email_code_sent_at']);
        });
    }
};
