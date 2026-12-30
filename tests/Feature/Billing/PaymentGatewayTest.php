<?php

namespace Tests\Feature\Billing;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Http;

class PaymentGatewayTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.razorpay' => ['key_id' => 'rzp_test_key', 'key_secret' => 'rzp_secret', 'webhook_secret' => 'rzp_hook'],
            'services.stripe' => ['secret' => 'sk_test_x', 'webhook_secret' => 'whsec_x'],
        ]);
    }

    private function orderWithRazorpay(): Invoice
    {
        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_TEST1', 'amount' => 0, 'currency' => 'INR'])]);
        $this->withPlanInCart(User::factory()->billedIn()->create());

        $this->get(route('checkout'))->assertSee('Razorpay')->assertSee('UPI, RuPay, cards');
        $this->post(route('checkout.store'), ['gateway' => 'razorpay', 'terms' => '1', 'plan_domain' => $this->planDomains()])
            ->assertOk()->assertSee('checkout.razorpay.com', false)->assertSee('order_TEST1');

        Http::assertSent(fn ($r) => $r->url() === 'https://api.razorpay.com/v1/orders'
            && $r['currency'] === 'INR' && $r['amount'] === (int) round((float) Invoice::sole()->total * 100));

        return Invoice::sole();
    }

    public function test_razorpay_callback_needs_a_valid_signature(): void
    {
        $invoice = $this->orderWithRazorpay();

        $this->post(route('invoices.razorpay.callback', $invoice), [
            'razorpay_order_id' => 'order_TEST1', 'razorpay_payment_id' => 'pay_1', 'razorpay_signature' => 'forged',
        ])->assertSessionHas('error');
        $this->assertSame('unpaid', $invoice->fresh()->status);

        $this->post(route('invoices.razorpay.callback', $invoice), [
            'razorpay_order_id' => 'order_TEST1', 'razorpay_payment_id' => 'pay_1',
            'razorpay_signature' => hash_hmac('sha256', 'order_TEST1|pay_1', 'rzp_secret'),
        ])->assertSessionHas('status');

        $this->assertTrue($invoice->fresh()->isPaid());
        $this->assertSame('pending', Service::sole()->status); // paid hosting waits for its control panel account
        $this->assertSame(['captured'], Payment::pluck('status')->all()); // the attempt was completed, not duplicated
    }

    public function test_razorpay_webhook_is_verified_and_idempotent(): void
    {
        $invoice = $this->orderWithRazorpay();
        $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => [
            'id' => 'pay_2', 'order_id' => 'order_TEST1', 'status' => 'captured',
            'amount' => (int) round((float) $invoice->total * 100), 'currency' => 'INR',
        ]]]]);
        $send = fn (string $sig) => $this->call('POST', route('webhooks.razorpay'), [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $sig], $body);

        $send('bad')->assertStatus(400);
        $this->assertSame('unpaid', $invoice->fresh()->status);

        $good = hash_hmac('sha256', $body, 'rzp_hook');
        $send($good)->assertOk();
        $number = $invoice->fresh()->number;
        $send($good)->assertOk();

        $this->assertNotNull($number);
        $this->assertSame($number, $invoice->fresh()->number);
        $this->assertSame(1, Payment::where('status', 'captured')->count());
    }

    public function test_payment_for_the_wrong_amount_does_not_mark_the_invoice_paid(): void
    {
        $invoice = $this->orderWithRazorpay();
        $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => [
            'id' => 'pay_3', 'order_id' => 'order_TEST1', 'status' => 'captured', 'amount' => 100, 'currency' => 'INR',
        ]]]]);
        $this->call('POST', route('webhooks.razorpay'), [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'rzp_hook')], $body)->assertOk();

        $this->assertSame('unpaid', $invoice->fresh()->status);
        $this->assertSame('refund_due', Payment::where('gateway_payment_id', 'pay_3')->value('status')); // the money arrived: staff see it
    }

    public function test_stripe_checkout_session_return_and_webhook(): void
    {
        Http::fake([
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1']),
        ]);
        $this->withPlanInCart(User::factory()->billedAbroad()->create());
        $this->post(route('checkout.store'), ['gateway' => 'stripe', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');
        $invoice = Invoice::sole();
        $cents = (int) round((float) $invoice->total * 100);
        Http::assertSent(fn ($r) => str_contains($r->body(), 'line_items%5B0%5D%5Bprice_data%5D%5Bunit_amount%5D='.$cents));

        // Unpaid session: nothing changes.
        Http::fake(['api.stripe.com/v1/checkout/sessions/cs_test_1' => Http::response([
            'id' => 'cs_test_1', 'payment_status' => 'unpaid', 'metadata' => ['invoice_id' => (string) $invoice->id], 'amount_total' => $cents, 'currency' => 'usd',
        ])]);
        $this->get(route('invoices.stripe.return', $invoice).'?session_id=cs_test_1')->assertSessionHas('error');
        $this->assertSame('unpaid', $invoice->fresh()->status);

        // Signed webhook marks it paid.
        $body = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_test_1', 'payment_status' => 'paid', 'payment_intent' => 'pi_1', 'amount_total' => $cents, 'currency' => 'usd',
            'metadata' => ['invoice_id' => (string) $invoice->id],
        ]]]);
        $t = time();
        $headers = fn (string $sig) => ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$t},v1={$sig}"];

        $this->call('POST', route('webhooks.stripe'), [], [], [], $headers('nope'), $body)->assertStatus(400);
        $this->call('POST', route('webhooks.stripe'), [], [], [], $headers(hash_hmac('sha256', $t.'.'.$body, 'whsec_x')), $body)->assertOk();

        $this->assertTrue($invoice->fresh()->isPaid());
        $this->assertSame('pi_1', Payment::where('status', 'captured')->value('gateway_payment_id'));
    }

    public function test_gateway_outage_keeps_the_order_and_offers_to_pay_again(): void
    {
        Http::fake(['api.razorpay.com/*' => Http::response(['error' => 'down'], 503)]);
        $this->withPlanInCart(User::factory()->billedIn()->create());

        $this->post(route('checkout.store'), ['gateway' => 'razorpay', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertSessionHas('error');

        $invoice = Invoice::sole();
        $this->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertSee('Pay now')->assertSee('Razorpay');
    }
}
