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

                foreach ($p['prices'] as $cycle => $byCurrency) {
                    foreach ($byCurrency as $code => $row) {
                        $plan->prices()->updateOrCreate(
                            ['currency_code' => $code, 'billing_cycle' => $cycle],
                            [
                                'price' => $row['price'],
                                'renewal_price' => $row['renewal'],
                                'list_price' => $row['list'],
                                'setup_fee' => $row['setup'],
                            ],
                        );
                    }
                }
            }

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

                foreach ($t['prices'] as $code => $row) {
                    $model->prices()->updateOrCreate(['currency_code' => $code], $row);
                }
            }
        });

        PricingService::flush();
    }
}
