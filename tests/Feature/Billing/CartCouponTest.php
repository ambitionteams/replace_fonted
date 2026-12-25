<?php

namespace Tests\Feature\Billing;

use App\Models\Invoice;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\Pricing\PricingService;

/** Two-column cart: in-place billing period switch, promo codes (cart, checkout, invoice), /admin/coupons. */
class CartCouponTest extends BillingTestCase
{
    private function cartLineId(): string
    {
        return array_key_first(session('cart.items'));
    }

    private function coupon(array $attrs = []): PromoCode
    {
        return PromoCode::create($attrs + ['code' => 'save10', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
    }

    public function test_cart_renders_two_columns_with_specs_location_cycles_and_domain_pairing(): void
    {
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'shared-plus', 'cycle' => 'monthly']);
        $pricing = app(PricingService::class);

        $this->get(route('cart.index'))->assertOk()
            ->assertSee('Order summary')
            ->assertSee(config('ambition.server_location'))
            ->assertSee('1 month')->assertSee('12 months')->assertDontSee('36 months')
            ->assertSee('Add a domain to your hosting')
            ->assertDontSee('GST')->assertSee('Any tax is added at checkout from your billing address.')
            ->assertSee('Continue to checkout')
            ->assertSee('30-day money-back guarantee')
            ->assertSee($pricing->format($pricing->quote('shared-plus', 'monthly', 'INR')['price'], 'INR', 2));
    }

    public function test_empty_cart_links_to_popular_plans_and_domain_search(): void
    {
        $this->get(route('cart.index'))->assertOk()
            ->assertSee('Your cart is empty')
            ->assertSee(route('hosting.unlimited'), false)
            ->assertSee(route('hosting.vps').'#plans', false)
            ->assertSee('data-domain-search', false);
    }

    public function test_billing_period_switches_in_place_and_is_validated(): void
    {
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'shared-plus', 'cycle' => 'monthly']);
        $id = $this->cartLineId();

        $this->post(route('cart.cycle', $id), ['cycle' => 'annually'])->assertRedirect(route('cart.index'));
        $this->assertSame('annually', session('cart.items')[$id]['cycle']);
        $this->get(route('cart.index'))->assertSee(app(PricingService::class)->format(2388, 'INR', 2)); // live yearly Plus

        // Business Email yearly is 40% off the first year on the live site: the cart shows the saving.
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'email-starter', 'cycle' => 'annually']);
        $quote = app(PricingService::class)->quote('email-starter', 'annually', 'INR');
        $this->get(route('cart.index'))->assertSee('You save')->assertSee(app(PricingService::class)->format($quote['list'] - $quote['price'], 'INR', 2));

        $this->post(route('cart.cycle', $id), ['cycle' => 'triennially'])->assertSessionHasErrors('cycle');
        $this->post(route('cart.cycle', 'not-a-line'), ['cycle' => 'annually'])->assertSessionHasErrors('cycle');
        $this->assertSame('annually', session('cart.items')[$id]['cycle']);
    }

    public function test_percent_coupon_applies_and_the_invoice_charges_gst_on_the_discounted_amount(): void
    {
        $coupon = $this->coupon();
        $user = $this->withPlanInCart(User::factory()->billedIn('27')->create());
        $price = app(PricingService::class)->quote('shared-plus', 'annually', 'INR')['price'];
        $discount = round($price * 0.10, 2);

        $this->post(route('cart.promo'), ['code' => ' Save10 '])->assertRedirect(route('cart.index'))->assertSessionHasNoErrors();
        $this->get(route('cart.index'))->assertSee('SAVE10: 10% off')->assertSee('Promo SAVE10');
        $this->get(route('checkout'))->assertOk()->assertSee('Promo SAVE10');

        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertOk();

        $invoice = Invoice::sole();
        $net = round($price - $discount, 2);
        $this->assertEquals($net, (float) $invoice->subtotal);
        $this->assertEquals(round($net * 0.09, 2), (float) $invoice->cgst);
        $this->assertEquals(-$discount, (float) $invoice->items()->where('kind', 'discount')->value('amount'));
        $this->assertSame($coupon->id, $invoice->order->promo_code_id);
        $this->assertSame(1, $coupon->fresh()->used_count);
        $this->assertNull(session('cart.promo'));
    }

    public function test_fixed_coupon_is_capped_and_currency_bound(): void
    {
        $this->coupon(['code' => 'FLAT500', 'type' => 'fixed', 'value' => 100000, 'currency' => 'INR']);
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'unlimited-seed', 'cycle' => 'monthly']);
        $price = app(PricingService::class)->quote('unlimited-seed', 'monthly', 'INR')['price'];

        $this->post(route('cart.promo'), ['code' => 'flat500'])->assertSessionHasNoErrors();
        $this->assertEquals(0.0, app(\App\Services\Cart\Cart::class)->summary('INR')['total']);
        $this->assertEquals($price, app(\App\Services\Cart\Cart::class)->summary('INR')['discount']);

        $this->assertSame('This code works on orders billed in INR.', app(\App\Services\Cart\Cart::class)->summary('USD')['promo_error']);
    }

    public function test_invalid_coupons_are_refused_with_a_reason(): void
    {
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'shared-starter', 'cycle' => 'monthly']);

        $this->post(route('cart.promo'), ['code' => 'NOPE'])->assertSessionHasErrors(['code' => 'That code is not valid.']);
        $this->coupon(['code' => 'OLD', 'expires_at' => now()->subDay()]);
        $this->post(route('cart.promo'), ['code' => 'old'])->assertSessionHasErrors(['code' => 'This code has expired.']);
        $this->coupon(['code' => 'GONE', 'max_uses' => 2])->forceFill(['used_count' => 2])->save();
        $this->post(route('cart.promo'), ['code' => 'gone'])->assertSessionHasErrors(['code' => 'This code has been fully redeemed.']);
        $this->coupon(['code' => 'BIG', 'currency' => 'INR', 'min_subtotal' => 100000]);
        $this->post(route('cart.promo'), ['code' => 'big'])->assertSessionHasErrors('code');
        $this->coupon(['code' => 'VPSONLY', 'applies_to' => ['vps']]);
        $this->post(route('cart.promo'), ['code' => 'vpsonly'])->assertSessionHasErrors(['code' => 'This code does not apply to anything in your cart.']);
        $this->coupon(['code' => 'OFF', 'is_active' => false]);
        $this->post(route('cart.promo'), ['code' => 'off'])->assertSessionHasErrors('code');

        $this->assertNull(session('cart.promo'));
    }

    public function test_a_code_that_expires_before_payment_is_dropped_at_checkout(): void
    {
        $coupon = $this->coupon();
        $this->withPlanInCart(User::factory()->billedIn('27')->create());
        $this->post(route('cart.promo'), ['code' => 'SAVE10'])->assertSessionHasNoErrors();
        $coupon->update(['expires_at' => now()->subMinute()]);

        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertSessionHasErrors('cart');
        $this->assertSame(0, Invoice::count());
        $this->assertNull(session('cart.promo'));
    }

    public function test_once_per_client_codes_work_once(): void
    {
        $this->coupon(['code' => 'WELCOME', 'once_per_client' => true]);
        $user = $this->withPlanInCart(User::factory()->billedIn('27')->create());
        $this->post(route('cart.promo'), ['code' => 'welcome'])->assertSessionHasNoErrors();
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertOk();

        $this->withPlanInCart($user);
        $this->post(route('cart.promo'), ['code' => 'welcome'])->assertSessionHasErrors(['code' => 'You have already used this code.']);
    }

    public function test_a_management_plan_is_sold_only_together_with_a_vps(): void
    {
        // Adding management alone sends the buyer to pick the VPS it runs on, and the cart will not check out without one.
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'managed-basic', 'cycle' => 'monthly'])
            ->assertRedirect(app(PricingService::class)->groupUrl('vps'))->assertSessionHas('status');
        $this->get(route('hosting.vps'))->assertSee('the VPS it runs on')->assertSee('View cart');
        $this->get(route('cart.index'))->assertSee('Choose the VPS for your management plan')->assertSee('Add a VPS to continue')
            ->assertDontSee('Continue to checkout');

        $user = User::factory()->billedIn('27')->create();
        $this->actingAs($user)->get(route('checkout'))->assertRedirect(route('cart.index'));
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertRedirect(route('cart.index'));
        $this->assertSame(0, Invoice::count());

        // With a VPS in the same order the notice goes and checkout opens.
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'vps-dev-usa-spark', 'cycle' => 'monthly']);
        $this->get(route('cart.index'))->assertDontSee('Choose the VPS for your management plan')->assertSee('Continue to checkout')
            ->assertDontSee('Want cPanel &amp; WHM on your VPS?', false);
        $this->get(route('checkout'))->assertOk();
    }

    public function test_a_vps_in_the_cart_is_offered_management_and_existing_vps_owners_can_buy_it_alone(): void
    {
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'vps-dev-in-spark', 'cycle' => 'monthly']);
        $this->get(route('cart.index'))->assertSee('Want cPanel &amp; WHM on your VPS?', false)->assertSee('Standard Managed');

        $owner = User::factory()->billedIn('27')->create();
        \App\Models\Service::create([
            'user_id' => $owner->id, 'plan_slug' => 'vps-dev-in-spark', 'group' => 'vps', 'cycle' => 'monthly', 'status' => 'active',
            'currency' => 'INR', 'recurring_amount' => 522, 'activated_at' => now(), 'next_due_at' => now()->addMonth(),
        ]);
        $this->actingAs($owner);
        session()->forget('cart');
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'managed-standard', 'cycle' => 'monthly'])->assertRedirect(route('cart.index'));
        $this->get(route('checkout'))->assertOk();
    }

    public function test_admin_coupon_crud_is_billing_only_and_audited(): void
    {
        config(['admin.require_two_factor' => false]);
        $this->actingAs(User::factory()->create())->get(route('admin.coupons'))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'support']))->get(route('admin.coupons'))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'billing']));
        $this->get(route('admin.coupons'))->assertOk()->assertSee('No coupons yet.');
        $this->get(route('admin.coupons.create'))->assertOk()->assertSee('Unlimited Hosting')->assertSee('Domains');

        $this->post(route('admin.coupons.store'), ['code' => 'bad code!', 'type' => 'percent', 'value' => 10])->assertSessionHasErrors('code');
        $this->post(route('admin.coupons.store'), ['code' => 'flat', 'type' => 'fixed', 'value' => 100])->assertSessionHasErrors('currency');
        $this->post(route('admin.coupons.store'), ['code' => 'too-much', 'type' => 'percent', 'value' => 150])->assertSessionHasErrors('value');

        $this->post(route('admin.coupons.store'), [
            'code' => 'diwali20', 'description' => 'Diwali offer', 'type' => 'percent', 'value' => 20,
            'applies_to' => ['shared', 'unlimited'], 'max_uses' => 100, 'expires_at' => now()->addMonth()->toDateString(), 'is_active' => '1',
        ])->assertRedirect(route('admin.coupons'));

        $coupon = PromoCode::sole();
        $this->assertSame('DIWALI20', $coupon->code);
        $this->assertSame(['shared', 'unlimited'], $coupon->applies_to);
        $this->assertDatabaseHas('audit_logs', ['action' => 'coupon.created']);
        $this->get(route('admin.coupons'))->assertSee('DIWALI20')->assertSee('20% off');

        $this->put(route('admin.coupons.update', $coupon), ['code' => 'DIWALI20', 'type' => 'percent', 'value' => 25])->assertRedirect();
        $this->assertEquals(25.0, $coupon->fresh()->value);
        $this->assertFalse($coupon->fresh()->is_active);
        $this->assertNull($coupon->fresh()->applies_to);

        $coupon->forceFill(['used_count' => 3])->save();
        $this->delete(route('admin.coupons.destroy', $coupon))->assertRedirect();
        $this->assertFalse(PromoCode::sole()->is_active);
        $coupon->forceFill(['used_count' => 0])->save();
        $this->delete(route('admin.coupons.destroy', $coupon))->assertRedirect();
        $this->assertSame(0, PromoCode::count());
    }
}
