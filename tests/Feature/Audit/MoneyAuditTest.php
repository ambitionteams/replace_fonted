<?php

namespace Tests\Feature\Audit;

use App\Models\{Domain, Invoice, PromoCode, Service, User};
use App\Services\Billing\{BillingService, InvoiceEditor, RefundService, WalletService};
use App\Services\Cart\Promotions;
use App\Services\Orders\OrderManager;
use App\Services\Pricing\PricingService;
use App\Services\Reports\SalesReport;
use App\Support\TransactionIds;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Admin\WhmcsSource;
use Tests\Feature\Billing\BillingTestCase;

/** Each test states what SHOULD happen: a failure is the bug. */
class MoneyAuditTest extends BillingTestCase
{
    use WhmcsSource;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        Http::fake(['*' => Http::response(['objectClassName' => 'domain'], 200)]);
    }

    private function client(): User { return User::factory()->billedIn()->create(); }

    private function service(User $u, array $with = []): Service
    {
        return Service::create($with + ['user_id' => $u->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually', 'domain' => 'a.in',
            'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 1000, 'activated_at' => now()->subYear(), 'next_due_at' => now()->addMonths(6)]);
    }

    private function whmcs(): void
    {
        $this->bootWhmcs();
        $db = DB::connection('whmcs');
        $db->table('tblinvoices')->insert(['id' => 700, 'userid' => 1, 'invoicenum' => '', 'status' => 'Unpaid', 'date' => '2026-12-01', 'duedate' => '2026-12-08',
            'datepaid' => '0000-00-00 00:00:00', 'subtotal' => 1000, 'tax' => 180, 'tax2' => 0, 'total' => 680, 'taxrate' => 18, 'taxrate2' => 0]);
        $db->table('tblinvoiceitems')->insert(['id' => 7000, 'invoiceid' => 700, 'userid' => 1, 'type' => '', 'relid' => 0, 'description' => 'Work', 'amount' => 1000]);
        $db->table('tblinvoices')->insert(['id' => 701, 'userid' => 1, 'invoicenum' => '', 'status' => 'Paid', 'date' => '2024-05-01', 'duedate' => '2024-05-08',
            'datepaid' => '2024-05-03 10:00:00', 'subtotal' => 100, 'tax' => 0, 'tax2' => 0, 'total' => 100, 'taxrate' => 0, 'taxrate2' => 0]);
        $db->table('tblinvoiceitems')->insert(['id' => 7010, 'invoiceid' => 701, 'userid' => 1, 'type' => '', 'relid' => 0, 'description' => 'Work', 'amount' => 100]);
        $db->table('tblaccounts')->insert(['id' => 91, 'userid' => 1, 'invoiceid' => 701, 'gateway' => 'banktransfer', 'transid' => 'UTR99887766', 'date' => '2024-05-03 10:00:00', 'amountin' => 100]);
        $this->artisan('whmcs:import')->assertSuccessful();
    }

    public function test_wallet_takes_no_more_than_what_is_left_after_whmcs_credit(): void
    {
        $this->whmcs();
        $i = Invoice::where('legacy_whmcs_invoice_id', 700)->sole();
        $this->assertEquals(680.0, $i->balance());
        $this->assertLessThanOrEqual(680.0, app(WalletService::class)->priceOf($i));
    }

    public function test_whmcs_payment_keeps_its_date_on_the_invoice(): void
    {
        $this->whmcs();
        $this->assertStringContainsString('2024', Invoice::where('legacy_whmcs_invoice_id', 701)->sole()->transactions()[0]['date']);
    }

    public function test_a_whmcs_transaction_id_is_known_as_used(): void
    {
        $this->whmcs();
        $this->assertNotNull(TransactionIds::usedBy('UTR99887766'));
    }

    public function test_upgrade_of_ten_mailboxes_bills_ten(): void
    {
        $p = app(PricingService::class);
        foreach (['workspace', 'email'] as $g) {
            $plans = $p->plans($g);
            foreach ($plans as $a) foreach ($plans as $b) foreach (['annually', 'monthly'] as $c) {
                $qa = $p->quote($a['slug'], $c, 'INR'); $qb = $p->quote($b['slug'], $c, 'INR');
                if (! $qa || ! $qb || $qb['renewal'] <= $qa['renewal']) continue;
                $s = $this->service($this->client(), ['plan_slug' => $a['slug'], 'group' => $g, 'cycle' => $c, 'quantity' => 10, 'recurring_amount' => $qa['renewal'] * 10, 'next_due_at' => now()->addMonth()]);
                $inv = app(BillingService::class)->upgradeService($s, $b['slug']);
                app(BillingService::class)->markPaid($inv, 'razorpay', 'pay_up', (float) $inv->total, 'INR');
                $this->assertEquals($qb['renewal'] * 10, (float) $s->fresh()->recurring_amount, "{$a['slug']} to {$b['slug']}, was ".($qa['renewal'] * 10).', charge '.$inv->subtotal);
                return;
            }
        }
        $this->markTestSkipped('no pair');
    }

    public function test_downgrade_of_ten_mailboxes_bills_ten(): void
    {
        $p = app(PricingService::class);
        foreach (['workspace', 'email'] as $g) foreach ($p->plans($g) as $a) foreach ($p->plans($g) as $b) foreach (['annually', 'monthly'] as $c) {
            $qa = $p->quote($a['slug'], $c, 'INR'); $qb = $p->quote($b['slug'], $c, 'INR');
            if (! $qa || ! $qb || $qb['renewal'] >= $qa['renewal']) continue;
            $s = $this->service($this->client(), ['plan_slug' => $a['slug'], 'group' => $g, 'cycle' => $c, 'quantity' => 10, 'recurring_amount' => $qa['renewal'] * 10]);
            $this->assertTrue(app(BillingService::class)->scheduleDowngrade($s, $b['slug']));
            $this->assertEquals($qb['renewal'] * 10, (float) app(BillingService::class)->renewService($s->fresh())->subtotal);
            return;
        }
        $this->markTestSkipped('no pair');
    }

    public function test_free_lines_and_quotes_are_sales(): void
    {
        $u = $this->client();
        $i = app(BillingService::class)->staffInvoice($u, 'INR', [], [], [['description' => 'Migration work', 'amount' => 5000]], now()->addDay());
        app(BillingService::class)->markPaid($i, 'razorpay', 'pay_c', (float) $i->total, 'INR');
        $this->assertEquals(5000.0, app(SalesReport::class)->sales('30d')['INR']['totals']['total']);
    }

    public function test_staff_order_renews_a_domain_at_its_own_price(): void
    {
        $u = $this->client();
        $d = Domain::create(['user_id' => $u->id, 'name' => 'old.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 321, 'registered_at' => now()->subYear(), 'expires_at' => now()->addMonth()]);
        $staff = User::factory()->create(['role' => 'admin']);
        [$i] = app(OrderManager::class)->placeForClient($u, $staff, ['domains' => [['action' => 'renew', 'domain_id' => $d->id, 'years' => 1]], 'payment' => 'invoice']);
        $this->assertEquals(321.0, (float) $i->subtotal);
    }

    public function test_staff_order_does_not_renew_past_the_registry_limit(): void
    {
        $u = $this->client();
        $d = Domain::create(['user_id' => $u->id, 'name' => 'old.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 321, 'registered_at' => now()->subYear(), 'expires_at' => now()->addYears(8)]);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(OrderManager::class)->placeForClient($u, User::factory()->create(['role' => 'admin']), ['domains' => [['action' => 'renew', 'domain_id' => $d->id, 'years' => 10]], 'payment' => 'invoice']);
    }

    public function test_once_per_client_code_stays_used_after_a_paid_order_is_cancelled(): void
    {
        $promo = PromoCode::create(['code' => 'ONCE', 'type' => 'percent', 'value' => 50, 'once_per_client' => true, 'is_active' => true]);
        $u = $this->client();
        $this->withPlanInCart($u);
        $this->post(route('cart.promo'), ['code' => 'ONCE']);
        $line = array_key_first(session('cart.items'));
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$line => 'paid.in']])->assertSessionHasNoErrors();
        $i = Invoice::where('user_id', $u->id)->sole();
        app(BillingService::class)->markPaid($i, 'razorpay', 'pay_1', (float) $i->total, 'INR');
        app(OrderManager::class)->cancel($i->order->fresh());
        $r = app(Promotions::class)->evaluate($promo->fresh(), [['type' => 'plan', 'group' => 'shared', 'amount' => 1000]], 'INR', $u);
        $this->assertNotNull($r['error'], 'code usable again, discount '.$r['discount']);
    }

    public function test_amount_of_an_unpaid_quote_invoice_can_be_edited(): void
    {
        $u = $this->client();
        $q = app(\App\Services\Billing\QuoteService::class)->create($u, User::factory()->create(['role' => 'admin']), 'Q', [['description' => 'Job', 'amount' => 100]], now()->addWeek()->toDateString());
        $i = app(\App\Services\Billing\QuoteService::class)->convertToInvoice($q);
        $this->assertTrue(InvoiceEditor::canPrice($i, $i->items->first()));
    }

    public function test_credit_note_year_follows_the_indian_date(): void
    {
        $u = $this->client();
        $i = app(BillingService::class)->staffInvoice($u, 'INR', [], [], [['description' => 'W', 'amount' => 100]], now()->addDay());
        app(BillingService::class)->markPaid($i, 'razorpay', 'pay_c', (float) $i->total, 'INR');
        $this->travelTo(Carbon::parse('2027-03-31 20:00')); // 1 April 01:30 in India
        $cn = app(RefundService::class)->issue($i, User::factory()->create(['role' => 'admin']), 10, 'bank', 'r', 'R1');
        $this->assertStringStartsWith('CN/2027-28/', $cn->number);
    }
}
