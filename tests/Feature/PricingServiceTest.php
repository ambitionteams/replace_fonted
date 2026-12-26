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
        $this->assertSame(59.0, (float) $this->pricing()->quote('shared-starter', 'annually', 'INR')['per_unit']);
    }

    public function test_reads_seeded_database_and_stores_cycle_totals(): void
    {
        $this->seed(PricingSeeder::class);
        $quote = $this->pricing()->quote('shared-starter', 'annually', 'INR');

        $this->assertSame('database', $this->pricing()->catalog()['source']);
        $this->assertEquals(708, $quote['price']);           // live yearly: 59 x 12
        $this->assertEquals(59, $quote['per_unit']);
        $this->assertSame(0, $quote['savings_percent']);

        $email = $this->pricing()->quote('email-starter', 'annually', 'INR');
        $this->assertEquals(1188, $email['price']);          // 99 x 12: no plan has a discount (owner 2026-12-26)
        $this->assertEquals(1188, $email['renewal']);
        $this->assertSame([0, null], [$email['savings_percent'], $email['list']]);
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
        $this->assertEquals(59, $this->pricing()->quote('shared-starter', 'annually', 'INR')['per_unit']);

        HostingPlanPrice::query()
            ->whereHas('plan', fn ($q) => $q->where('slug', 'shared-starter'))
            ->where(['currency_code' => 'INR', 'billing_cycle' => 'monthly'])
            ->first()->update(['price' => 45, 'renewal_price' => 45]);

        $this->assertEquals(45, $this->pricing()->quote('shared-starter', 'annually', 'INR')['per_unit']);
    }

    public function test_missing_currency_rows_are_converted_with_exchange_rate(): void
    {
        $this->seed(PricingSeeder::class);
        HostingPlanPrice::query()->where('currency_code', 'USD')->delete();
        Currency::where('code', 'USD')->first()->update(['exchange_rate' => 0.01]);

        $this->assertEquals(7.08, $this->pricing()->quote('shared-starter', 'annually', 'USD')['price']);
    }
}
