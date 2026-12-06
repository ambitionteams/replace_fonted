<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 3)->unique();          // ISO 4217: INR, USD
            $table->string('name');
            $table->string('symbol', 8);
            $table->string('locale', 10)->default('en_IN'); // used for number formatting
            $table->unsignedTinyInteger('decimals')->default(2);
            // Multiplier from the default currency (default currency = 1).
            // Only used when a plan/TLD has no explicit price row for this currency.
            $table->decimal('exchange_rate', 18, 8)->default(1);
            $table->string('tax_label')->nullable();      // e.g. "+18% GST"
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('currencies');
    }
};
