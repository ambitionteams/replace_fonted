<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\HostingPlanPrice;
use App\Services\Pricing\PricingService;
use Database\Seeders\PricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingServiceTest extends TestCase
{
    use RefreshDatabase;

    private function pricing(): PricingService
    {
        return app(PricingService::class);
    }

    public function test_falls_back_to_config_when_database_is_empty(): void
    {
        $this->assertSame('config', $this->pricing()->catalog()['source']);
        $this->assertSame(38.0, (float) $this->pricing()->quote('shared-starter', 'triennially', 'INR')['per_unit']);
    }

    public function test_reads_seeded_database_and_stores_cycle_totals(): void
    {
        $this->seed(PricingSeeder::class);
        $quote = $this->pricing()->quote('shared-starter', 'triennially', 'INR');

        $this->assertSame('database', $this->pricing()->catalog()['source']);
        $this->assertEquals(1380.6, $quote['price']);        // 59 x 0.65 x 36
        $this->assertEquals(38, $quote['per_unit']);
        $this->assertEquals(59, $quote['list_per_unit']);
        $this->assertGreaterThan(0, $quote['savings_percent']);
    }

    public function test_every_plan_and_tld_has_a_price_in_every_currency(): void
    {
        $this->seed(PricingSeeder::class);
        $p = $this->pricing();

        foreach ($p->catalog()['plans'] as $slug => $plan) {
            $this->assertNotEmpty($plan['prices'], $slug);
            foreach ($plan['prices'] as $cycle => $byCurrency) {
                foreach (array_keys($p->currencies()) as $code) {
                    $this->assertArrayHasKey($code, $byCurrency, "$slug $cycle $code");
                }
            }
            $this->assertContains($p->defaultCycle($slug), $p->cycles($slug), $slug);
        }
        foreach ($p->catalog()['tlds'] as $tld => $data) {
            foreach (array_keys($p->currencies()) as $code) {
                $this->assertNotNull($data['prices'][$code]['register'] ?? null, "$tld $code");
            }
        }
    }

    public function test_admin_edit_is_visible_immediately(): void
    {
        $this->seed(PricingSeeder::class);
        $this->assertEquals(38, $this->pricing()->quote('shared-starter', 'triennially', 'INR')['per_unit']);

        HostingPlanPrice::query()
            ->whereHas('plan', fn ($q) => $q->where('slug', 'shared-starter'))
            ->where(['currency_code' => 'INR', 'billing_cycle' => 'triennially'])
            ->first()->update(['price' => 45 * 36]);

        $this->assertEquals(45, $this->pricing()->quote('shared-starter', 'triennially', 'INR')['per_unit']);
    }

    public function test_missing_currency_rows_are_converted_with_exchange_rate(): void
    {
        $this->seed(PricingSeeder::class);
        HostingPlanPrice::query()->where('currency_code', 'USD')->delete();
        Currency::where('code', 'USD')->first()->update(['exchange_rate' => 0.01]);

        $this->assertEquals(13.81, $this->pricing()->quote('shared-starter', 'triennially', 'USD')['price']);
    }
}
