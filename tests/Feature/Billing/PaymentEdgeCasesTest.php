<?php

namespace Tests\Feature\Billing;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\WalletService;
use App\Services\Brand\BrandService;
use Illuminate\Support\Facades\Http;

/** Money must end in exactly one place and staff must be able to see it, whatever the gateway sends and when (audit 2026-12-31). */
class PaymentEdgeCasesTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.razorpay' => ['key_id' => 'rzp_test_key', 'key_secret' => 'rzp_secret', 'webhook_secret' => 'rzp_hook'],
            'services.stripe' => ['secret' => 'sk_test_x', 'webhook_secret' => 'whsec_x'],
            'admin.require_two_factor' => false,
        ]);
        foreach (['dodo_enabled' => '1', 'dodo_test_api_key' => 'dodo_x', 'dodo_mode' => 'test'] as $k => $v) {
            SiteSetting::updateOrCreate(['key' => "pg_{$k}"], ['value' => $v]);
        }
        app(BrandService::class)->flush();
        Http::fake(['*' => Http::response([])]);
    }

    private function invoice(User $user, float $amount = 500, array $with = [], array $attempt = []): Invoice
    {
        $invoice = Invoice::create($with + ['user_id' => $user->id, 'status' => 'unpaid', 'type' => 'tax', 'currency' => 'INR', 'tax_type' => 'none', 'subtotal' => $amount, 'total' => $amount, 'billing' => $user->billingSnapshot(), 'due_at' => today()->addDays(3)]);
        $invoice->items()->create(['kind' => 'custom', 'description' => 'Work', 'amount' => $amount]);
        if ($attempt) {
            Payment::create($attempt + ['invoice_id' => $invoice->id, 'currency' => $invoice->currency, 'amount' => $amount, 'status' => 'created']);
        }

        return $invoice;
    }

    private function razorpay(string $order, string $payment, float $amount, string $currency = 'INR')
    {
        $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => $payment, 'order_id' => $order, 'status' => 'captured', 'amount' => (int) round($amount * 100), 'currency' => $currency]]]]);

        return $this->call('POST', route('webhooks.razorpay'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'rzp_hook')], $body);
    }

    private function stripe(string $session, int $invoiceId, float $amount, string $currency = 'usd')
    {
        $body = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => $session, 'payment_status' => 'paid', 'payment_intent' => 'pi_'.$session, 'amount_total' => (int) round($amount * 100), 'currency' => $currency, 'metadata' => ['invoice_id' => (string) $invoiceId]]]]);
        $t = time();

        return $this->call('POST', route('webhooks.stripe'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$t},v1=".hash_hmac('sha256', $t.'.'.$body, 'whsec_x')], $body);
    }

    public function test_the_webhook_before_the_return_page_leaves_one_payment(): void
    {
        $user = User::factory()->billedIn()->create();
        $invoice = $this->invoice($user, 500, [], ['gateway' => 'razorpay', 'gateway_order_id' => 'order_1']);

        $this->razorpay('order_1', 'pay_1', 500)->assertOk();
        $this->actingAs($user)->post(route('invoices.razorpay.callback', $invoice), ['razorpay_order_id' => 'order_1', 'razorpay_payment_id' => 'pay_1',
            'razorpay_signature' => hash_hmac('sha256', 'order_1|pay_1', 'rzp_secret')])->assertSessionHas('status');

        $this->assertSame(['captured'], Payment::pluck('status')->all());
        $this->assertTrue($invoice->fresh()->isPaid());
    }

    public function test_the_payment_id_of_another_order_never_pays_this_invoice(): void
    {
        $user = User::factory()->billedIn()->create();
        $cheap = $this->invoice($user, 10, [], ['gateway' => 'razorpay', 'gateway_order_id' => 'order_cheap']);
        $dear = $this->invoice($user, 5000, [], ['gateway' => 'razorpay', 'gateway_order_id' => 'order_dear']);

        $this->actingAs($user)->post(route('invoices.razorpay.callback', $dear), ['razorpay_order_id' => 'order_cheap', 'razorpay_payment_id' => 'pay_1',
            'razorpay_signature' => hash_hmac('sha256', 'order_cheap|pay_1', 'rzp_secret')]);

        $this->assertSame(['unpaid', 'unpaid'], [$cheap->fresh()->status, $dear->fresh()->status]);
        $this->assertSame(0, Payment::where('status', '!=', 'created')->count());
    }

    public function test_money_of_another_amount_or_currency_reaches_the_refund_list(): void
    {
        $user = User::factory()->billedIn()->create();
        $invoice = $this->invoice($user, 500, [], ['gateway' => 'razorpay', 'gateway_order_id' => 'order_1']);
        $invoice->payments()->create(['gateway' => 'banktransfer', 'gateway_payment_id' => 'UTR-1', 'currency' => 'INR', 'amount' => 200, 'status' => 'captured']); // paid in part meanwhile

        $this->razorpay('order_1', 'pay_1', 500)->assertOk();
        $this->razorpay('order_1', 'pay_1', 500)->assertOk();
        $this->razorpay('order_1', 'pay_2', 300, 'USD')->assertOk();

        $this->assertSame('unpaid', $invoice->fresh()->status);
        $this->assertSame(300.0, $invoice->fresh()->balance());
        $this->assertSame(['pay_1', 'pay_2'], Payment::where('status', 'refund_due')->orderBy('id')->pluck('gateway_payment_id')->all());
        $this->assertSame(2, AuditLog::where('action', 'payment.refund_due')->count());
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.transactions', ['status' => 'refund_due']))->assertSee('pay_1')->assertSee('pay_2');
    }

    public function test_a_stripe_payment_of_another_website_leaves_our_invoice_alone(): void
    {
        $invoice = $this->invoice(User::factory()->billedAbroad()->create(), 20, ['currency' => 'USD'], ['gateway' => 'stripe', 'gateway_order_id' => 'cs_ours']);

        $this->stripe('cs_foreign', $invoice->id, 20)->assertOk();
        $this->assertSame('unpaid', $invoice->fresh()->status);

        $this->stripe('cs_ours', $invoice->id, 20)->assertOk();
        $this->stripe('cs_ours', $invoice->id, 20)->assertOk();
        $this->assertTrue($invoice->fresh()->isPaid());
        $this->assertSame(['captured'], Payment::pluck('status')->all());
    }

    public function test_a_dodo_payment_of_another_website_leaves_our_invoice_alone(): void
    {
        $this->mock(\App\Services\Payments\GatewayManager::class)->shouldReceive('dodo->verifyWebhook')->andReturn(true); // the signature has its own test
        $user = User::factory()->billedAbroad()->create();
        $never = $this->invoice($user, 20, ['currency' => 'USD']);
        $ours = $this->invoice($user, 30, ['currency' => 'USD'], ['gateway' => 'dodo', 'gateway_order_id' => 'cks_ours']);
        $send = fn (Invoice $i, string $id, ?string $session) => $this->postJson(route('webhooks.dodo'), ['type' => 'payment.succeeded', 'data' => array_filter(['payment_id' => $id, 'status' => 'succeeded',
            'total_amount' => (int) ($i->total * 100), 'currency' => 'USD', 'checkout_session_id' => $session, 'metadata' => ['invoice_id' => (string) $i->id]])])->assertOk();

        $send($never, 'pay_a', null);
        $send($ours, 'pay_b', 'cks_foreign');
        $this->assertSame(['unpaid', 'unpaid'], [$never->fresh()->status, $ours->fresh()->status]);

        $send($ours, 'pay_c', 'cks_ours');
        $this->assertTrue($ours->fresh()->isPaid());
    }

    public function test_dodo_webhooks_need_a_fresh_and_right_signature(): void
    {
        config(['services.dodo.webhook_secret' => 'whsec_'.base64_encode('made-up')]);
        $body = '{"type":"payment.succeeded","data":{}}';
        $gateway = app(\App\Services\Payments\GatewayManager::class)->dodo();
        $sign = fn (int $t, string $key = 'made-up') => 'v1,'.base64_encode(hash_hmac('sha256', "msg_1.{$t}.{$body}", $key, true));

        $this->assertTrue($gateway->verifyWebhook($body, 'msg_1', (string) time(), $sign(time())));
        $this->assertFalse($gateway->verifyWebhook($body, 'msg_1', (string) time(), $sign(time(), 'other')));
        $this->assertFalse($gateway->verifyWebhook($body, 'msg_1', (string) (time() - 900), $sign(time() - 900)));
        $this->assertFalse($gateway->verifyWebhook($body.' ', 'msg_1', (string) time(), $sign(time())));
    }

    public function test_a_payment_for_an_invoice_cancelled_meanwhile_is_kept_for_refund_and_starts_nothing(): void
    {
        $this->withPlanInCart($user = User::factory()->billedIn()->create());
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()]);
        $invoice = Invoice::where('user_id', $user->id)->sole();
        Payment::create(['invoice_id' => $invoice->id, 'gateway' => 'razorpay', 'gateway_order_id' => 'order_1', 'currency' => 'INR', 'amount' => $invoice->total, 'status' => 'created']);
        app(\App\Services\Orders\OrderManager::class)->cancel($invoice->order);

        $this->razorpay('order_1', 'pay_1', (float) $invoice->total)->assertOk();

        $this->assertSame(['cancelled', 'cancelled'], [$invoice->fresh()->status, $invoice->order->fresh()->status]);
        $this->assertSame('refund_due', Payment::where('gateway_payment_id', 'pay_1')->value('status'));
        $this->assertSame(0, $user->services()->where('status', '!=', 'cancelled')->count());
    }

    public function test_the_share_of_an_invoice_closed_meanwhile_in_a_pay_all_goes_to_the_refund_list(): void
    {
        $user = User::factory()->billedIn()->create();
        [$kept, $gone] = [$this->invoice($user, 500), $this->invoice($user, 300)];
        $billing = app(BillingService::class);
        $all = $billing->massPay($user, 'INR');
        $gone->update(['status' => 'cancelled']); // for example an upgrade invoice replaced by a newer one

        $billing->markPaid($all, 'razorpay', 'pay_ALL', 800.0, 'INR');

        $this->assertSame(['paid', 'paid', 'cancelled'], [$all->fresh()->status, $kept->fresh()->status, $gone->fresh()->status]);
        $share = Payment::where('invoice_id', $gone->id)->sole();
        $this->assertSame(['refund_due', 300.0], [$share->status, (float) $share->amount]);
    }

    public function test_cancelling_an_invoice_closes_the_open_pay_all_that_holds_it(): void
    {
        $user = User::factory()->billedIn()->create();
        [$a, , $c] = [$this->invoice($user, 500), $this->invoice($user, 300), $this->invoice($user, 100)];
        $admin = User::factory()->create(['role' => 'admin']);
        $billing = app(BillingService::class);

        $all = $billing->massPay($user, 'INR');
        $this->actingAs($admin)->post(route('admin.invoices.cancel', $a))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $all->fresh()->status);

        $all = $billing->massPay($user, 'INR');
        $this->actingAs($admin)->post(route('admin.invoices.bulk'), ['bulk_action' => 'cancel', 'ids' => [$c->id]])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $all->fresh()->status);
    }

    public function test_a_wallet_payment_of_a_paid_invoice_takes_no_money(): void
    {
        $user = User::factory()->billedIn()->create();
        $invoice = $this->invoice($user, 500);
        $wallet = app(WalletService::class);
        $wallet->topUp($user, User::factory()->create(['role' => 'admin']), 1000, 'INR', 'bank', 'UTR-TOP');
        app(BillingService::class)->markPaid($invoice, 'razorpay', 'pay_1', 500.0, 'INR');

        try {
            $wallet->payInvoice($invoice); // the copy in memory still says unpaid
        } catch (\Throwable) {
        }

        $this->assertSame(1000.0, (float) $user->fresh()->wallet_balance);
    }
}
