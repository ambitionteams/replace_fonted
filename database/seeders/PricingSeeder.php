<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\DomainTld;
use App\Models\HostingPlan;
use App\Services\Pricing\CatalogCompiler;
use App\Services\Pricing\PricingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds currencies, hosting plans (+ prices) and TLDs (+ prices) from
 * config/ambition_pricing.php. Idempotent: re-running updates rows by code/slug/tld.
 *
 *   php artisan db:seed --class=PricingSeeder
 */
class PricingSeeder extends Seeder
{
    /** Slugs earlier versions of this seed created and the live-site catalogue (2026-12) replaced. */
    private const RETIRED_PLANS = [
        'shared-business', 'cloud-startup', 'cloud-pro', 'cloud-enterprise', 'email-business',
        'vps-1', 'vps-2', 'vps-3', 'vps-4', 'vps-5', 'vps-6', 'vps-7', 'vps-8', 'vps-9', 'vps-10', 'vps-11',
        'managed-2', 'managed-4', 'managed-4x', 'managed-8', 'managed-16', 'managed-32',
        'vps-eu-essential', 'vps-eu-advance', 'vps-eu-growth', 'vps-eu-elevate', 'vps-eu-pinnacle', 'vps-eu-zenith',
        'vps-eu-pulse', 'vps-eu-accelerate', 'vps-eu-turbo', 'vps-eu-velocity', 'vps-eu-apex', 'vps-eu-infinity',
        // WHM reseller, Optimised VPS and SSL certificates are no longer sold (2026-12): their pages 301 elsewhere.
        // Agency is sold again (owner, 2026-12-10, new plans): its slugs are back in the catalogue, so they are not retired.
        'ssl-dv', 'ssl-wildcard', 'ssl-ov', 'ssl-ev',
        'optimised-nano', 'optimised-micro', 'optimised-quantum', 'optimised-fusion', 'optimised-hyper', 'optimised-omega',
        'reseller-starter', 'reseller-pro', 'reseller-agency',
        // AI Hosting: its page was retired on 2026-12-12 (/ai-hosting 301 -> AI Agent VPS), so its plans are no longer sold.
        'ai-starter', 'ai-builder', 'ai-scale',
    ];

    public function run(CatalogCompiler $compiler): void
    {
        $catalog = $compiler->fromConfig();

        DB::transaction(function () use ($catalog) {
            foreach ($catalog['currencies'] as $code => $c) {
                Currency::updateOrCreate(['code' => $code], [
                    'name' => $c['name'],
                    'symbol' => $c['symbol'],
                    'locale' => $c['locale'],
                    'decimals' => $c['decimals'],
                    'exchange_rate' => $c['exchange_rate'],
                    'tax_label' => $c['tax_label'],
                    'is_default' => $c['is_default'],
                    'is_active' => true,
                    'sort_order' => $c['sort_order'],
                ]);
            }

            foreach ($catalog['plans'] as $slug => $p) {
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

                // The seed owns these prices: a currency or cycle it no longer lists (e.g. an old USD row) is removed,
                // so that currency is converted from the default with the exchange rate instead of showing a stale price.
                $kept = [];
                foreach ($p['prices'] as $cycle => $byCurrency) {
                    foreach ($byCurrency as $code => $row) {
                        $kept[] = $plan->prices()->updateOrCreate(
                            ['currency_code' => $code, 'billing_cycle' => $cycle],
                            [
                                'price' => $row['price'],
                                'renewal_price' => $row['renewal'],
                                'list_price' => $row['list'],
                                'setup_fee' => $row['setup'],
                            ],
                        )->id;
                    }
                }
                $plan->prices()->whereNotIn('id', $kept)->delete();
            }

            // Plans from earlier seeds that the catalogue no longer sells: hidden from the shop, kept for existing services.
            HostingPlan::whereIn('slug', self::RETIRED_PLANS)->whereNotIn('slug', array_keys($catalog['plans']))->update(['is_active' => false]);

            foreach ($catalog['tlds'] as $tld => $t) {
                $model = DomainTld::updateOrCreate(['tld' => $tld], [
                    'category' => $t['category'],
                    'is_featured' => $t['featured'],
                    'is_promo' => $t['promo'],
                    'min_years' => $t['min_years'],
                    'max_years' => $t['max_years'],
                    'is_active' => true,
                    'sort_order' => $t['sort'],
                ]);

                $kept = [];
                foreach ($t['prices'] as $code => $row) {
                    $kept[] = $model->prices()->updateOrCreate(['currency_code' => $code], $row)->id;
                }
                $model->prices()->whereNotIn('id', $kept)->delete();
            }
        });

        PricingService::flush();
    }
}
