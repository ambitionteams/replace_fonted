<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\Payments\GatewayManager;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\BillingTestCase;

class PaymentGatewaysAdminTest extends BillingTestCase
{
    private function admin(): User
    {
        $role = StaffRole::where('slug', 'administrator')->first();

        return User::factory()->create([
            'role' => 'admin',
            'staff_role_id' => $role?->id,
        ]);
    }

    public function test_access_requires_gateways_permission(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'client']))
            ->get(route('admin.gateways'))->assertNotFound();

        $salesRole = StaffRole::where('slug', 'sales')->firstOrFail();
        $sales = User::factory()->create(['role' => $salesRole->legacyRole(), 'staff_role_id' => $salesRole->id]);
        $this->actingAs($sales)->get(route('admin.gateways'))->assertForbidden();

        $this->actingAs($this->admin())->get(route('admin.gateways'))
            ->assertOk()
            ->assertSee('Razorpay')
            ->assertSee('Stripe')
            ->assertSee('Dodo Payments')
            ->assertSee('Offline Bank Transfer / UPI')
            ->assertSee(route('webhooks.dodo'), false);
    }

    public function test_admin_saves_encrypted_gateway_secrets_and_toggles_gateways(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        // Save Razorpay & Stripe with encrypted secrets
        $this->put(route('admin.gateways.update', 'razorpay'), [
            'enabled' => '1',
            'key_id' => 'rzp_live_ADMIN123',
            'key_secret' => 'rzp_top_secret_999',
            'webhook_secret' => 'rzp_hook_secret_888',
        ])->assertRedirect(route('admin.gateways').'#gateway-razorpay');

        $this->put(route('admin.gateways.update', 'stripe'), [
            'enabled' => '1',
            'secret' => 'sk_live_STRIPE777',
            'webhook_secret' => 'whsec_STRIPE666',
        ])->assertRedirect(route('admin.gateways').'#gateway-stripe');

        // Raw secrets must never be stored plaintext, echoed in HTML, or logged in AuditLog.
        $rawRzp = SiteSetting::where('key', 'pg_razorpay_key_secret')->value('value');
        $rawStripe = SiteSetting::where('key', 'pg_stripe_secret')->value('value');
        $this->assertNotNull($rawRzp);
        $this->assertNotSame('rzp_top_secret_999', $rawRzp);
        $this->assertNotSame('sk_live_STRIPE777', $rawStripe);

        $html = $this->get(route('admin.gateways'))->assertOk()->getContent();
        $this->assertStringContainsString('rzp_live_ADMIN123', $html);
        $this->assertStringNotContainsString('rzp_top_secret_999', $html);
        $this->assertStringNotContainsString('sk_live_STRIPE777', $html);
        $this->assertStringNotContainsString('whsec_STRIPE666', $html);

        $auditJson = json_encode(AuditLog::where('action', 'settings.gateway_updated')->get()->toArray());
        $this->assertStringNotContainsString('rzp_top_secret_999', $auditJson);
        $this->assertStringNotContainsString('sk_live_STRIPE777', $auditJson);

        // Toggle Razorpay off and verify GatewayManager drops it for INR, then clear its secret.
        $manager = app(GatewayManager::class);
        $this->assertArrayHasKey('razorpay', $manager->forCurrency('INR'));
        $this->assertArrayHasKey('stripe', $manager->forCurrency('USD'));

        $this->put(route('admin.gateways.update', 'razorpay'), [
            'enabled' => '0',
            'key_id' => 'rzp_live_ADMIN123',
            'clear_key_secret' => '1',
        ])->assertRedirect();

        $this->assertArrayNotHasKey('razorpay', $manager->forCurrency('INR'));
        $this->assertNull(SiteSetting::where('key', 'pg_razorpay_key_secret')->value('value'));
    }

    public function test_admin_can_test_gateway_api_connections(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->put(route('admin.gateways.update', 'razorpay'), [
            'enabled' => '1', 'key_id' => 'rzp_test_1', 'key_secret' => 'rzp_sec_1',
        ]);
        $this->put(route('admin.gateways.update', 'stripe'), [
            'enabled' => '1', 'secret' => 'sk_test_1',
        ]);
        $this->put(route('admin.gateways.update', 'dodo'), [
            'enabled' => '1', 'test_mode' => '1', 'api_key' => 'dodo_key_1',
        ]);

        Http::fake([
            'api.razorpay.com/v1/orders*' => Http::response(['items' => []], 200),
            'api.stripe.com/v1/balance' => Http::response(['object' => 'balance'], 200),
            'test.dodopayments.com/products*' => Http::response(['items' => []], 401),
        ]);

        $this->post(route('admin.gateways.test', 'razorpay'))->assertSessionHas('status');
        $this->post(route('admin.gateways.test', 'stripe'))->assertSessionHas('status');
        $this->post(route('admin.gateways.test', 'dodo'))->assertSessionHas('error');

        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://test.dodopayments.com/products'));
    }

    public function test_dodo_payments_checkout_return_and_standard_webhook(): void
    {
        $admin = $this->admin();
        $rawHookSecret = 'whsec_'.base64_encode('dodo_super_webhook_secret_123456');

        $this->actingAs($admin)->put(route('admin.gateways.update', 'dodo'), [
            'enabled' => '1',
            'test_mode' => '0',
            'api_key' => 'dodo_live_api_key',
            'webhook_secret' => $rawHookSecret,
            'product_id' => 'pdt_host_01',
        ])->assertRedirect();

        Http::fake([
            'live.dodopayments.com/checkouts' => Http::response([
                'session_id' => 'cks_dodo_123',
                'checkout_url' => 'https://checkout.dodopayments.com/session/cks_dodo_123',
            ], 200),
        ]);

        $client = User::factory()->billedAbroad()->create();
        $this->withPlanInCart($client);
        $this->post(route('checkout.store'), ['gateway' => 'dodo', 'terms' => '1', 'plan_domain' => $this->planDomains()])
            ->assertRedirect('https://checkout.dodopayments.com/session/cks_dodo_123');

        $invoice = Invoice::sole();
        $this->assertSame('cks_dodo_123', Payment::where('gateway', 'dodo')->value('gateway_order_id'));

        $cents = (int) round((float) $invoice->total * 100);
        $payload = json_encode([
            'type' => 'payment.succeeded',
            'data' => [
                'payment_id' => 'pay_dodo_999',
                'checkout_session_id' => 'cks_dodo_123',
                'status' => 'succeeded',
                'total_amount' => $cents,
                'currency' => 'USD',
                'metadata' => ['invoice_id' => (string) $invoice->id],
            ],
        ]);
        $msgId = 'msg_test_001';
        $ts = (string) time();
        $sig = 'v1,'.base64_encode(hash_hmac('sha256', "{$msgId}.{$ts}.{$payload}", 'dodo_super_webhook_secret_123456', true));

        // Forged signature rejected
        $this->call('POST', route('webhooks.dodo'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_WEBHOOK_ID' => $msgId,
            'HTTP_WEBHOOK_TIMESTAMP' => $ts,
            'HTTP_WEBHOOK_SIGNATURE' => 'v1,forged',
        ], $payload)->assertStatus(400);
        $this->assertSame('unpaid', $invoice->fresh()->status);

        // Valid Standard Webhooks payload marks paid idempotently
        $validHeaders = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_WEBHOOK_ID' => $msgId,
            'HTTP_WEBHOOK_TIMESTAMP' => $ts,
            'HTTP_WEBHOOK_SIGNATURE' => $sig,
        ];
        $this->call('POST', route('webhooks.dodo'), [], [], [], $validHeaders, $payload)->assertOk();
        $this->call('POST', route('webhooks.dodo'), [], [], [], $validHeaders, $payload)->assertOk();

        $this->assertTrue($invoice->fresh()->isPaid());
        $this->assertSame('pending', Service::sole()->status); // paid hosting waits for its control panel account
        $this->assertSame(1, Payment::where(['gateway' => 'dodo', 'status' => 'captured'])->count());
    }

    public function test_dodo_return_url_verifies_payment_via_api(): void
    {
        $this->actingAs($this->admin())->put(route('admin.gateways.update', 'dodo'), [
            'enabled' => '1', 'test_mode' => '1', 'api_key' => 'dodo_test_key',
        ]);

        Http::fake([
            'test.dodopayments.com/checkouts' => Http::response([
                'session_id' => 'cks_ret_1',
                'checkout_url' => 'https://test.checkout.dodopayments.com/cks_ret_1',
            ], 200),
        ]);

        $client = User::factory()->billedIn()->create();
        $this->withPlanInCart($client);
        $this->post(route('checkout.store'), ['gateway' => 'dodo', 'terms' => '1', 'plan_domain' => $this->planDomains()])
            ->assertRedirect('https://test.checkout.dodopayments.com/cks_ret_1');

        $invoice = Invoice::sole();
        $paise = (int) round((float) $invoice->total * 100);

        Http::fake([
            'test.dodopayments.com/payments/pay_ret_88' => Http::response([
                'payment_id' => 'pay_ret_88',
                'checkout_session_id' => 'cks_ret_1',
                'status' => 'succeeded',
                'total_amount' => $paise,
                'currency' => 'INR',
                'metadata' => ['invoice_id' => (string) $invoice->id],
            ], 200),
        ]);

        $this->get(route('invoices.dodo.return', $invoice).'?payment_id=pay_ret_88')
            ->assertRedirect(route('dashboard.invoices.show', $invoice))
            ->assertSessionHas('status');

        $this->assertTrue($invoice->fresh()->isPaid());
    }

    public function test_offline_bank_upi_checkout_shows_transfer_details_on_invoice(): void
    {
        $this->actingAs($this->admin())->put(route('admin.gateways.update', 'offline'), [
            'enabled' => '1',
            'title' => 'NEFT / IMPS / UPI Transfer',
            'upi_id' => 'ambitionhost@icici',
            'bank_details' => "AmbitionHost Pvt Ltd\nA/C: 9988776655\nIFSC: ICIC0000100",
            'instructions' => 'Send UTR on support ticket.',
        ])->assertRedirect(route('admin.gateways').'#gateway-offline');

        $client = User::factory()->billedIn()->create();
        $this->withPlanInCart($client);

        $this->get(route('checkout'))->assertOk()->assertSee('NEFT / IMPS / UPI Transfer');

        $response = $this->post(route('checkout.store'), ['gateway' => 'offline', 'terms' => '1', 'plan_domain' => $this->planDomains()]);
        $invoice = Invoice::sole();

        $response->assertRedirect(route('dashboard.invoices.show', $invoice));
        $this->get(route('dashboard.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('NEFT / IMPS / UPI Transfer')
            ->assertSee('ambitionhost@icici')
            ->assertSee('ICIC0000100')
            ->assertSee('Send UTR on support ticket.');
    }
}
