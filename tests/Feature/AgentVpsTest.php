<?php

namespace Tests\Feature;

use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use App\Services\Cart\Cart;
use App\Services\Pricing\PricingService;
use Database\Seeders\PricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** AI Agent VPS (live: ambitionhost.in/agent-hosting): 10 self-managed VPS plans, priced only through PricingService. */
class AgentVpsTest extends TestCase
{
    use RefreshDatabase;

    /** [slug, monthly INR] as listed on https://www.ambitionhost.in/agent-hosting (2026-12-09). */
    private const LIVE = [
        'agent-maple' => 799, 'agent-aurora' => 1299, 'agent-edge' => 1549, 'agent-rise' => 2549, 'agent-boost' => 3449,
        'agent-prime' => 4599, 'agent-power' => 5799, 'agent-ultra' => 7849, 'agent-titan' => 10999, 'agent-infinity' => 16549,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PricingSeeder::class);
    }

    public function test_the_seeder_adds_ten_plans_with_live_monthly_prices_and_yearly_at_twelve_months(): void
    {
        $pricing = app(PricingService::class);
        $this->assertSame(array_keys(self::LIVE), array_column($pricing->plans('agent'), 'slug'));
        foreach (self::LIVE as $slug => $monthly) {
            $this->assertEquals($monthly, $pricing->quote($slug, 'monthly', 'INR')['price'], $slug);
            $this->assertEquals($monthly * 12, $pricing->quote($slug, 'annually', 'INR')['price'], $slug);
            $this->assertSame('monthly', $pricing->defaultCycle($slug));
        }
        $this->assertSame(['cpu' => '18 vCPU', 'ram' => '96 GB RAM', 'storage' => '900 GB NVMe', 'virt' => 'Self-managed, full root'],
            HostingPlan::where('slug', 'agent-infinity')->value('resources'));

        // Idempotent on an existing database.
        $this->seed(PricingSeeder::class);
        $this->assertSame(10, HostingPlan::where('group', 'agent')->count());
    }

    public function test_page_renders_every_plan_with_live_prices_tools_steps_and_faq(): void
    {
        $res = $this->get('/ai-vps')->assertOk()
            ->assertSee('Your agents. Your workflows. Your own VPS.')
            ->assertSee('Bring the tools you love')->assertSee('Choose. Configure. Connect.')
            ->assertSee('https://docs.n8n.io/hosting/', false)->assertSee('https://hermes-agent.nousresearch.com/docs', false)
            ->assertSee('https://docs.openclaw.ai', false)->assertSee('rel="noopener"', false)
            ->assertSee('Am I buying an AI agent or a VPS?')->assertSee('"@type":"FAQPage"', false)
            ->assertSee('"@type":"Product"', false)
            ->assertSee('One-click setup on DeveloperJet'); // owner, 2026-12-10: setup links like the live page (CatalogueTest checks the URLs)

        foreach (['Maple', 'Aurora', 'Edge', 'Rise', 'Boost', 'Prime', 'Power', 'Ultra', 'Titan', 'Infinity'] as $name) {
            $res->assertSee('Get '.$name);
        }
        foreach (['₹799', '₹1,299', '₹1,549', '₹2,549', '₹3,449', '₹4,599', '₹5,799', '₹7,849', '₹10,999', '₹16,549'] as $price) {
            $res->assertSee($price);
        }
        // Owner 2026-12-18: "Get {plan}" opens the same plan size on DeveloperJet (new tab), never our cart.
        $this->assertSame(0, substr_count($res->getContent(), 'name="slug" value="agent-'));
        $html = $res->getContent();
        $this->assertSame(10, substr_count($html, 'data-partner-get='));
        $this->assertMatchesRegularExpression('#<a href="https://developerjet\.com/n8n\?[^"]*utm_content=n8n-rise&amp;plan=n8n-rise\#plan-n8n-rise"[^>]*data-partner-get#', $html);
        $this->assertMatchesRegularExpression('#<a href="https://developerjet\.com/plans\?[^"]*utm_content=titan"[^>]*data-partner-get#', $html);
        // Other plan cards still add to our cart.
        $this->get(route('hosting.vps'))->assertOk()->assertDontSee('data-partner-get', false);
    }

    public function test_page_is_in_the_menu_footer_and_sitemap(): void
    {
        $url = route('hosting.agent');
        $this->assertStringEndsWith('/ai-vps', $url);
        $this->get('/agent-hosting')->assertRedirect($url)->assertStatus(301); // live URL (owner 2026-12-18)
        $this->assertSame($url, app(PricingService::class)->groupUrl('agent'));
        $this->get('/')->assertOk()->assertSee($url, false)->assertSee('AI Agent VPS');
        $this->get(route('sitemap'))->assertOk()->assertSee($url, false);
    }

    public function test_admin_price_change_shows_on_the_page(): void
    {
        config(['admin.require_two_factor' => false]);
        $plan = HostingPlan::where('slug', 'agent-maple')->first();

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.pricing'))->assertOk()->assertSee('AI Agent VPS');
        $this->get(route('admin.pricing.plan', $plan))->assertOk()->assertSee('name="prices[INR][monthly][price]" value="799"', false);

        $this->post(route('admin.pricing.plans', 'agent'), ['plans' => [$plan->id => [
            'name' => 'Maple', 'tagline' => 'A compact starting point.', 'is_active' => '1',
            'prices' => ['INR' => ['monthly' => ['price' => '888', 'renewal' => '888'], 'annually' => ['price' => '888', 'renewal' => '888']]],
        ]]])->assertRedirect();

        $this->assertEquals(888, app(PricingService::class)->quote('agent-maple', 'monthly', 'INR')['price']);
        auth()->logout();
        $this->get(route('hosting.agent'))->assertOk()->assertSee('₹888')->assertSee('₹1,299');
    }

    public function test_add_to_cart_and_the_cart_treats_an_agent_plan_as_a_vps(): void
    {
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'agent-edge', 'cycle' => 'monthly'])->assertRedirect(route('cart.index'));
        $lines = app(Cart::class)->lines();
        $this->assertSame(['agent-edge'], array_column($lines, 'slug'));

        // A VPS without management is offered cPanel & WHM; with the management plan added, checkout is not blocked.
        $this->get(route('cart.index'))->assertOk()->assertSee('Want cPanel &amp; WHM on your VPS?', false);
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'managed-basic', 'cycle' => 'monthly'])->assertRedirect(route('cart.index'));
        $this->assertFalse(app(Cart::class)->needsServer(app(Cart::class)->lines()));
        $this->get(route('cart.index'))->assertDontSee('Choose the VPS for your management plan')->assertSee('Continue to checkout');
    }

    public function test_an_existing_agent_vps_lets_a_client_buy_management_alone_and_shows_as_a_server(): void
    {
        $owner = User::factory()->billedIn('27')->create();
        $service = Service::create([
            'user_id' => $owner->id, 'plan_slug' => 'agent-rise', 'group' => 'agent', 'cycle' => 'monthly', 'status' => 'active',
            'currency' => 'INR', 'recurring_amount' => 2549, 'activated_at' => now(), 'next_due_at' => now()->addMonth(),
        ]);
        $this->assertTrue($service->isServer());

        $this->actingAs($owner);
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'managed-standard', 'cycle' => 'monthly'])->assertRedirect(route('cart.index'));
        $this->get(route('checkout'))->assertOk();
        $this->assertSame(0, Invoice::count());
    }
}
