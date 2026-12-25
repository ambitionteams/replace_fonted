<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** USDT (BEP20 / TRC20) payments, confirmed from the public chain (owner 2026-12-25). */
return new class extends Migration
{
    public function up(): void
    {
        // What a client was asked to send: every open request has its own exact amount, which is how a transfer finds it.
        Schema::create('usdt_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete(); // null = add to the wallet
            $table->string('network', 10);                                              // bep20 | trc20
            $table->string('address', 64);                                              // our address when it was asked
            $table->decimal('amount', 18, 6);                                           // USDT, exact
            $table->decimal('credit_amount', 12, 2);                                    // worth in credit_currency, fixed now
            $table->string('credit_currency', 3);
            $table->string('status', 12)->default('waiting');                           // waiting | review | expired | confirmed | rejected
            $table->string('open_key', 60)->nullable()->unique();                       // network:amount while a transfer may still match
            $table->unsignedBigInteger('review_transfer_id')->nullable();
            $table->string('tx_hash', 80)->nullable()->index();
            $table->decimal('received', 24, 6)->nullable();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        // Every USDT transfer seen on our addresses, once.
        Schema::create('usdt_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('network', 10);
            $table->string('tx_hash', 80);
            $table->unsignedInteger('log_index')->default(0);
            $table->string('from_address', 64);
            $table->string('to_address', 64);
            $table->decimal('amount', 24, 6);
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('usdt_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['network', 'tx_hash', 'log_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usdt_transfers');
        Schema::dropIfExists('usdt_payments');
    }
};
