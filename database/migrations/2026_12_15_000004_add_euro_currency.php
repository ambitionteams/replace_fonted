<?php

use App\Services\Pricing\PricingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the Euro to an already seeded catalogue (production), without touching any price.
 * EUR prices are auto-converted from the default currency with the exchange rate until staff set explicit
 * EUR prices at /admin/pricing. On a fresh database (no currencies yet) PricingSeeder inserts it instead,
 * so the config fallback is never shadowed by a lone EUR row.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('currencies') || ! DB::table('currencies')->exists() || DB::table('currencies')->where('code', 'EUR')->exists()) {
            return;
        }

        $eur = config('ambition_pricing.currencies.EUR');
        if (! $eur) {
            return;
        }

        DB::table('currencies')->insert([
            'code' => 'EUR',
            'name' => $eur['name'],
            'symbol' => $eur['symbol'],
            'locale' => $eur['locale'],
            'decimals' => $eur['decimals'],
            'exchange_rate' => $eur['exchange_rate'],
            'tax_label' => $eur['tax_label'],
            'is_default' => false,
            'is_active' => true,
            'sort_order' => $eur['sort_order'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The compiled catalogue is cached; a raw insert does not fire the model's flush.
        try {
            PricingService::flush();
        } catch (\Throwable) {
            // cache not reachable during deploy: it expires on its own (cache_ttl)
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('currencies')) {
            foreach (['hosting_plan_prices', 'domain_tld_prices'] as $prices) {
                if (Schema::hasTable($prices)) {
                    DB::table($prices)->where('currency_code', 'EUR')->delete();
                }
            }
            DB::table('currencies')->where('code', 'EUR')->where('is_default', false)->delete();
        }
    }
};
