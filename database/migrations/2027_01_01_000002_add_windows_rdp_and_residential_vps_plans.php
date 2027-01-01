<?php

use App\Models\HostingPlan;
use App\Services\Pricing\CatalogCompiler;
use App\Services\Pricing\PricingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Windows RDP (/windows-rdp, group "rdp") and Residential VPS (/residential-vps, group "residential"), owner 2027-01-01:
 * inserts ONLY the plans that are missing, with their seed prices. A plan that already exists is left as staff set it.
 * On a fresh database (no plans yet) PricingSeeder inserts the catalogue.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hosting_plans') || ! DB::table('hosting_plans')->exists()) {
            return;
        }

        $catalog = app(CatalogCompiler::class)->fromConfig();
        $missing = array_filter($catalog['plans'], fn (array $p, string $slug) => in_array($p['group'], ['rdp', 'residential'], true)
            && ! HostingPlan::where('slug', $slug)->exists(), ARRAY_FILTER_USE_BOTH);

        DB::transaction(function () use ($missing) {
            foreach ($missing as $slug => $p) {
                $plan = HostingPlan::create([
                    'slug' => $slug,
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
                foreach ($p['prices'] as $cycle => $byCurrency) {
                    foreach ($byCurrency as $code => $row) {
                        $plan->prices()->create([
                            'currency_code' => $code, 'billing_cycle' => $cycle,
                            'price' => $row['price'], 'renewal_price' => $row['renewal'], 'list_price' => $row['list'], 'setup_fee' => $row['setup'],
                        ]);
                    }
                }
            }
        });

        try {
            PricingService::flush();
        } catch (Throwable) {
            // cache not reachable during deploy: it expires on its own (cache_ttl)
        }
    }

    public function down(): void
    {
        // Plans may already be on client services: never deleted, only hidden.
        if (Schema::hasTable('hosting_plans')) {
            HostingPlan::whereIn('group', ['rdp', 'residential'])->update(['is_active' => false]);
        }
    }
};
