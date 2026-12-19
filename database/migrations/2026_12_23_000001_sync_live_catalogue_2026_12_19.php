<?php

use App\Models\DomainTld;
use App\Models\HostingPlan;
use App\Services\Pricing\CatalogCompiler;
use App\Services\Pricing\PricingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner 2026-12-19: match ambitionhost.in. Adds the Business SSD VPS plans and the .ca / .health / .it extensions, and moves
 * the Europe VPS and .shop / .tech / .co prices to the live figures. Pricing stays admin-driven: a price is changed only
 * while it still holds the old seed value (a price staff already edited in the admin is left alone). A fresh database
 * (no plans yet) is skipped: the PricingSeeder builds it from config.
 */
return new class extends Migration
{
    /** slug => old monthly INR price from the earlier seed. */
    private const PLAN_PRICES = [
        'vps-eu-std-essential' => 841, 'vps-eu-std-advance' => 1260, 'vps-eu-std-growth' => 2274,
        'vps-eu-std-elevate' => 4050, 'vps-eu-std-pinnacle' => 5993, 'vps-eu-std-zenith' => 7858,
        'vps-eu-pro-accelerate' => 2828, 'vps-eu-pro-turbo' => 5008, 'vps-eu-pro-velocity' => 8409,
        'vps-eu-pro-apex' => 11299, 'vps-eu-pro-infinity' => 14139,
    ];

    /** tld => old INR register price from the earlier seed. */
    private const TLD_PRICES = ['shop' => 149, 'tech' => 399, 'co' => 399];

    private const NEW_TLDS = ['ca', 'health', 'it'];

    public function up(): void
    {
        if (! HostingPlan::query()->exists()) {
            return;
        }
        $catalog = app(CatalogCompiler::class)->fromConfig();

        DB::transaction(function () use ($catalog) {
            foreach ($catalog['plans'] as $slug => $p) {
                $plan = HostingPlan::where('slug', $slug)->first();
                if (! $plan && str_starts_with($slug, 'vps-bizssd-')) {
                    $plan = HostingPlan::create([
                        'slug' => $slug, 'group' => $p['group'], 'name' => $p['name'], 'tagline' => $p['tagline'],
                        'specs' => $p['specs'], 'features' => $p['features'], 'resources' => $p['resources'] ?: null,
                        'free_domain' => $p['free_domain'], 'default_cycle' => $p['default_cycle'],
                        'is_featured' => $p['featured'], 'is_active' => true, 'sort_order' => $p['sort'],
                    ]);
                    $this->writePlanPrices($plan, $p['prices']);

                    continue;
                }
                if ($plan && isset(self::PLAN_PRICES[$slug])) {
                    $monthly = $plan->prices()->where('currency_code', 'INR')->where('billing_cycle', 'monthly')->value('price');
                    if ($monthly !== null && abs((float) $monthly - self::PLAN_PRICES[$slug]) < 0.01) {
                        $this->writePlanPrices($plan, $p['prices']);
                    }
                }
            }

            foreach ($catalog['tlds'] as $tld => $t) {
                $model = DomainTld::where('tld', $tld)->first();
                if (! $model && in_array($tld, self::NEW_TLDS, true)) {
                    $model = DomainTld::create([
                        'tld' => $tld, 'category' => $t['category'], 'is_featured' => $t['featured'], 'is_promo' => $t['promo'],
                        'min_years' => $t['min_years'], 'max_years' => $t['max_years'], 'is_active' => true, 'sort_order' => $t['sort'],
                    ]);
                    foreach ($t['prices'] as $code => $row) {
                        $model->prices()->updateOrCreate(['currency_code' => $code], $row);
                    }

                    continue;
                }
                if ($model && isset(self::TLD_PRICES[$tld]) && isset($t['prices']['INR'])) {
                    $row = $model->prices()->where('currency_code', 'INR')->first();
                    if ($row && abs((float) $row->register - self::TLD_PRICES[$tld]) < 0.01) {
                        $row->update($t['prices']['INR']);
                    }
                }
            }
        });

        PricingService::flush();
    }

    private function writePlanPrices(HostingPlan $plan, array $prices): void
    {
        foreach ($prices as $cycle => $byCurrency) {
            foreach ($byCurrency as $code => $row) {
                $plan->prices()->updateOrCreate(
                    ['currency_code' => $code, 'billing_cycle' => $cycle],
                    ['price' => $row['price'], 'renewal_price' => $row['renewal'], 'list_price' => $row['list'], 'setup_fee' => $row['setup']],
                );
            }
        }
    }

    public function down(): void
    {
        // Prices and plans are business data: nothing is removed on rollback.
    }
};
