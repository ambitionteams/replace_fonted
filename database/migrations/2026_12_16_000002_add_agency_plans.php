<?php

use App\Models\HostingPlan;
use App\Services\Pricing\CatalogCompiler;
use App\Services\Pricing\PricingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agency hosting is sold again (owner, 2026-12-10) with new plans: Starter / Growth / Power / Enterprise at
 * ₹2,325 / ₹4,650 / ₹9,300 / ₹18,600 a month (config/ambition_pricing.php, group "agency").
 * On an already seeded database (production) this adds or updates ONLY the agency plans and their prices from the seed,
 * so no other price edited in /admin/pricing is touched. The old 2026 agency plans were retired, so their old prices are
 * replaced. On a fresh database (no plans yet) PricingSeeder inserts the whole catalogue instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hosting_plans') || ! DB::table('hosting_plans')->exists()) {
            return;
        }

        $catalog = app(CatalogCompiler::class)->fromConfig();
        $plans = array_filter($catalog['plans'], fn (array $p) => ($p['group'] ?? null) === 'agency');

        DB::transaction(function () use ($plans) {
            foreach ($plans as $slug => $p) {
                $plan = HostingPlan::updateOrCreate(['slug' => $slug], [
                    'group' => $p['group'],
                    'name' => $p['name'],
                    'tagline' => $p['tagline'],
                    'specs' => $p['specs'],
                    'features' => $p['features'],
                    'resources' => $p['resources'] ?: null,
                    'free_domain' => $p['free_domain'],
                    'default_cycle' => $p['default_cycle'],
                    'is_featured' => $p['featured'],
                    'is_active' => true,
                    'sort_order' => $p['sort'],
                ]);

                $kept = [];
                foreach ($p['prices'] as $cycle => $byCurrency) {
                    foreach ($byCurrency as $code => $row) {
                        $kept[] = $plan->prices()->updateOrCreate(
                            ['currency_code' => $code, 'billing_cycle' => $cycle],
                            ['price' => $row['price'], 'renewal_price' => $row['renewal'], 'list_price' => $row['list'], 'setup_fee' => $row['setup']],
                        )->id;
                    }
                }
                $plan->prices()->whereNotIn('id', $kept)->delete();
            }
        });

        try {
            PricingService::flush();
        } catch (\Throwable) {
            // cache not reachable during deploy: it expires on its own (cache_ttl)
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hosting_plans')) {
            HostingPlan::where('group', 'agency')->update(['is_active' => false]);
        }
    }
};
