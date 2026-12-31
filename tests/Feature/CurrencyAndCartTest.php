<?php

namespace Tests\Feature;

use Database\Seeders\PricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CurrencyAndCartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PricingSeeder::class);
    }

    public function test_defaults_to_inr_and_renders_rupee_prices(): void
    {
        $pricing = app(\App\Services\Pricing\PricingService::class);
        $slug = $pricing->cheapestPlan('shared');
        $inr = $pricing->format($pricing->quote($slug, $pricing->defaultCycle($slug), 'INR')['per_unit'], 'INR');

        $this->get(route('hosting.shared'))
            ->assertOk()
            ->assertSee('data-currency="INR"', false)
            ->assertSee($inr)              // cheapest premium plan, per month
            ->assertDontSee('GST'); // owner: GST only at sign-up and billing address / checkout
    }

    public function test_cookie_switches_currency_server_side(): void
    {
        $pricing = app(\App\Services\Pricing\PricingService::class);
        $slug = $pricing->cheapestPlan('shared');
        $usd = $pricing->format($pricing->quote($slug, $pricing->defaultCycle($slug), 'USD')['per_unit'], 'USD');

        $this->withUnencryptedCookie('ah_currency', 'USD')
            ->get(route('hosting.shared'))
            ->assertSee('data-currency="USD"', false)
            ->assertSee($usd);
    }

    public function test_no_js_switch_route_sets_cookie_and_session(): void
    {
        $this->get(route('currency.switch', 'usd'))
            ->assertRedirect()
            ->assertCookie('ah_currency', 'USD', false)
            ->assertSessionHas('currency', 'USD');

        $this->get(route('currency.switch', 'GBP'))->assertNotFound();
    }

    public function test_add_plan_to_cart_uses_server_price(): void
    {
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'shared-plus', 'cycle' => 'annually'])
            ->assertRedirect(route('cart.index'));

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Premium Hosting')->assertSee('Plus')
            ->assertSee('₹2,388.00');   // 199 x 12
    }

    public function test_cart_rejects_unknown_plan_and_cycle(): void
    {
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'nope'])->assertSessionHasErrors('slug');
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'workspace-business', 'cycle' => 'monthly'])->assertSessionHasErrors('cycle');
    }

    public function test_gst_is_mentioned_only_at_sign_up(): void
    {
        foreach (\App\Http\Controllers\SeoController::publicRoutes() as $name) {
            $html = $this->get(route($name))->getContent();
            $this->assertStringNotContainsString('GST', strip_tags($html), $name.' mentions GST');
        }
        $this->get(route('register'))->assertSee('GSTIN');
    }

    public function test_add_domain_to_cart(): void
    {
        Http::fake(['*' => Http::response('', 404)]); // free at the registry
        $this->postJson(route('cart.add'), ['type' => 'domain', 'domain' => 'https://www.MyBrand.co.in/', 'years' => 2])
            ->assertOk()->assertJson(['count' => 1, 'cart_url' => route('cart.index'), 'checkout_url' => route('checkout')]); // Buy now goes to checkout_url

        $this->get(route('cart.index'))->assertSee('mybrand.co.in')->assertSee('₹1,198'); // 2 x 599: every year at the first-year price (owner 2026-12-15)
    }

    public function test_domain_check_uses_rdap(): void
    {
        Http::fake([
            'rdap.org/domain/taken.com' => Http::response(['ldhName' => 'taken.com'], 200),
            'rdap.org/domain/*' => Http::response([], 404),
        ]);

        $this->getJson(route('domains.check', ['domain' => 'taken.com']))
            ->assertOk()->assertJsonPath('results.0.status', 'registered');

        $res = $this->getJson(route('domains.check', ['domain' => 'freshbrand']))->assertOk();
        $this->assertSame('available', $res->json('results.0.status'));
        $this->assertGreaterThan(1, count($res->json('results')));
        $this->assertArrayHasKey('USD', $res->json('results.0.register'));

        $this->getJson(route('domains.check', ['domain' => 'bad_name!']))->assertStatus(422);
        $this->getJson(route('domains.check', ['domain' => 'thing.zzz']))->assertJsonPath('results.0.status', 'unsupported');
    }
}
