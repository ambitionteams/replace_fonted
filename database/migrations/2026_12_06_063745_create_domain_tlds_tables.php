<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domain_tlds', function (Blueprint $table) {
            $table->id();
            $table->string('tld', 32)->unique();           // without leading dot: com, co.in
            $table->string('category', 32)->default('popular'); // popular, india, tech, new
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_promo')->default(false);
            $table->unsignedTinyInteger('min_years')->default(1);
            $table->unsignedTinyInteger('max_years')->default(10);
            $table->boolean('epp_required')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('domain_tld_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('domain_tld_id')->constrained()->cascadeOnDelete();
            $table->string('currency_code', 3);
            $table->decimal('register', 12, 2);            // per year
            $table->decimal('renew', 12, 2);               // per year
            $table->decimal('transfer', 12, 2);            // includes 1 year renewal
            $table->decimal('restore', 12, 2)->nullable(); // redemption fee
            $table->timestamps();

            $table->unique(['domain_tld_id', 'currency_code']);
            $table->foreign('currency_code')->references('code')->on('currencies')->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_tld_prices');
        Schema::dropIfExists('domain_tlds');
    }
};
