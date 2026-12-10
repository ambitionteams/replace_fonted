<?php

use App\Models\HostingPlan;
use App\Services\Pricing\CatalogCompiler;
use App\Services\Pricing\PricingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin > Pricing & TLDs listed every plan ever seeded (old VPS, managed, optimised, reseller, SSL, …) next to the 77 the
 * site sells (owner, 2026-12-10: "remove the plans that do not exist, keep the ones that do").
 * A plan that is no longer in the catalogue (config/ambition_pricing.php) is:
 *  - deleted with its prices when no client service uses it (services.plan_slug / pending_plan_slug);
 *  - kept but taken off sale when a service still uses it, so that service renews at its own recurring amount.
 * Catalogue plans and every TLD are untouched. On a fresh database (no plans) there is nothing to do.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hosting_plans') || ! DB::table('hosting_plans')->exists()) {
            return;
        }

        $catalogue = array_keys(app(CatalogCompiler::class)->fromConfig()['plans']);
        if ($catalogue === []) {
            return; // never wipe the shop because the config could not be read
        }

        $inUse = [];
        if (Schema::hasTable('services')) {
            $inUse = DB::table('services')->pluck('plan_slug')->all();
            if (Schema::hasColumn('services', 'pending_plan_slug')) {
                $inUse = array_merge($inUse, DB::table('services')->whereNotNull('pending_plan_slug')->pluck('pending_plan_slug')->all());
            }
        }

        DB::transaction(function () use ($catalogue, $inUse) {
            $retired = HostingPlan::whereNotIn('slug', $catalogue);
            (clone $retired)->whereIn('slug', $inUse)->update(['is_active' => false]);
            (clone $retired)->whereNotIn('slug', $inUse)->get()->each(function (HostingPlan $plan) {
                $plan->prices()->delete();
                $plan->delete();
            });
        });

        try {
            PricingService::flush();
        } catch (\Throwable) {
            // cache not reachable during deploy: it expires on its own (cache_ttl)
        }
    }

    public function down(): void
    {
        // Deleted retired plans are not restored: they were not sold and no service used them.
    }
};
