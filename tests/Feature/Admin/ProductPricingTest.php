<?php

namespace Tests\Feature\Admin;

use App\Models\HostingPlan;
use App\Models\Server;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\Pricing\PricingService;
use Tests\Feature\Billing\BillingTestCase;

/** Products & pricing like WHMCS (owner 2026-12-14): product list, one page per plan with Set-up (manual / automatic). */
class ProductPricingTest extends BillingTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        $this->admin = User::factory()->create(['role' => 'admin', 'staff_role_id' => StaffRole::where('slug', 'administrator')->value('id')]);
    }

    public function test_the_list_shows_sold_groups_without_ai_hosting_and_each_plans_set_up(): void
    {
        $server = Server::create(['name' => 'CentreServer', 'module' => 'cpanel', 'hostname' => 'sgp.example.net', 'username' => 'root', 'credentials' => 'T', 'is_active' => true]);
        HostingPlan::where('slug', 'shared-plus')->update(['server_module' => 'cpanel', 'server_package' => 'ah_plus', 'server_id' => $server->id]);

        $page = $this->actingAs($this->admin)->get(route('admin.pricing'))->assertOk();
        $page->assertSee('Products &amp; pricing', false)->assertSee('Premium Hosting')->assertSee('Self-Managed VPS')
            ->assertDontSee('AI Hosting')->assertDontSee('ai-builder')
            ->assertSee('Automatic')->assertSee('cPanel / WHM · CentreServer')->assertSee('ah_plus')->assertSee('Manual')
            ->assertSee(route('admin.pricing.domains'), false);
        $this->assertNull(app(PricingService::class)->group('ai'));
    }

    public function test_automatic_set_up_needs_a_package_and_manual_clears_it(): void
    {
        $server = Server::create(['name' => 'CentreServer', 'module' => 'cpanel', 'hostname' => 'sgp.example.net', 'username' => 'root', 'credentials' => 'T',
            'is_active' => true, 'packages' => ['ah_plus', 'ah_pro']]);
        $plan = HostingPlan::where('slug', 'shared-plus')->firstOrFail();
        $this->actingAs($this->admin);

        $this->get(route('admin.pricing.plan', $plan))->assertOk()->assertSee('How is a paid order set up?')
            ->assertSee('data-packages=', false)->assertSee('CentreServer (sgp.example.net)');

        $this->put(route('admin.pricing.plan.update', $plan), ['name' => 'Plus', 'setup' => 'auto', 'server_module' => 'cpanel', 'server_id' => $server->id, 'server_package' => ''])
            ->assertSessionHasErrors('server_package');
        $this->assertNull($plan->fresh()->server_module);

        $this->put(route('admin.pricing.plan.update', $plan), [
            'name' => 'Plus', 'setup' => 'auto', 'server_module' => 'cpanel', 'server_id' => $server->id, 'server_package' => 'ah_pro', 'is_active' => '1',
            'prices' => ['INR' => ['monthly' => ['price' => '249', 'renewal' => '']]],
        ])->assertRedirect(route('admin.pricing.plan', $plan));
        $plan->refresh();
        $this->assertSame(['cpanel', $server->id, 'ah_pro'], [$plan->server_module, $plan->server_id, $plan->server_package]);
        $this->assertEquals(249, app(PricingService::class)->quote('shared-plus', 'monthly', 'INR')['price']);
        $this->get(route('admin.pricing.plan', $plan))->assertSee('<option value="ah_pro" selected', false);

        $this->put(route('admin.pricing.plan.update', $plan), ['name' => 'Plus', 'setup' => 'manual', 'server_module' => 'cpanel', 'server_id' => $server->id, 'server_package' => 'ah_pro', 'is_active' => '1'])
            ->assertRedirect();
        $plan->refresh();
        $this->assertSame([null, null, null], [$plan->server_module, $plan->server_id, $plan->server_package]);
    }

    public function test_view_only_staff_see_the_plan_but_cannot_save_it(): void
    {
        $plan = HostingPlan::where('slug', 'shared-plus')->firstOrFail();
        $role = StaffRole::create(['name' => 'Viewer', 'slug' => 'viewer', 'permissions' => ['pricing.view']]);
        $this->actingAs(User::factory()->create(['role' => 'staff', 'staff_role_id' => $role->id]));

        $this->get(route('admin.pricing'))->assertOk()->assertSee('View');
        $this->get(route('admin.pricing.plan', $plan))->assertOk()->assertDontSee('Save Plus');
        $this->get(route('admin.pricing.domains'))->assertOk();
        $this->put(route('admin.pricing.plan.update', $plan), ['name' => 'Hacked'])->assertForbidden();
        $this->assertNotSame('Hacked', $plan->fresh()->name);
    }
}
