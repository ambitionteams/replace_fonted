<?php

namespace Tests\Feature\Billing;

use App\Events\InvoicePaid;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\TaxCalculator;
use App\Services\Payments\GatewayManager;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

class CheckoutTest extends BillingTestCase
{
    public function test_gst_is_split_by_place_of_supply(): void
    {
        $tax = app(TaxCalculator::class);

        $intra = $tax->compute(1000, $tax->regime('IN', '27'));
        $this->assertSame(['intra', 90.0, 90.0, 0.0, 1180.0], [$intra['type'], $intra['cgst'], $intra['sgst'], $intra['igst'], $intra['total']]);

        $inter = $tax->compute(1000, $tax->regime('IN', '29'));
        $this->assertSame(['inter', 0.0, 180.0, 1180.0], [$inter['type'], $inter['cgst'], $inter['igst'], $inter['total']]);
        $this->assertSame('29 - Karnataka', $inter['place_of_supply']);

        $export = $tax->compute(20, $tax->regime('US', 'CA'));
        $this->assertSame(['export', 0.0, 20.0], [$export['type'], $export['tax'], $export['total']]);

        $this->assertSame('INR', $tax->currencyFor('IN'));
        $this->assertSame('EUR', $tax->currencyFor('DE'));
        $this->assertSame('USD', $tax->currencyFor('GB'));
    }

    public function test_guests_are_sent_to_log_in_before_checkout(): void
    {
        $this->get(route('checkout'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee(route('register'), false)->assertSee(route('password.request'), false);
    }

    public function test_missing_billing_address_is_asked_for_first(): void
    {
        $user = $this->withPlanInCart(User::factory()->create());

        $this->get(route('checkout'))->assertOk()->assertSee('Billing address')->assertSee('Choose your state');

        $this->post(route('checkout.address'), [
            'name' => 'Asha Rao', 'phone' => '+91 98765 43210', 'address_line1' => '4 Residency Rd', 'city' => 'Bengaluru',
            'country' => 'IN', 'state' => '29', 'postcode' => '560025', 'gstin' => '27AAPFU0939F1ZV',
        ])->assertSessionHasErrors('gstin'); // GSTIN of another state

        $this->post(route('checkout.address'), [
            'name' => 'Asha Rao', 'phone' => '+91 98765 43210', 'address_line1' => '4 Residency Rd', 'city' => 'Bengaluru',
            'country' => 'IN', 'state' => '29', 'postcode' => '560025',
        ])->assertRedirect(route('checkout'));

        $this->assertSame('29', $user->fresh()->state);
        $this->get(route('checkout'))->assertOk()->assertSee('18.00% GST')->assertDontSee('IGST');
    }

    public function test_full_checkout_with_the_test_gateway_activates_the_service_and_numbers_the_tax_invoice(): void
    {
        Event::fake([InvoicePaid::class]);
        $user = $this->withPlanInCart(User::factory()->billedIn('27', '27AAPFU0939F1ZV')->create());
        $quote = app(PricingService::class)->quote('shared-plus', 'annually', 'INR');
        $cgst = round($quote['price'] * 0.09, 2);

        $this->get(route('checkout'))->assertOk()
            ->assertSee('18.00% GST')->assertDontSee('CGST')
            ->assertSee('Test mode');

        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()])
            ->assertOk()->assertSee('Simulate a successful payment');

        $invoice = Invoice::sole();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame('intra', $invoice->tax_type);
        $this->assertEquals($quote['price'], (float) $invoice->subtotal);
        $this->assertEquals($cgst, (float) $invoice->cgst);
        $this->assertEquals(round($quote['price'] + 2 * $cgst, 2), (float) $invoice->total);
        $this->assertSame('pending', Service::sole()->status);
        $this->get(route('cart.index'))->assertSee('Your cart is empty');

        $this->post(route('invoices.test.complete', $invoice), ['outcome' => 'success'])
            ->assertRedirect(route('dashboard.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertTrue($invoice->isPaid());
        $this->assertSame('100001', $invoice->number);
        $service = Service::sole();
        // Paid hosting turns active, and its term starts, when the control panel account exists (OrderFlowTest).
        $this->assertSame('pending', $service->status);
        $this->assertSame('myshop.in', $service->domain);
        Event::assertDispatchedTimes(InvoicePaid::class, 1);

        $this->get(route('dashboard.invoices.show', $invoice))->assertOk()
            ->assertSee('Invoice #'.$invoice->number)->assertSee(self::SELLER_GSTIN)
            ->assertSee('18.00% GST')->assertDontSee('CGST')->assertDontSee('Place of supply')->assertDontSee('998315')->assertDontSee('>SAC<', false)
            ->assertSee('Print / save as PDF');
    }

    public function test_failed_test_payment_leaves_the_invoice_unpaid(): void
    {
        $this->withPlanInCart(User::factory()->billedIn('07')->create());
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()]);
        $invoice = Invoice::sole();

        $this->post(route('invoices.test.complete', $invoice), ['outcome' => 'failure'])->assertSessionHas('error');

        $this->assertSame('unpaid', $invoice->fresh()->status);
        $this->assertSame('inter', $invoice->tax_type);
        $this->get(route('dashboard.invoices.show', $invoice))->assertSee('Proforma invoice')->assertSee('Pay now');
    }

    public function test_international_orders_are_billed_in_usd_with_zero_rated_gst(): void
    {
        $this->withPlanInCart(User::factory()->billedAbroad('GB')->create());
        $usd = app(PricingService::class)->quote('shared-plus', 'annually', 'USD');

        $this->get(route('checkout'))->assertOk()->assertSee('Billed in USD')->assertDontSee('% GST');
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()]);

        $invoice = Invoice::sole();
        $this->assertSame(['USD', 'export'], [$invoice->currency, $invoice->tax_type]);
        $this->assertEquals($usd['price'], (float) $invoice->total);
    }

    public function test_checkout_rejects_a_domain_registered_since_it_was_added(): void
    {
        $user = User::factory()->billedIn()->create();
        $this->actingAs($user)->post(route('cart.add'), ['type' => 'domain', 'domain' => 'taken-name.in', 'action' => 'register']);
        Http::fake(['*' => Http::response(['objectClassName' => 'domain', 'ldhName' => 'taken-name.in'], 200)]);

        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertSessionHasErrors('cart');
        $this->assertSame(0, Invoice::count());
    }

    public function test_hosting_plan_takes_its_domain_and_the_terms_are_required(): void
    {
        $this->withPlanInCart(User::factory()->billedIn()->create());
        $this->post(route('checkout.store'), ['gateway' => 'test'])->assertSessionHasErrors('terms');

        $line = array_key_first(session('cart.items'));
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$line => 'https://www.MyShop.in/']]);
        $this->assertSame('myshop.in', Service::sole()->domain);
    }

    public function test_the_simulated_gateway_never_runs_in_production(): void
    {
        $gateways = app(GatewayManager::class);
        $this->assertArrayHasKey('test', $gateways->forCurrency('INR'));

        $this->app['env'] = 'production';
        $this->assertArrayNotHasKey('test', $gateways->forCurrency('INR'));
        $this->assertNull($gateways->find('test', 'USD'));
    }

    /** QA 2026-12-30: a second request that started before the first one emptied the cart still carries the full cart. */
    public function test_the_same_cart_sent_twice_makes_one_order(): void
    {
        $user = $this->withPlanInCart(User::factory()->billedIn()->create());
        $body = ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()];
        $cart = session('cart');
        $this->post(route('checkout.store'), $body)->assertOk();
        $invoice = Invoice::sole();

        $this->withSession(['cart' => $cart])->post(route('checkout.store'), $body)
            ->assertRedirect(route('dashboard.invoices.show', $invoice))->assertSessionHas('status');
        $this->assertSame(1, $user->orders()->count());
        $this->assertSame([], session('cart.items', []));

        // While the first one is still being placed: no second order either.
        Sleep::fake(syncWithCarbon: true);
        $this->withPlanInCart($user);
        $body['plan_domain'] = $this->planDomains('second.in');
        $lock = Cache::lock('checkout:'.$user->id, 60);
        $this->assertTrue($lock->get());
        $this->post(route('checkout.store'), $body)->assertRedirect(route('dashboard.invoices'))->assertSessionHas('error');
        $this->assertSame(1, $user->orders()->count());
        $lock->release();

        // The same product ordered again on purpose is a new cart line, so a new order.
        $this->post(route('checkout.store'), $body)->assertOk();
        $this->assertSame(2, $user->orders()->count());
    }
}
