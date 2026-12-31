<?php

namespace Tests\Feature\Audit;

use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Registrar;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Support\WhmcsSync;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Admin\WhmcsSource;
use Tests\Feature\Billing\BillingTestCase;

/** Every test states the RIGHT behaviour: a failure is the finding. */
class WhmcsAuditTest extends BillingTestCase
{
    use WhmcsSource;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootWhmcs();
        config(['admin.require_two_factor' => false]);
        $this->travelTo(Carbon::parse('2026-12-30 06:00'));
    }

    private function w(string $t) { return DB::connection('whmcs')->table($t); }

    private function import(): void { $this->artisan('whmcs:import')->assertSuccessful(); }

    private function client(int $id, array $with = []): void
    {
        $this->w('tblclients')->insert($with + ['id' => $id, 'firstname' => 'C', 'lastname' => (string) $id, 'email' => "c{$id}@example.in", 'country' => 'IN', 'state' => 'Delhi', 'status' => 'Active', 'currency' => 1, 'password' => md5('pw'.$id)]);
    }

    private function user(int $id): User { return User::where('legacy_whmcs_client_id', $id)->firstOrFail(); }

    public function test_a_mapped_domain_keeps_its_registrar_account(): void
    {
        $one = Registrar::create(['name' => 'NC one', 'module' => 'namecheap', 'is_active' => true, 'credentials' => []]);
        $two = Registrar::create(['name' => 'NC two', 'module' => 'namecheap', 'is_active' => true, 'credentials' => []]);
        $this->import();
        $d = Domain::where('legacy_whmcs_domain_id', 20)->firstOrFail();
        $d->forceFill(['registrar_id' => $one->id, 'mapped_at' => now()])->save();
        $this->artisan('whmcs:sync', ['--force' => true, '--full' => true])->assertSuccessful();
        $this->assertSame([$one->id, true], [$d->fresh()->registrar_id, $d->fresh()->mapped_at !== null]);
    }

    public function test_a_mapped_domain_of_an_unknown_whmcs_registrar_stays_mapped(): void
    {
        $this->w('tbldomains')->update(['registrar' => 'resellerclub']);
        $one = Registrar::create(['name' => 'NC one', 'module' => 'namecheap', 'is_active' => true, 'credentials' => []]);
        $this->import();
        $d = Domain::where('legacy_whmcs_domain_id', 20)->firstOrFail();
        $d->forceFill(['registrar_id' => $one->id, 'mapped_at' => now()])->save();
        $this->artisan('whmcs:sync', ['--force' => true, '--full' => true])->assertSuccessful();
        $this->assertSame($one->id, $d->fresh()->registrar_id);
    }

    public function test_html_entities_in_names_are_decoded(): void
    {
        $this->client(3, ['firstname' => 'Sean', 'lastname' => 'O&#039;Neil', 'companyname' => 'Shah &amp; Sons', 'address1' => 'Plot 4 &amp; 5', 'state' => 'Jammu &amp; Kashmir']);
        $this->import();
        $u = $this->user(3);
        $this->assertSame(["Sean O'Neil", 'Shah & Sons', 'Plot 4 & 5', '01'], [$u->name, $u->company, $u->address_line1, $u->state]);
    }

    public function test_the_credit_of_a_merged_client_is_not_lost(): void
    {
        $this->client(3, ['email' => 'PRIYA@example.in', 'credit' => 500]);
        $this->import();
        $this->assertEquals(750.50, (float) $this->user(1)->wallet_balance);
    }

    public function test_a_merged_client_keeps_its_currency(): void
    {
        $this->client(3, ['email' => 'JOHN@example.com', 'currency' => 1]); // John (2) is billed in USD
        $this->w('tblhosting')->insert(['id' => 60, 'userid' => 3, 'packageid' => 1, 'domain' => 'x.in', 'billingcycle' => 'Annually', 'domainstatus' => 'Active', 'regdate' => '2024-03-01', 'nextduedate' => '2027-03-01', 'firstpaymentamount' => 3000, 'amount' => 3000]);
        $this->import();
        $s = Service::where('legacy_whmcs_service_id', 60)->firstOrFail();
        $this->assertSame(['3000.00', 'INR'], [$s->recurring_amount, $s->currency]);
    }

    public function test_a_client_who_gave_up_an_email_does_not_get_the_next_owners_services(): void
    {
        $this->client(3, ['email' => 'shared@example.in']);
        $this->import();
        $this->w('tblclients')->where('id', 3)->update(['email' => 'new@example.in']);
        $this->client(4, ['email' => 'shared@example.in']);
        $this->w('tblhosting')->insert(['id' => 60, 'userid' => 4, 'packageid' => 1, 'domain' => 'four.in', 'billingcycle' => 'Annually', 'domainstatus' => 'Active', 'regdate' => '2024-03-01', 'nextduedate' => '2027-03-01', 'firstpaymentamount' => 3000, 'amount' => 3000]);
        $this->import();
        $this->assertNotSame($this->user(3)->id, Service::where('legacy_whmcs_service_id', 60)->value('user_id'));
    }

    public function test_a_line_removed_from_an_open_whmcs_invoice_is_not_renewed(): void
    {
        $this->w('tbldomains')->where('id', 20)->update(['registrationperiod' => 1]);
        $this->w('tblinvoices')->insert(['id' => 500, 'userid' => 1, 'invoicenum' => '', 'status' => 'Unpaid', 'date' => '2026-12-20', 'duedate' => '2027-01-05', 'datepaid' => '0000-00-00 00:00:00', 'subtotal' => 1799, 'total' => 1799]);
        $this->w('tblinvoiceitems')->insert([
            ['id' => 5000, 'invoiceid' => 500, 'userid' => 1, 'type' => 'Hosting', 'relid' => 10, 'description' => 'Hosting', 'amount' => 1000],
            ['id' => 5001, 'invoiceid' => 500, 'userid' => 1, 'type' => 'Domain', 'relid' => 20, 'description' => 'Domain', 'amount' => 799]]);
        $this->import();
        $this->w('tblinvoiceitems')->where('id', 5001)->delete();
        $this->w('tblinvoices')->where('id', 500)->update(['subtotal' => 1000, 'total' => 1000]);
        $this->artisan('whmcs:sync', ['--force' => true, '--full' => true])->assertSuccessful();
        WhmcsSync::close(true);
        $i = Invoice::where('legacy_whmcs_invoice_id', 500)->firstOrFail();
        app(BillingService::class)->markPaid($i, 'razorpay', 'pay_1', 1000, 'INR');
        $this->assertSame([1, null], [$i->items()->count(), Domain::where('legacy_whmcs_domain_id', 20)->value('pending_action')]);
    }

    public function test_merged_whmcs_invoices_are_asked_once(): void
    {
        foreach ([500, 501] as $id) {
            $this->w('tblinvoices')->insert(['id' => $id, 'userid' => 1, 'invoicenum' => '', 'status' => 'Unpaid', 'date' => '2026-12-20', 'duedate' => '2027-01-05', 'datepaid' => '0000-00-00 00:00:00', 'subtotal' => 100, 'total' => 100]);
            $this->w('tblinvoiceitems')->insert(['id' => $id * 10, 'invoiceid' => $id, 'userid' => 1, 'type' => '', 'relid' => 0, 'description' => 'Work', 'amount' => 100]);
        }
        $this->import();
        // WHMCS "Merge": the lines move to the last invoice, the other invoice is deleted.
        $this->w('tblinvoiceitems')->where('invoiceid', 500)->update(['invoiceid' => 501]);
        $this->w('tblinvoices')->where('id', 500)->delete();
        $this->w('tblinvoices')->where('id', 501)->update(['subtotal' => 200, 'total' => 200]);
        $this->artisan('whmcs:sync', ['--force' => true, '--full' => true])->assertSuccessful();
        WhmcsSync::close(true);
        $this->assertEquals(200.0, (float) app(BillingService::class)->massPay($this->user(1), 'INR')->total);
    }

    public function test_an_imported_payment_prints_its_own_date(): void
    {
        $this->import();
        $i = Invoice::where('legacy_whmcs_invoice_id', 30)->with('payments')->firstOrFail();
        $this->assertStringContainsString('March 2nd, 2024', $i->transactions()[0]['date']);
    }

    public function test_an_administrator_with_a_closed_whmcs_account_keeps_the_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'boss@example.in', 'name' => 'Boss']);
        $this->client(3, ['email' => 'boss@example.in', 'status' => 'Closed']);
        $this->import();
        $this->actingAs($admin->fresh())->get(route('admin.dashboard'))->assertOk();
    }

    public function test_an_unconfirmed_account_does_not_get_a_whmcs_clients_services(): void
    {
        app(\App\Services\Brand\BrandService::class);
        User::factory()->create(['email' => 'priya@example.in', 'password' => 'Someone-else-1!', 'email_verified_at' => null]);
        $this->import();
        $this->post(route('login.store'), ['email' => 'priya@example.in', 'password' => 'old-whmcs-pass'])->assertRedirect(route('dashboard'));
    }

    public function test_cancelling_the_last_item_of_an_imported_order_after_closing_cancels_the_order(): void
    {
        $this->w('tblorders')->insert(['id' => 800, 'ordernum' => '1234567890', 'userid' => 1, 'date' => '2026-12-01', 'amount' => 900, 'invoiceid' => 0, 'status' => 'Active']);
        $this->w('tblhosting')->where('id', 10)->update(['orderid' => 800]);
        $this->import();
        WhmcsSync::close(true);
        Service::where('legacy_whmcs_service_id', 10)->firstOrFail()->update(['status' => 'cancelled']);
        $this->assertSame('cancelled', Order::where('legacy_whmcs_order_id', 800)->value('status'));
    }

    public function test_a_refunded_part_payment_is_still_owed(): void
    {
        $this->w('tblinvoices')->insert(['id' => 500, 'userid' => 1, 'invoicenum' => '', 'status' => 'Unpaid', 'date' => '2026-12-20', 'duedate' => '2027-01-05', 'datepaid' => '0000-00-00 00:00:00', 'subtotal' => 1000, 'total' => 1000]);
        $this->w('tblaccounts')->insert([['id' => 90, 'userid' => 1, 'invoiceid' => 500, 'gateway' => 'banktransfer', 'transid' => 'UTR-1', 'date' => '2026-12-20', 'amountin' => 600, 'amountout' => 0],
            ['id' => 91, 'userid' => 1, 'invoiceid' => 500, 'gateway' => 'banktransfer', 'transid' => 'UTR-1R', 'date' => '2026-12-21', 'amountin' => 0, 'amountout' => 600]]);
        $this->import();
        $this->assertEquals(1000.0, Invoice::where('legacy_whmcs_invoice_id', 500)->firstOrFail()->balance());
    }
}
