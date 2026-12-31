<?php

namespace Tests\Feature\Admin;

use App\Models\Domain;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\Service;
use App\Models\User;
use App\Services\Orders\FraudCheck;
use Tests\Feature\Billing\BillingTestCase;

/** Owner 2026-12-15: win-back offer for clients with nothing active, and a fraud risk score on every client order. */
class WinBackAndFraudTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
    }

    public function test_win_back_offer_creates_a_code_only_idle_clients_can_use_and_a_list_with_a_message(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $idle = User::factory()->billedIn()->create(['name' => 'Ravi Kumar', 'email' => 'idle@example.in', 'phone' => '+91 98765 43210']);
        $busy = User::factory()->billedIn()->create(['email' => 'busy@example.in']);
        Domain::create(['user_id' => $busy->id, 'name' => 'busy.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 699]);

        $this->actingAs($admin)->get(route('admin.clients', ['usage' => 'none']))->assertOk()->assertSee('Win-back offer')->assertSee('No win-back offer yet.');
        $this->post(route('admin.clients.win-back'), ['percent' => 95, 'days' => 30])->assertSessionHasErrors('percent');
        $this->post(route('admin.clients.win-back'), ['percent' => 25, 'days' => 30])->assertRedirect();

        $promo = PromoCode::sole();
        $this->assertStringStartsWith('COMEBACK', $promo->code);
        $this->assertSame(['no_active_service', 'percent', 25.0, true], [$promo->audience, $promo->type, $promo->value, $promo->once_per_client]);
        $this->assertTrue($promo->expires_at->between(now()->addDays(29), now()->addDays(31)));

        $this->get(route('admin.clients', ['usage' => 'none']))->assertSee($promo->code)->assertSee('Download list');
        $csv = $this->get(route('admin.clients.export', ['usage' => 'none', 'offer' => $promo->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Offer Code', $csv);
        $this->assertStringContainsString('idle@example.in', $csv);
        $this->assertStringContainsString('Dear Ravi, we miss you at '.config('ambition.brand').'!', $csv);
        $this->assertStringContainsString('use code '.$promo->code, $csv);
        $this->assertStringNotContainsString('busy@example.in', $csv);
        $this->assertStringNotContainsString('http', $csv);

        // The idle client can use it, a client with something active cannot, a guest must log in.
        $this->withPlanInCart($idle);
        $this->post(route('cart.promo'), ['code' => $promo->code])->assertSessionHasNoErrors();
        $this->withPlanInCart($busy);
        $this->post(route('cart.promo'), ['code' => $promo->code])->assertSessionHasErrors(['code' => 'This welcome-back offer is for returning clients.']);

        // Billing staff without the coupons permission cannot make one.
        $support = User::factory()->create(['role' => 'support']);
        $this->actingAs($support)->post(route('admin.clients.win-back'), ['percent' => 20, 'days' => 30])->assertForbidden();
    }

    public function test_fraud_check_scores_country_mismatch_temporary_email_and_shared_phone(): void
    {
        $other = User::factory()->billedIn()->create(['phone' => '+91 98765 43210']);
        $user = User::factory()->billedIn()->create(['email' => 'buyer@mailinator.com', 'phone' => '098765-43210']);
        Order::create(['user_id' => $other->id, 'number' => 'O-1', 'currency' => 'INR', 'status' => 'pending', 'total' => 0, 'ip_address' => '203.0.113.9']);

        $risk = app(FraudCheck::class)->assess($user, '203.0.113.9', 'US');

        $this->assertSame(100, $risk['score']); // 30 + 40 + 25 + 20 (+ new account), capped
        $this->assertSame('high', $risk['level']);
        $this->assertCount(5, $risk['reasons']);
        $this->assertStringContainsString('United States', $risk['reasons'][0]);

        $clean = User::factory()->billedIn()->create(['email' => 'real@gmail.com', 'phone' => '+91 91234 56789', 'created_at' => now()->subYear()]);
        $this->assertSame(['score' => 0, 'level' => 'low', 'reasons' => [], 'ip_country' => 'IN'], app(FraudCheck::class)->assess($clean, '198.51.100.1', 'IN'));
    }

    public function test_checkout_saves_the_risk_and_staff_see_it_in_orders_and_the_alert(): void
    {
        $user = User::factory()->billedIn()->create(['email' => 'buyer@yopmail.com', 'created_at' => now()->subYear()]);
        $this->withPlanInCart($user);
        $this->withHeader('CF-IPCountry', 'NG')->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()]);

        $order = Order::sole();
        $this->assertSame([70, 'high', 'NG'], [$order->risk_score, $order->riskLevel(), $order->ip_country]);
        $this->assertCount(2, $order->risk_reasons);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.orders'))->assertOk()->assertSee('High 70');
        $this->get(route('admin.orders', ['risk' => 'high']))->assertSee($order->number);
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Fraud check')->assertSee('Temporary email address (yopmail.com)')->assertSee('Nigeria');

        $summary = app(\App\Services\Notify\OrderAlerts::class)->summary($order);
        $this->assertSame('high', $summary['risk']['level']);
        $this->assertStringContainsString('Fraud check: High risk (70/100)', view('mail.order-received', ['summary' => $summary, 'kind' => 'new', 'audience' => 'sales'])->render());

        $csv = $this->get(route('admin.orders.export'))->streamedContent();
        $this->assertStringContainsString('Risk Score', $csv);
        $this->assertStringContainsString('yopmail.com', $csv);
    }

    public function test_orders_placed_by_staff_are_not_scored(): void
    {
        $order = Order::create(['user_id' => User::factory()->create()->id, 'number' => 'O-2', 'currency' => 'INR', 'status' => 'pending', 'total' => 0]);
        $this->assertSame('none', $order->riskLevel());
        $this->assertNull(app(\App\Services\Notify\OrderAlerts::class)->summary($order)['risk']);
    }
}
