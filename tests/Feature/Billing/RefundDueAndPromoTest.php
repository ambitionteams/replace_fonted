<?php

namespace Tests\Feature\Billing;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Orders\OrderManager;
use Illuminate\Support\Facades\Http;

/** Money that came for a closed invoice, and promo codes on orders that cost nothing or are never paid (audit 2026-12-30). */
class RefundDueAndPromoTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        Http::fake(['*' => Http::response(['objectClassName' => 'domain'], 200)]);
    }

    private function order(string $domain, ?string $code = null, array $with = []): Invoice
    {
        $user = User::factory()->billedIn()->create($with);
        $this->withPlanInCart($user);
        if ($code) {
            $this->post(route('cart.promo'), ['code' => $code]);
        }
        $line = array_key_first(session('cart.items'));
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$line => $domain]])->assertSessionHasNoErrors();

        return Invoice::where('user_id', $user->id)->sole();
    }

    public function test_a_payment_for_a_closed_invoice_reaches_staff_and_leaves_the_list_once_refunded(): void
    {
        $invoice = $this->order('twice.in');
        $billing = app(BillingService::class);
        $billing->markPaid($invoice, 'razorpay', 'pay_FIRST', (float) $invoice->total, 'INR');
        $billing->markPaid($invoice, 'razorpay', 'pay_SECOND', (float) $invoice->total, 'INR');
        $late = Payment::where('gateway_payment_id', 'pay_SECOND')->sole();
        $this->assertSame('refund_due', $late->status);
        $this->assertTrue(AuditLog::where('action', 'payment.refund_due')->exists());

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('admin.transactions'))->assertOk()->assertSee('pay_SECOND')->assertSee('To refund');
        $this->get(route('admin.transactions', ['status' => 'refund_due']))->assertOk()->assertSee('pay_SECOND')->assertDontSee('pay_FIRST');
        $this->get(route('admin.invoices', ['status' => 'refund_due']))->assertOk()->assertSee(route('admin.invoices.show', $invoice));
        $this->get(route('admin.invoices.show', $invoice))->assertOk()->assertSee('Payment to refund')->assertSee('pay_SECOND');
        $this->get(route('admin.dashboard'))->assertSee('1 payment to refund');

        $done = route('admin.invoices.refund-done', [$invoice, $late]);
        $this->post($done, [])->assertSessionHasErrorsIn('refundDone', 'reference');
        $this->post($done, ['reference' => 'rfnd_1'])->assertSessionHasNoErrors();
        $this->assertSame('refunded', $late->fresh()->status);
        $this->post($done, ['reference' => 'rfnd_1'])->assertNotFound();
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->get(route('admin.invoices.show', $invoice))->assertDontSee('Payment to refund');
    }

    public function test_only_staff_who_refund_can_close_it_and_only_on_its_own_invoice(): void
    {
        $invoice = $this->order('own.in');
        $other = $this->order('other.in');
        $late = $invoice->payments()->create(['gateway' => 'razorpay', 'gateway_payment_id' => 'pay_L', 'currency' => 'INR', 'amount' => 5, 'status' => 'refund_due']);

        $this->actingAs(User::factory()->create(['role' => 'support']))->post(route('admin.invoices.refund-done', [$invoice, $late]), ['reference' => 'x'])->assertForbidden();
        $this->actingAs($invoice->user)->post(route('admin.invoices.refund-done', [$invoice, $late]), ['reference' => 'x'])->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.invoices.refund-done', [$other, $late]), ['reference' => 'x'])->assertNotFound();
        $this->assertSame('refund_due', $late->fresh()->status);
    }

    public function test_an_order_a_promo_code_makes_free_is_paid_at_once(): void
    {
        PromoCode::create(['code' => 'FREE', 'type' => 'percent', 'value' => 100, 'is_active' => true]);

        $invoice = $this->order('free.in', 'FREE');

        $this->assertSame(['paid', '0.00'], [$invoice->status, (string) $invoice->total]);
        $this->assertSame('paid', $invoice->order->status);
    }

    public function test_an_unpaid_order_with_a_promo_code_is_cancelled_and_gives_the_code_back(): void
    {
        $promo = PromoCode::create(['code' => 'ONE', 'type' => 'percent', 'value' => 50, 'max_uses' => 1, 'is_active' => true]);
        $invoice = $this->order('half.in', 'ONE');
        $this->assertSame(1, $promo->fresh()->used_count);

        $this->travel(60)->days();
        $this->artisan('billing:process-overdue')->assertSuccessful();

        $this->assertSame(['cancelled', 'cancelled', 0], [$invoice->fresh()->status, $invoice->order->fresh()->status, $promo->fresh()->used_count]);

        app(OrderManager::class)->setPending($invoice->order->fresh());
        $this->assertSame(1, $promo->fresh()->used_count, 'the order wants its code again');
    }

    public function test_a_paid_order_cancelled_later_keeps_its_promo_code_used(): void
    {
        $promo = PromoCode::create(['code' => 'ONE', 'type' => 'percent', 'value' => 50, 'max_uses' => 1, 'is_active' => true]);
        $invoice = $this->order('paid.in', 'ONE');
        app(BillingService::class)->markPaid($invoice, 'razorpay', 'pay_1', (float) $invoice->total, 'INR');

        app(OrderManager::class)->cancel($invoice->order->fresh());

        $this->assertSame(1, $promo->fresh()->used_count);
    }
}
