<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();          // stored upper-case
            $table->string('description')->nullable();       // shown to the client, e.g. "Diwali offer"
            $table->string('type', 8);                       // percent | fixed
            $table->decimal('value', 10, 2);                 // 10 = 10% or 10.00 in `currency`
            $table->string('currency', 3)->nullable();       // money fields are in this currency; null = any (percent only)
            $table->json('applies_to')->nullable();          // product group keys (+ "domains"); null = whole cart
            $table->decimal('min_subtotal', 10, 2)->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->boolean('once_per_client')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('promo_code_id')->nullable()->after('currency')->constrained('promo_codes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promo_code_id');
        });
        Schema::dropIfExists('promo_codes');
    }
};
