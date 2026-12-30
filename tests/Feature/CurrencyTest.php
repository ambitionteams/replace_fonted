<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Billing\TaxCalculator;
use App\Services\Payments\GatewayManager;
use App\Services\Pricing\PricingService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\BillingTestCase;

/**
 * INR / USD / EUR. Display: geo picks INR in India and USD everywhere else (never EUR); the switcher overrides.
 * Billing: Indian address -> INR + GST always; abroad -> USD, or EUR when the client chose euros (0% export, Stripe).
 */
class CurrencyTest extends BillingTestCase
{
    public function test_the_catalogue_offers_inr_usd_and_eur_in_that_order(): void
    {
        $pricing = app(PricingService::class);

        $this->assertSame(['INR', 'USD', 'EUR'], array_keys($pricing->currencies()));
        $this->assertSame('INR', $pricing->defaultCurrency());
        $this->assertSame('€1,234.50', $pricing->format(1234.5, 'EUR'));

        $this->get('/')->assertOk()
            ->assertSee('data-currency-option="EUR"', false)
            ->assertSee('aria-label="Euro (EUR)"', false);
    }

    public function test_first_visit_currency_is_inr_in_india_eur_in_the_eu_and_usd_elsewhere(): void
    {
        foreach (['IN' => 'INR', 'US' => 'USD', 'DE' => 'EUR', 'FR' => 'EUR', 'GR' => 'EUR', 'SE' => 'EUR', 'GB' => 'USD', 'CH' => 'USD', 'AE' => 'USD', 'XX' => 'INR'] as $country => $expected) {
            $this->flushSession();
            $this->withHeader('CF-IPCountry', $country)->get(route('hosting.cloud'))
                ->assertOk()->assertSee('data-currency="'.$expected.'"', false);
            $this->assertSame($expected, session('currency'), "country {$country}");
        }

        // No country header at all: the default (INR).
        $this->flushSession();
        $this->get(route('hosting.cloud'))->assertSee('data-currency="INR"', false);
    }

    public function test_without_a_cdn_header_the_visitor_ip_is_looked_up(): void
    {
        $this->assertSame('https://api.country.is/{ip}', config('ambition_pricing.geo.lookup_url'));
        Http::fake([
            'api.country.is/77.111.246.51' => Http::response(['ip' => '77.111.246.51', 'country' => 'US']),
            'api.country.is/49.36.0.1' => Http::response(['ip' => '49.36.0.1', 'country' => 'IN']),
        ]);

        foreach (['77.111.246.51' => 'USD', '49.36.0.1' => 'INR'] as $ip => $expected) {
            $this->flushSession();
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->get(route('hosting.cloud'))
                ->assertOk()->assertSee('data-currency="'.$expected.'"', false);
        }
    }

    public function test_eur_from_the_switcher_cookie_or_query_shows_euro_prices(): void
    {
        $pricing = app(PricingService::class);
        $slug = $pricing->cheapestPlan('cloud');
        $eur = $pricing->format($pricing->quote($slug, $pricing->defaultCycle($slug), 'EUR')['per_unit'], 'EUR');
        $this->assertStringStartsWith('€', $eur);

        // The cookie beats geo (a German visitor who picked euros).
        $this->withHeader('CF-IPCountry', 'DE')->withUnencryptedCookie('ah_currency', 'EUR')->get(route('hosting.cloud'))
            ->assertOk()->assertSee('data-currency="EUR"', false)->assertSee($eur);
        $this->withUnencryptedCookie('ah_currency', 'EUR')->get(route('hosting.shared'))->assertOk()
            ->assertSee('data-currency="EUR"', false)
            ->assertSee('"priceCurrency":"INR"', false); // JSON-LD stays in the default currency: one stable price for crawlers

        $this->flushSession();
        $this->get(route('hosting.cloud').'?currency=eur')->assertSee('data-currency="EUR"', false)->assertSee($eur);
        $this->assertSame('EUR', session('currency'));

        $this->get(route('currency.switch', 'eur'))->assertRedirect()->assertCookie('ah_currency', 'EUR', false);
    }

    public function test_cart_prices_follow_eur_without_gst(): void
    {
        $user = User::factory()->create();
        $this->withUnencryptedCookie('ah_currency', 'EUR');
        $this->withPlanInCart($user);
        $quote = app(PricingService::class)->quote('shared-plus', 'annually', 'EUR');

        $this->get(route('cart.index'))->assertOk()
            ->assertSee(app(PricingService::class)->format($quote['price'], 'EUR', 2))
            ->assertSee('data-currency="EUR"', false)->assertDontSee('GST');
    }

    public function test_eur_checkout_from_abroad_raises_a_zero_rated_eur_invoice_paid_with_stripe(): void
    {
        config(['services.stripe' => ['secret' => 'sk_test_x', 'webhook_secret' => 'whsec_x']]);
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1'])]);

        $this->assertSame('stripe', array_key_first(app(GatewayManager::class)->forCurrency('EUR')));
        $this->assertArrayNotHasKey('razorpay', app(GatewayManager::class)->forCurrency('EUR'));

        $this->withUnencryptedCookie('ah_currency', 'EUR');
        $this->withPlanInCart(User::factory()->billedAbroad('DE')->create());
        $eur = app(PricingService::class)->quote('shared-plus', 'annually', 'EUR');

        $this->get(route('checkout'))->assertOk()->assertDontSee('% GST')->assertSee('Stripe');
        $this->post(route('checkout.store'), ['gateway' => 'stripe', 'terms' => '1', 'plan_domain' => $this->planDomains()])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');

        $invoice = Invoice::sole();
        $this->assertSame(['EUR', 'export'], [$invoice->currency, $invoice->tax_type]);
        $this->assertEquals(0.0, (float) $invoice->igst + (float) $invoice->cgst);
        $this->assertEquals($eur['price'], (float) $invoice->total);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'checkout/sessions') && $r['line_items'][0]['price_data']['currency'] === 'eur');
    }

    public function test_eu_clients_are_billed_in_eur_and_others_abroad_in_usd(): void
    {
        $this->withUnencryptedCookie('ah_currency', 'INR');
        foreach (['FR' => 'EUR', 'GB' => 'USD'] as $country => $currency) {
            $this->withPlanInCart(User::factory()->billedAbroad($country)->create());
            $this->get(route('checkout'))->assertOk()->assertSee('Billed in '.$currency);
            $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains(strtolower($country).'-shop.com')]);
            $invoice = Invoice::latest('id')->first();
            $this->assertSame([$currency, 'export'], [$invoice->currency, $invoice->tax_type]);
            Invoice::query()->delete();
            \App\Models\Service::query()->delete();
        }
    }

    public function test_the_billing_country_beats_the_visitor_country_but_not_the_clients_choice(): void
    {
        $client = User::factory()->billedAbroad('IT')->create()->fresh();
        $this->actingAs($client)->withHeader('CF-IPCountry', 'IN')->get(route('hosting.cloud'))->assertSee('data-currency="EUR"', false);
        $this->get(route('hosting.cloud').'?currency=usd')->assertSee('data-currency="USD"', false);
        $this->get(route('hosting.cloud'))->assertSee('data-currency="USD"', false);
    }

    public function test_exchange_rates_are_typed_as_rupees_per_unit_and_near_the_market(): void
    {
        $this->assertEqualsWithDelta(93.6, 1 / (float) \App\Models\Currency::where('code', 'USD')->value('exchange_rate'), 0.01);
        config(['admin.require_two_factor' => false]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.pricing.currencies'), ['rates' => ['USD' => '95', 'EUR' => '101.5']])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(95, 1 / (float) \App\Models\Currency::where('code', 'USD')->value('exchange_rate'), 0.01);
        $this->get(route('admin.pricing.domains'))->assertOk()->assertSee('1 USD in INR')->assertSee('value="95.00"', false)->assertSee('value="101.50"', false);
        $this->post(route('admin.pricing.currencies'), ['rates' => ['USD' => '0']])->assertSessionHasErrors('rates.USD');
    }

    public function test_an_indian_client_can_pay_in_usd_and_still_pays_gst(): void
    {
        $this->withUnencryptedCookie('ah_currency', 'USD');
        $this->withPlanInCart(User::factory()->billedIn('07')->create());
        $usd = app(PricingService::class)->quote('shared-plus', 'annually', 'USD')['price'];

        $this->get(route('checkout'))->assertOk()->assertSee('Pay in')->assertSee('18.00% GST')->assertDontSee('Billed in INR')
            ->assertSee('name="billed_in" value="USD"', false);
        // The currency was switched in another tab meanwhile: the client is billed what the page showed.
        $this->withUnencryptedCookie('ah_currency', 'INR');
        $this->post(route('checkout.store'), ['billed_in' => 'USD', 'gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertSessionHasNoErrors();

        $invoice = Invoice::sole();
        $this->assertSame(['USD', 'inter'], [$invoice->currency, $invoice->tax_type]);
        $this->assertEqualsWithDelta($usd * 0.18, (float) $invoice->igst, 0.01);
        $this->assertEqualsWithDelta($usd * 1.18, (float) $invoice->total, 0.01);
        $this->assertArrayNotHasKey('stripe', app(GatewayManager::class)->forCurrency('INR'));
    }

    public function test_billing_currency_rule(): void
    {
        $tax = app(TaxCalculator::class);

        $this->assertSame('INR', $tax->currencyFor('IN'));
        $this->assertSame('USD', $tax->currencyFor('IN', 'usd'));
        $this->assertSame('INR', $tax->currencyFor('IN', 'XXX'));
        $this->assertSame('EUR', $tax->currencyFor('DE'));
        $this->assertSame('EUR', $tax->currencyFor('DE', 'INR'));
        $this->assertSame('USD', $tax->currencyFor('DE', 'USD'));
        $this->assertSame('USD', $tax->currencyFor('GB', 'INR'));
        $this->assertSame('EUR', $tax->currencyFor('DE', 'eur'));
        $this->assertSame('EUR', $tax->currencyFor('US', 'EUR'));
        $this->assertSame(['USD', 'EUR'], $tax->foreignCurrencies());
    }

    public function test_the_migration_adds_eur_to_an_already_seeded_database_without_touching_prices(): void
    {
        $migration = require database_path('migrations/2026_12_15_000004_add_euro_currency.php');
        Currency::where('code', 'EUR')->delete();
        $prices = \App\Models\HostingPlanPrice::count();

        $migration->up();
        $migration->up(); // idempotent

        $this->assertSame(1, Currency::where('code', 'EUR')->count());
        $this->assertSame($prices, \App\Models\HostingPlanPrice::count());
        $this->assertArrayHasKey('EUR', app(PricingService::class)->currencies());

        // A fresh database (no currencies yet) is left to PricingSeeder.
        \App\Models\HostingPlanPrice::query()->delete();
        \App\Models\DomainTldPrice::query()->delete();
        Currency::query()->delete();
        $migration->up();
        $this->assertSame(0, Currency::count());
    }
    public function test_offer_prices_follow_the_currency_switcher(): void
    {
        $pricing = app(PricingService::class);
        $usd = $pricing->convertedAmounts(299)['USD'];
        $this->assertSame(299.0, $pricing->convertedAmounts(299)['INR']);
        $this->assertGreaterThan(0, $usd);

        // Offer bar, .in deal, .com bulk table and managed add-ons: in USD, never a rupee price.
        $page = $this->withUnencryptedCookie('ah_currency', 'USD')->get(route('offers'))->assertOk();
        $html = $page->getContent();
        $deals = substr($html, strpos($html, 'id="special-offers"'), 6000);
        $this->assertStringNotContainsString('₹', strip_tags($deals));
        $this->assertStringContainsString($pricing->format($usd, 'USD'), $deals);
        $bar = substr($html, strpos($html, 'Flash Sale'), 600);
        $this->assertStringNotContainsString('₹', strip_tags($bar));
        $this->assertStringContainsString('&quot;INR&quot;:299', $bar); // data-amounts lets the JS switch it live

        $addons = $this->withUnencryptedCookie('ah_currency', 'EUR')->get(route('hosting.managed-vps'))->assertOk()->getContent();
        $this->assertStringContainsString('€', strip_tags(substr($addons, strpos($addons, 'Optional add-ons'), 4000)));
        $this->assertStringNotContainsString('₹', strip_tags(substr($addons, strpos($addons, 'Optional add-ons'), 4000)));

        // A bulk total is the per-domain price times the quantity in every currency.
        $each = $pricing->convertedAmounts(675)['USD'];
        $this->withUnencryptedCookie('ah_currency', 'USD')->get(route('offers'))->assertSee($pricing->format(round($each * 5, 2), 'USD'));
    }

    public function test_every_dollar_and_euro_price_follows_the_rate(): void
    {
        $this->seed(\Database\Seeders\PricingSeeder::class);
        $wp = \App\Models\HostingPlan::where('slug', 'wp-starter')->first();
        $dev = \App\Models\DomainTld::where('tld', 'dev')->first();
        \App\Models\HostingPlanPrice::create(['hosting_plan_id' => $wp->id, 'currency_code' => 'USD', 'billing_cycle' => 'monthly', 'price' => 3.49, 'renewal_price' => 5.49]);
        \App\Models\DomainTldPrice::create(['domain_tld_id' => $dev->id, 'currency_code' => 'USD', 'register' => 14.49, 'renew' => 17.99, 'transfer' => 17.99]);
        (require database_path('migrations/2026_12_30_000002_follow_the_dollar_rate.php'))->up();

        $pricing = app(PricingService::class);
        $rates = ['USD' => 93.6, 'EUR' => 99.8];
        foreach ($rates as $code => $inr) {
            foreach (array_column($pricing->tlds(), 'tld') as $tld) {
                foreach (['register', 'renew', 'transfer'] as $action) {
                    $this->assertEqualsWithDelta($pricing->tldPrice($tld, $action, 'INR') / $inr, $pricing->tldPrice($tld, $action, $code), 0.02, ".{$tld} {$action} {$code}");
                }
            }
            foreach ($pricing->catalog()['plans'] as $slug => $plan) {
                foreach ($plan['prices'] as $cycle => $rows) {
                    $this->assertEqualsWithDelta($rows['INR']['price'] / $inr, $rows[$code]['price'], 0.02 * 12, "{$slug} {$cycle} {$code}");
                }
            }
        }
    }

    public function test_the_sitemap_lists_only_pages_when_routes_are_cached(): void
    {
        \Illuminate\Support\Facades\Route::get('/machine-only', fn () => 'x')->name('generated::abc');
        $this->assertNotContains('generated::abc', \App\Http\Controllers\SeoController::publicRoutes());
    }
}
