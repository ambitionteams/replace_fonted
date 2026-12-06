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

    public function test_core_groups_save_twenty_and_thirty_five_percent_on_longer_terms(): void
    {
        $pricing = app(PricingService::class);
        foreach (['unlimited', 'shared', 'cloud', 'email', 'vps', 'vps-managed'] as $group) {
            $this->assertNotEmpty($pricing->plans($group), $group);
            foreach ($pricing->plans($group) as $plan) {
                $this->assertSame('monthly', $pricing->defaultCycle($plan['slug']));
                $this->assertSame(0, $pricing->quote($plan['slug'], 'monthly', 'INR')['savings_percent']);
                $this->assertSame(20, $pricing->quote($plan['slug'], 'annually', 'INR')['savings_percent'], $plan['slug']);
                $this->assertSame(35, $pricing->quote($plan['slug'], 'triennially', 'INR')['savings_percent'], $plan['slug']);
            }
        }
        $this->assertEquals(29, $pricing->quote('unlimited-seed', 'monthly', 'INR')['per_unit']);
        $this->assertEquals(428, $pricing->quote('vps-1', 'monthly', 'INR')['per_unit']);
    }

    public function test_vps_range_runs_from_one_vcpu_two_gb_to_thirty_two_vcpu_one_twenty_eight_gb(): void
    {
        $specs = collect(app(PricingService::class)->plans('vps'))->pluck('specs');
        $this->assertSame(['1 vCPU', '2 GB'], [$specs->first()['cpu'], $specs->first()['ram']]);
        $this->assertSame(['32 vCPU', '128 GB'], [$specs->last()['cpu'], $specs->last()['ram']]);

        $this->get(route('hosting.vps'))->assertOk()
            ->assertSee('role="tablist"', false)->assertSee('Unmanaged KVM VPS')->assertSee('Fully Managed VPS')
            ->assertSee('name="cpu"', false)->assertSee('name="ram"', false)->assertSee('name="disk"', false)
            ->assertSee('data-cpu="32" data-ram="128"', false);
    }

    public function test_new_product_pages_render(): void
    {
        $this->get(route('hosting.unlimited'))->assertOk()->assertSee('Unlimited hosting plans');
        $this->get(route('hosting.cloud'))->assertOk()->assertSee('Cloud hosting plans');
        $this->get(route('hosting.shared'))->assertOk()->assertSee('Premium hosting plans');
    }

    public function test_live_site_php_urls_redirect_permanently(): void
    {
        foreach (config('ambition.live_redirects') as [$path, $route, $anchor]) {
            $this->get($path)->assertStatus(301)->assertRedirect(route($route).($anchor ? "#{$anchor}" : ''));
        }
    }
}
