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

    /** [slug, monthly, yearly total, yearly renewal total] yearly is always 12 x monthly (owner 2026-12-26). */
    public static function livePrices(): array
    {
        return [
            ['unlimited-seed', 29, 348, 348], ['unlimited-apex', 175, 2100, 2100],
            ['shared-starter', 59, 708, 708], ['shared-plus', 199, 2388, 2388], ['shared-pro', 269, 3228, 3228],
            ['cloud-power', 249, 2988, 2988], ['cloud-ultra', 375, 4500, 4500],
            ['vps-dev-usa-spark', 428, 5136, 5136], ['vps-dev-in-spark', 522, 6264, 6264], ['vps-biz-in-edge', 1249, 14988, 14988],
            ['vps-ca-maple', 599, 7188, 7188], ['vps-eu-std-essential', 891, 10692, 10692], ['vps-eu-pro-infinity', 14439, 173268, 173268], ['vps-bizssd-usa-core', 825, 9900, 9900],
            ['managed-basic', 1500, 18000, 18000], ['managed-standard', 2000, 24000, 24000], ['managed-advanced', 3000, 36000, 36000],
            ['email-starter', 99, 1188, 1188], ['email-professional', 199, 2388, 2388], ['email-enterprise', 299, 3588, 3588],
        ];
    }

    /** Owner 2026-12-19: the live-catalogue migration adds new plans / TLDs and moves only prices staff have not edited. */
    public function test_live_catalogue_migration_keeps_admin_edited_prices(): void
    {
        $plan = fn (string $slug) => \App\Models\HostingPlan::where('slug', $slug)->first();
        $monthly = fn (string $slug) => (float) $plan($slug)->prices()->where('currency_code', 'INR')->where('billing_cycle', 'monthly')->value('price');
        // The server as it was: old seed prices, one price edited by staff, no Business SSD plans, no .ca.
        $plan('vps-eu-std-essential')->prices()->where('currency_code', 'INR')->where('billing_cycle', 'monthly')->update(['price' => 841]);
        $plan('vps-eu-pro-turbo')->prices()->where('currency_code', 'INR')->where('billing_cycle', 'monthly')->update(['price' => 6000]);
        \App\Models\HostingPlan::where('slug', 'like', 'vps-bizssd-%')->get()->each(fn ($p) => $p->prices()->delete() || true)->each->delete();
        \App\Models\DomainTld::where('tld', 'ca')->first()->delete();
        \App\Models\DomainTld::where('tld', 'shop')->first()->prices()->where('currency_code', 'INR')->update(['register' => 149]);

        (require database_path('migrations/2026_12_23_000001_sync_live_catalogue_2026_12_19.php'))->up();

        $this->assertSame(891.0, $monthly('vps-eu-std-essential'));
        $this->assertSame(6000.0, $monthly('vps-eu-pro-turbo'));
        $this->assertSame(14, \App\Models\HostingPlan::where('slug', 'like', 'vps-bizssd-%')->count());
        $this->assertSame(825.0, $monthly('vps-bizssd-usa-core'));
        $this->assertEquals(1300, \App\Models\DomainTld::where('tld', 'ca')->first()->prices()->where('currency_code', 'INR')->value('register'));
        $this->assertEquals(159, \App\Models\DomainTld::where('tld', 'shop')->first()->prices()->where('currency_code', 'INR')->value('register'));
    }

    public function test_a_client_buys_three_months_and_a_left_over_term_price_is_ignored(): void
    {
        $pricing = app(PricingService::class);
        $plan = \App\Models\HostingPlan::where('slug', 'shared-plus')->firstOrFail();
        $monthly = $pricing->quote('shared-plus', 'monthly', 'INR')['price'];
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'shared-plus', 'cycle' => 'monthly'])->assertRedirect();
        $this->get(route('cart.index'))->assertOk()->assertSeeInOrder(['1 month', '3 months', '6 months', '12 months']);
        $id = (string) array_key_first(session('cart.items'));
        $this->post(route('cart.cycle', $id), ['cycle' => 'quarterly'])->assertSessionHasNoErrors();
        $this->assertEquals($monthly * 3, app(\App\Services\Cart\Cart::class)->summary('INR')['total']);

        $plan->prices()->create(['currency_code' => 'INR', 'billing_cycle' => 'quarterly', 'price' => 333, 'renewal_price' => 400]);
        PricingService::flush();
        $this->assertEquals([$monthly * 3, $monthly * 3], [app(PricingService::class)->quote('shared-plus', 'quarterly', 'INR')['price'], app(PricingService::class)->quote('shared-plus', 'quarterly', 'INR')['renewal']]);
        // An older 36 month price row is not sold any more (WordPress had one).
        $wp = \App\Models\HostingPlan::where('slug', 'wp-starter')->firstOrFail();
        $wp->update(['default_cycle' => 'triennially']);
        $wp->prices()->create(['currency_code' => 'INR', 'billing_cycle' => 'triennially', 'price' => 3204, 'renewal_price' => 6444]);
        PricingService::flush();
        $this->assertNotContains('triennially', app(PricingService::class)->cycles('wp-starter'));
        $this->assertSame('annually', app(PricingService::class)->defaultCycle('wp-starter'));
        $this->get(route('hosting.wordpress'))->assertOk()->assertDontSee('36 months')->assertSee('6 months');
        // Domains are sold by the year.
        $this->assertSame([1, 2], array_slice(app(PricingService::class)->tldYears('in'), 0, 2));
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
        // Hosting and VPS: 1, 3, 6 and 12 months; every term costs the monthly price x months.
        foreach (['unlimited', 'shared', 'wordpress', 'cloud', 'agency', 'vps', 'vps-managed', 'agent', 'rdp', 'residential'] as $group) {
            foreach ($pricing->plans($group) as $plan) {
                $this->assertSame(['monthly', 'quarterly', 'semiannually', 'annually'], $pricing->cycles($plan['slug']), $plan['slug']);
                foreach (['quarterly' => 3, 'semiannually' => 6, 'annually' => 12] as $cycle => $months) {
                    foreach (['INR', 'USD'] as $currency) {
                        [$q, $m] = [$pricing->quote($plan['slug'], $cycle, $currency), $pricing->quote($plan['slug'], 'monthly', $currency)];
                        $this->assertEqualsWithDelta($m['price'] * $months, $q['price'], 0.001);
                        $this->assertEqualsWithDelta($m['renewal'] * $months, $q['renewal'], 0.001);
                        $this->assertNull($q['list'], $plan['slug']);
                    }
                }
            }
        }
        $this->assertSame(['annually'], $pricing->cycles('workspace-business'));
        $this->assertEquals([1500, 2400], [$pricing->quote('workspace-business', 'annually', 'INR')['price'], $pricing->quote('workspace-business', 'annually', 'INR')['renewal']]);
    }

    /** Owner 2026-12-26: an address says what the page is, and no menu or product link carries a # part. */
    public function test_page_addresses_match_their_names_and_old_ones_redirect(): void
    {
        $pages = ['unlimited' => '/hosting/unlimited', 'shared' => '/hosting/premium', 'wordpress' => '/hosting/wordpress', 'cloud' => '/hosting/cloud', 'vps' => '/hosting/vps',
            'vps-managed' => '/hosting/managed-vps', 'agent' => '/ai-vps', 'rdp' => '/windows-rdp', 'residential' => '/residential-vps', 'agency' => '/hosting/agency', 'email' => '/business-email', 'workspace' => '/business-gmail'];
        $this->assertSame(array_keys(config('ambition_pricing.groups')), array_keys($pages));
        foreach ($pages as $group => $path) {
            $this->assertSame(url($path), app(PricingService::class)->groupUrl($group));
            $plan = array_values(app(PricingService::class)->plans($group))[0];
            $this->get($path)->assertOk()->assertSee($plan['name']); // the page really sells that group
        }
        foreach (['/hosting/shared' => '/hosting/premium', '/shared-hosting' => '/hosting/premium', '/email' => '/business-email', '/email/google-workspace' => '/business-gmail', '/pricings.php' => '/domains/pricing'] as $old => $new) {
            $this->get($old)->assertStatus(301)->assertRedirect(url($new));
        }
        $this->get('/domains/pricing')->assertOk()->assertSee('data-tld-row="com"', false);
        preg_match('/<header.*?<\/header>/s', $this->get('/')->getContent(), $header);
        $this->assertNotEmpty($header);
        $this->assertDoesNotMatchRegularExpression('/href="[^"]+#[^"]*"/', $header[0]);
    }

    /** Owner 2026-12-26: 12 months of a 2,000 plan showed 25,188 on the live site, from an old yearly price row. */
    public function test_an_old_yearly_row_or_list_price_never_shows_and_staff_type_only_the_monthly_price(): void
    {
        config(['admin.require_two_factor' => false]);
        $plan = \App\Models\HostingPlan::where('slug', 'managed-standard')->firstOrFail();
        $plan->prices()->updateOrCreate(['currency_code' => 'INR', 'billing_cycle' => 'annually'], ['price' => 25188, 'renewal_price' => 25188]);
        $mail = \App\Models\HostingPlan::where('slug', 'email-starter')->firstOrFail();
        $mail->prices()->updateOrCreate(['currency_code' => 'INR', 'billing_cycle' => 'annually'], ['price' => 713, 'renewal_price' => 1188, 'list_price' => 1188]);
        PricingService::flush();
        $this->assertEquals(24000, app(PricingService::class)->quote('managed-standard', 'annually', 'INR')['price']);
        $this->assertEquals(1188, app(PricingService::class)->quote('email-starter', 'annually', 'INR')['price']);
        $this->get(route('hosting.managed-vps'))->assertOk()->assertDontSee('25,188')->assertDontSee('line-through');
        $this->get(route('email'))->assertOk()->assertDontSee('line-through')->assertDontSee('save up to');

        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin']));
        $this->get(route('admin.pricing.plan', $plan))->assertOk()->assertSee('prices[INR][monthly][price]', false)->assertDontSee('prices[INR][annually]', false);
        $this->put(route('admin.pricing.plan.update', $plan), ['name' => 'Standard Managed', 'is_active' => '1',
            'prices' => ['INR' => ['monthly' => ['price' => '2500'], 'annually' => ['price' => '1']]]])->assertSessionHasNoErrors();
        PricingService::flush();
        $this->assertEquals(30000, app(PricingService::class)->quote('managed-standard', 'annually', 'INR')['price']);
    }

    public function test_the_live_lineup_has_every_plan(): void
    {
        $pricing = app(PricingService::class);
        $counts = ['unlimited' => 4, 'shared' => 4, 'cloud' => 3, 'vps' => 53, 'vps-managed' => 3, 'email' => 3, 'workspace' => 1];
        foreach ($counts as $group => $n) {
            $this->assertCount($n, $pricing->plans($group), $group);
        }
        $names = collect($pricing->plans('vps'))->pluck('name');
        foreach (['Spark (USA)', 'Scale (India)', 'Titan (USA)', 'Maple', 'Summit', 'Zenith', 'Infinity'] as $name) {
            $this->assertContains($name, $names);
        }
    }

    public function test_vps_page_shows_four_series_with_location_toggles_and_the_panel_add_on(): void
    {
        $res = $this->get(route('hosting.vps'))->assertOk()
            ->assertSee('Developer Cloud VPS')->assertSee('Canada Cloud VPS')->assertSee('Europe Cloud VPS')->assertSee('Business NVMe VPS')
            ->assertSee('data-vps-option="vps-dev-in-"', false)->assertSee('data-vps-option="vps-eu-pro-"', false)
            ->assertSeeInOrder(['data-vps-track="vps-biz-in-"', 'hidden'], false)
            ->assertSee('Want cPanel &amp; WHM on your VPS?', false)->assertSee('Standard Managed');
        $this->assertSame(53, substr_count($res->getContent(), '<article data-vps-card '));
        $this->assertNull(app(PricingService::class)->group('reseller'));
    }

    public function test_hosting_menu_lists_cloud_and_agency_but_no_reseller(): void
    {
        $this->get('/')->assertOk()->assertSee(route('hosting.cloud'), false)->assertSee(route('hosting.agency'), false)
            ->assertDontSee('WHM Reseller')->assertDontSee('Optimised VPS')->assertDontSee('SSL Certificates');
        $this->get('/hosting/reseller')->assertStatus(301)->assertRedirect(route('hosting.cloud'));
        $this->get('/agency.php')->assertStatus(301)->assertRedirect(route('hosting.agency'));
        $this->get('/hosting/optimised-vps')->assertStatus(301)->assertRedirect(route('hosting.vps'));
    }
    public function test_new_product_pages_render(): void
    {
        $this->get(route('hosting.unlimited'))->assertOk()->assertSee('Unlimited hosting plans');
        $this->get(route('hosting.cloud'))->assertOk()->assertSee('Cloud hosting plans');
        $this->get(route('hosting.shared'))->assertOk()->assertSee('Premium hosting plans');
        $this->get(route('hosting.managed-vps'))->assertOk()->assertSee('Advanced Managed')->assertSee('Optional add-ons');
        $this->get(route('email.workspace'))->assertOk()->assertSee('Google Workspace Business Email');
        $this->get(route('offers'))->assertOk()->assertSee('.com bulk pricing')->assertSee('₹599')->assertSee('₹675')->assertSee('Best value');
        $this->get(route('sales'))->assertOk()->assertSee('Talk to our sales team');
    }

    public function test_live_site_php_urls_redirect_permanently(): void
    {
        foreach (config('ambition.live_redirects') as [$path, $route]) {
            $this->get($path)->assertStatus(301)->assertRedirect(route($route));
        }
    }

    public function test_agent_vps_cards_link_each_plan_size_to_developerjet_like_the_live_page(): void
    {
        $utm = 'utm_source=ambitionhost&amp;utm_medium=referral&amp;utm_campaign=agent_vps';
        $res = $this->get(route('hosting.agent'))->assertOk()
            ->assertSeeInOrder(['Maple', 'Aurora', 'Edge', 'Rise', 'Boost', 'Prime', 'Power', 'Ultra', 'Titan', 'Infinity'])
            ->assertSee('https://developerjet.com/n8n?'.$utm.'&amp;utm_content=n8n-maple&amp;plan=n8n-maple#plan-n8n-maple', false)
            ->assertSee('https://developerjet.com/hermes-cli?'.$utm.'&amp;utm_content=hermes-maple&amp;plan=hermes-cli-maple', false)
            ->assertSee('https://developerjet.com/hermes-workspace?'.$utm.'&amp;utm_content=hermes-prime&amp;plan=hermes-workspace-prime', false)
            ->assertSee('https://developerjet.com/ai-complete-bundle?'.$utm.'&amp;utm_content=ai-bundle-power&amp;plan=ai-complete-bundle#plan-ai-complete-bundle', false)
            ->assertSee('https://developerjet.com/plans?'.$utm.'&amp;utm_content=titan', false);
        $this->assertSame(10, substr_count($res->getContent(), 'data-setup-links'));
        $this->assertEquals(799, app(PricingService::class)->quote('agent-maple', 'monthly', 'INR')['per_unit']);
        $this->assertEquals(16549, app(PricingService::class)->quote('agent-infinity', 'monthly', 'INR')['per_unit']);
        // Other plan cards carry no partner links.
        $this->get(route('hosting.agency'))->assertOk()->assertDontSee('data-setup-links', false);
    }

    public function test_agency_page_sells_four_monthly_plans_at_the_owner_prices(): void
    {
        $pricing = app(PricingService::class);
        $this->assertSame('Agency Hosting', $pricing->group('agency')['name']);
        foreach (['agency-starter' => 2325, 'agency-growth' => 4650, 'agency-power' => 9300, 'agency-enterprise' => 18600] as $slug => $inr) {
            $this->assertEquals($inr, $pricing->quote($slug, 'monthly', 'INR')['per_unit'], $slug);
        }
        $this->get(route('hosting.agency'))->assertOk()
            ->assertSeeInOrder(['Starter', 'Growth', 'Power', 'Enterprise'])
            ->assertSee('20 cPanel accounts')->assertSee('Paid upgrade to 2,000 total')->assertSee('2,325');
        // Like the live site: AI VPS in the primary nav next to VPS, Agency in the footer; AI Hosting is retired (301).
        $this->get('/')->assertSeeInOrder([route('hosting.agent'), route('hosting.agency')], false)->assertDontSee('/ai-hosting', false);
        $this->get('/ai-hosting')->assertRedirect(route('hosting.agent'))->assertStatus(301);
        // Owner 2026-12-31: Super Intelligence stands next to Email and opens a coming soon page.
        $this->get('/')->assertSee(route('super-intelligence'), false);
        $this->get(route('super-intelligence'))->assertOk()->assertSee('Super Intelligence is coming soon')->assertSee('data-horizon', false);
    }
}
