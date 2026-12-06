<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Native support tickets (replaces the WHMCS ticket desk). Staff replies arrive with the admin portal in Phase 5. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 16)->unique();
            $table->string('department', 24);
            $table->string('subject', 160);
            $table->string('priority', 8)->default('normal');   // low, normal, high
            $table->string('status', 16)->default('open');      // open, answered, customer_reply, closed
            $table->timestamp('last_reply_at')->nullable();
            $table->unsignedBigInteger('legacy_whmcs_ticket_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_staff')->default(false);
            $table->string('author_name', 120);
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_messages');
        Schema::dropIfExists('tickets');
    }
};
