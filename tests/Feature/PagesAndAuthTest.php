<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagesAndAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PricingSeeder::class);
    }

    public function test_contact_pages_show_support_and_sales_whatsapp_and_a_ticket_link_that_asks_for_login(): void
    {
        $ticket = route('dashboard.tickets.create');
        foreach (['about', 'contact', 'sales'] as $page) {
            $this->get(route($page))->assertOk()
                ->assertSee('+91 7688855600')->assertSee('https://wa.me/917688855600', false)
                ->assertSee($ticket, false);
        }
        foreach (['about', 'contact'] as $page) {
            $this->get(route($page))->assertSee('+91 8696518872')->assertSee('https://wa.me/918696518872', false);
        }
        // Footer: ticket link on every page; legal pages carry their hero illustration.
        $this->get(route('legal.refund'))->assertOk()->assertSee('Submit a ticket')->assertSee('30-day money-back');
        $this->get($ticket)->assertRedirect(route('login'));
    }

    public function test_every_product_group_page_renders_its_plans_with_live_prices(): void
    {
        $pricing = app(\App\Services\Pricing\PricingService::class);
        foreach (array_keys(config('ambition_pricing.groups')) as $group) {
            if ($group === 'ai') { // AI Hosting page retired (owner, 2026-12-12): /ai-hosting 301s to the AI Agent VPS page
                $this->assertNull($pricing->groupUrl($group));
                continue;
            }
            $res = $this->get($pricing->groupUrl($group))->assertOk();
            foreach (config("ambition_pricing.plans.{$group}") as $plan) {
                $res->assertSee($plan['name']);
            }
            $res->assertSee('data-amounts', false);
        }
    }

    public function test_homepage_has_search_plans_and_no_whmcs_links(): void
    {
        $html = $this->get('/')->assertOk()
            ->assertSee('data-domain-search', false)
            ->assertSee('Choose your hosting plan')
            ->assertSee('₹59')                       // Premium Starter monthly (live price), from PricingService
            ->getContent();

        $this->assertDoesNotMatchRegularExpression('/cart\.php|clientarea\.php|whmcs/i', $html);
    }

    public function test_domains_page_lists_every_tld(): void
    {
        $res = $this->get(route('domains.index', ['domain' => 'mybrand']))->assertOk()->assertSee('data-autorun', false);
        foreach (array_keys(config('ambition_pricing.tlds')) as $tld) {
            $res->assertSee('data-tld-row="'.$tld.'"', false);
        }
    }

    public function test_login_logout_and_dashboard_guard(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $user = User::factory()->create(['password' => 'secret-pass']);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'secret-pass'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertSee($user->name);
        $this->get('/')->assertSee('Client area');
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();
    }
}
