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
        $this->get(route('hosting.ai'))
            ->assertOk()
            ->assertSee('data-currency="INR"', false)
            ->assertSee('₹1,199')          // AI Starter annual, per month
            ->assertSee('+18% GST');
    }

    public function test_cookie_switches_currency_server_side(): void
    {
        $this->withUnencryptedCookie('ah_currency', 'USD')
            ->get(route('hosting.ai'))
            ->assertSee('data-currency="USD"', false)
            ->assertSee('$23.99');
    }

    public function test_no_js_switch_route_sets_cookie_and_session(): void
    {
        $this->get(route('currency.switch', 'usd'))
            ->assertRedirect()
            ->assertCookie('ah_currency', 'USD', false)
            ->assertSessionHas('currency', 'USD');

        $this->get(route('currency.switch', 'EUR'))->assertNotFound();
    }

    public function test_add_plan_to_cart_uses_server_price(): void
    {
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'ai-builder', 'cycle' => 'annually'])
            ->assertRedirect(route('cart.index'));

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('AI Hosting')->assertSee('AI Builder')
            ->assertSee('₹27,588.00');   // 2,299 x 12
    }

    public function test_cart_rejects_unknown_plan_and_cycle(): void
    {
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'nope'])->assertSessionHasErrors('slug');
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'workspace-business', 'cycle' => 'monthly'])->assertSessionHasErrors('cycle');
    }

    public function test_add_domain_to_cart(): void
    {
        $this->postJson(route('cart.add'), ['type' => 'domain', 'domain' => 'https://www.MyBrand.co.in/', 'years' => 2])
            ->assertOk()->assertJson(['count' => 1]);

        $this->get(route('cart.index'))->assertSee('mybrand.co.in')->assertSee('₹1,248'); // 599 + 649 (live .co.in register + renew)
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
