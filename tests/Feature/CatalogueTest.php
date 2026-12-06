<?php

namespace Tests\Feature;

use App\Services\Pricing\PricingService;
use Database\Seeders\PricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The live ambitionhost.in lineup: groups, monthly base rates with 20% / 35% term savings, VPS range, old .php URLs. */
class CatalogueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PricingSeeder::class);
    }

    /** [slug, monthly, yearly total, yearly renewal total] exactly as https://www.ambitionhost.in lists them (2026-12-06). */
    public static function livePrices(): array
    {
        return [
            ['unlimited-seed', 29, 348, 348], ['unlimited-apex', 175, 2100, 2100],
            ['shared-starter', 59, 708, 708], ['shared-plus', 199, 2388, 2388], ['shared-pro', 269, 3228, 3228],
            ['cloud-power', 249, 2988, 2988], ['cloud-ultra', 375, 4500, 4500],
            ['vps-dev-usa-spark', 428, 5136, 5136], ['vps-dev-in-spark', 522, 6264, 6264], ['vps-biz-in-edge', 1249, 14988, 14988],
            ['vps-ca-maple', 599, 7188, 7188], ['vps-eu-essential', 841, 10092, 10092], ['vps-eu-infinity', 14139, 169668, 169668],
            ['managed-basic', 1500, 17988, 17988], ['managed-standard', 2000, 25188, 25188], ['managed-advanced', 3000, 35988, 35988],
            ['optimised-nano', 599, 7188, 7188], ['optimised-omega', 5999, 71988, 71988],
            ['email-starter', 99, 713, 1188], ['email-professional', 199, 1433, 2388], ['email-enterprise', 299, 2153, 3588],
        ];
    }

    public function test_plans_carry_the_live_monthly_and_yearly_prices(): void
    {
        $pricing = app(PricingService::class);
        foreach (self::livePrices() as [$slug, $monthly, $yearly, $renewal]) {
            $this->assertEquals($monthly, $pricing->quote($slug, 'monthly', 'INR')['price'], $slug);
            $this->assertEquals($yearly, $pricing->quote($slug, 'annually', 'INR')['price'], $slug);
            $this->assertEquals($renewal, $pricing->quote($slug, 'annually', 'INR')['renewal'], $slug);
            $this->assertNotContains('triennially', $pricing->cycles($slug), $slug);
        }
        $this->assertEquals(7699, $pricing->quote('agency-power', 'monthly', 'INR')['price']);
        $this->assertSame(['annually'], $pricing->cycles('workspace-business'));
        $this->assertEquals([1500, 2400], [$pricing->quote('workspace-business', 'annually', 'INR')['price'], $pricing->quote('workspace-business', 'annually', 'INR')['renewal']]);
    }

    public function test_the_live_lineup_has_every_plan(): void
    {
        $pricing = app(PricingService::class);
        $counts = ['unlimited' => 4, 'shared' => 4, 'cloud' => 3, 'vps' => 39, 'vps-managed' => 3, 'vps-optimised' => 6, 'agency' => 4, 'email' => 3, 'workspace' => 1];
        foreach ($counts as $group => $n) {
            $this->assertCount($n, $pricing->plans($group), $group);
        }
        $names = collect($pricing->plans('vps'))->pluck('name');
        foreach (['Spark (USA)', 'Scale (India)', 'Titan (USA)', 'Maple', 'Summit', 'Zenith', 'Infinity'] as $name) {
            $this->assertContains($name, $names);
        }
    }

    public function test_vps_page_filters_39_plans_by_location_and_resources(): void
    {
        $this->get(route('hosting.vps'))->assertOk()
            ->assertSee('role="tablist"', false)->assertSee('Self-Managed VPS')->assertSee('Fully Managed VPS')
            ->assertSee('name="location"', false)->assertSee('name="cpu"', false)->assertSee('name="ram"', false)->assertSee('name="disk"', false)
            ->assertSee('data-cpu="20" data-ram="64" data-disk="1000" data-location="India"', false)
            ->assertSee('Standard Managed');
    }
    public function test_new_product_pages_render(): void
    {
        $this->get(route('hosting.unlimited'))->assertOk()->assertSee('Unlimited hosting plans');
        $this->get(route('hosting.cloud'))->assertOk()->assertSee('Cloud hosting plans');
        $this->get(route('hosting.shared'))->assertOk()->assertSee('Premium hosting plans');
        $this->get(route('hosting.managed-vps'))->assertOk()->assertSee('Advanced Managed')->assertSee('Optional add-ons');
        $this->get(route('hosting.optimised-vps'))->assertOk()->assertSee('QuantumVPS');
        $this->get(route('hosting.agency'))->assertOk()->assertSee('Agency hosting plans');
        $this->get(route('email.workspace'))->assertOk()->assertSee('Google Workspace Business Email');
        $this->get(route('offers'))->assertOk()->assertSee('.com bulk pricing')->assertSee('₹571');
        $this->get(route('sales'))->assertOk()->assertSee('Talk to our sales team');
    }

    public function test_live_site_php_urls_redirect_permanently(): void
    {
        foreach (config('ambition.live_redirects') as [$path, $route, $anchor]) {
            $this->get($path)->assertStatus(301)->assertRedirect(route($route).($anchor ? "#{$anchor}" : ''));
        }
    }
}
