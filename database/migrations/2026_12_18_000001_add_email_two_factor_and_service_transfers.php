<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email sign-in codes (client two-step: a 6-digit code mailed at every login) and the permanent log of
 * service / domain transfers between client accounts (owner, 2026-12-12).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('email_two_factor_at')->nullable()->after('two_factor_confirmed_at');
        });

        Schema::create('service_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('item_type', 20);             // service | domain
            $table->unsignedBigInteger('item_id');
            $table->string('item_label');                // snapshot: "Shared Hosting — Plus (example.com)" / "example.com"
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_email');                // snapshots, kept even if an account changes later
            $table->string('to_email');
            $table->string('status', 20)->default('pending'); // pending | accepted | declined | cancelled | expired
            $table->string('note', 500)->nullable();
            $table->string('requested_ip', 45)->nullable();
            $table->string('decided_ip', 45)->nullable();
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['item_type', 'item_id']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_transfers');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('email_two_factor_at');
        });
    }
};
