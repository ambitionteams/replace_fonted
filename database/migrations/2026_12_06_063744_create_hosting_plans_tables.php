<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hosting_plans', function (Blueprint $table) {
            $table->id();
            $table->string('group', 32)->index();         // shared, wordpress, cloud, vps, ai, reseller, email, ssl
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('tagline')->nullable();
            $table->json('specs')->nullable();            // key => value, for comparison tables
            $table->json('features')->nullable();         // list of strings
            $table->string('default_cycle', 16)->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            // Reference to the legacy WHMCS tblproducts.id, filled by `php artisan whmcs:import` (Phase 5).
            $table->unsignedInteger('legacy_whmcs_pid')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('hosting_plan_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hosting_plan_id')->constrained()->cascadeOnDelete();
            $table->string('currency_code', 3);
            $table->string('billing_cycle', 16);           // App\Enums\BillingCycle
            $table->decimal('price', 12, 2);               // TOTAL charged for the first term of this cycle
            $table->decimal('renewal_price', 12, 2);       // TOTAL charged on each renewal of this cycle
            $table->decimal('list_price', 12, 2)->nullable(); // TOTAL "was" price for strike-through
            $table->decimal('setup_fee', 12, 2)->default(0);
            $table->timestamps();

            $table->unique(['hosting_plan_id', 'currency_code', 'billing_cycle'], 'plan_currency_cycle_unique');
            $table->foreign('currency_code')->references('code')->on('currencies')->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosting_plan_prices');
        Schema::dropIfExists('hosting_plans');
    }
};
