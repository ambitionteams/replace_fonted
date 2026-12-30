<?php

namespace Tests\Feature\Admin;

use App\Mail\InvoiceReminder;
use App\Models\Domain;
use App\Models\ImportRun;
use App\Models\Invoice;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\WalletService;
use App\Support\WhmcsSync;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Billing\BillingTestCase;

/** What an imported client meets once "WHMCS is closed" is pressed (audit 2026-12-30). */
class WhmcsClosingTest extends BillingTestCase
{
    use WhmcsSource;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootWhmcs();
        config(['admin.require_two_factor' => false]);
        $this->travelTo(Carbon::parse('2026-12-30 06:00'));
    }

    private function hosting(int $id, array $with = []): void
    {
        DB::connection('whmcs')->table('tblhosting')->insert($with + ['id' => $id, 'userid' => 1, 'packageid' => 1, 'server' => 5, 'domain' => "h{$id}.in", 'billingcycle' => 'Annually',
            'domainstatus' => 'Active', 'username' => "u{$id}", 'password' => '', 'suspendreason' => '', 'regdate' => '2024-03-01', 'nextduedate' => '2027-03-01', 'firstpaymentamount' => 900, 'amount' => 900]);
    }

    private function domain(int $id, array $with = []): void
    {
        DB::connection('whmcs')->table('tbldomains')->insert($with + ['id' => $id, 'userid' => 1, 'domain' => "d{$id}.in", 'registrar' => '', 'status' => 'Active', 'donotrenew' => 0,
            'registrationdate' => '2023-03-01', 'expirydate' => '2027-09-01', 'nextduedate' => '2027-09-01', 'firstpaymentamount' => 799, 'recurringamount' => 799, 'registrationperiod' => 1]);
    }

    /** @param list<array{0: string, 1: int, 2: float}> $lines */
    private function invoice(int $id, array $lines, array $with = []): void
    {
        $total = array_sum(array_column($lines, 2));
        DB::connection('whmcs')->table('tblinvoices')->insert($with + ['id' => $id, 'userid' => 1, 'invoicenum' => '', 'status' => 'Unpaid', 'date' => '2023-05-01', 'duedate' => '2023-05-08',
            'datepaid' => '0000-00-00 00:00:00', 'subtotal' => $total, 'tax' => 0, 'tax2' => 0, 'total' => $total, 'taxrate' => 0, 'taxrate2' => 0]);
        foreach ($lines as $n => [$type, $rel, $amount]) {
            DB::connection('whmcs')->table('tblinvoiceitems')->insert(['id' => $id * 10 + $n, 'invoiceid' => $id, 'userid' => $with['userid'] ?? 1, 'type' => $type, 'relid' => $rel, 'description' => "{$type} line", 'amount' => $amount]);
        }
    }

    private function partPayment(int $invoice, float $amount): void
    {
        DB::connection('whmcs')->table('tblaccounts')->insert(['id' => 90, 'userid' => 1, 'invoiceid' => $invoice, 'gateway' => 'banktransfer', 'transid' => 'UTR-HALF', 'date' => '2026-12-20', 'amountin' => $amount]);
    }

    private function importAndClose(): void
    {
        $this->artisan('whmcs:import')->assertSuccessful();
        WhmcsSync::close(true);
    }

    private function priya(): User
    {
        return User::where('legacy_whmcs_client_id', 1)->firstOrFail();
    }

    private function imported(int $id): Invoice
    {
        return Invoice::where('legacy_whmcs_invoice_id', $id)->firstOrFail();
    }

    private function pay(Invoice $invoice): void
    {
        app(BillingService::class)->markPaid($invoice, 'razorpay', 'pay_'.$invoice->id, $invoice->balance(), $invoice->currency);
    }

    #[DataProvider('reasons')]
    public function test_a_whmcs_suspension_for_not_paying_lifts_with_the_renewal_and_abuse_stays(string $reason, string $after): void
    {
        $this->hosting(60, ['domainstatus' => 'Suspended', 'suspendreason' => $reason, 'nextduedate' => '2026-12-01']);
        $this->importAndClose();
        Server::firstOrFail()->update(['is_active' => true, 'credentials' => 'TOKEN']);
        Http::fake(['*' => Http::response(['metadata' => ['result' => 1, 'reason' => 'OK'], 'data' => []])]);
        $service = Service::where('legacy_whmcs_service_id', 60)->firstOrFail();

        $this->actingAs($this->priya())->post(route('dashboard.services.renew', $service))->assertRedirect();
        $this->pay(Invoice::where('user_id', $service->user_id)->where('status', 'unpaid')->latest('id')->firstOrFail());

        $this->assertSame($after, $service->fresh()->status);
    }

    public static function reasons(): array
    {
        return ['whmcs default' => ['Overdue on Payment', 'active'], 'typed by staff' => ['Client has not paid', 'active'],
            'abuse' => ['Spam from this account', 'suspended'], 'abuse and unpaid' => ['Unpaid, also malware', 'suspended']];
    }

    public function test_the_first_cron_after_closing_mails_nobody_about_old_invoices(): void
    {
        $this->invoice(500, [['Setup', 0, 100.0]]);
        $this->hosting(61);
        $this->invoice(501, [['Hosting', 61, 900.0]]);
        $this->invoice(502, []); // no lines: never taken for an unpaid new order
        $this->importAndClose();
        Mail::fake();

        $this->travel(40)->days();
        $this->artisan('billing:process-overdue')->assertSuccessful();

        Mail::assertNothingQueued();
        $this->assertSame(['unpaid', 'unpaid', 'unpaid'], [$this->imported(500)->status, $this->imported(501)->status, $this->imported(502)->status]);
    }

    public function test_the_dry_run_counts_the_overdue_mails(): void
    {
        $this->importAndClose();
        $invoice = Invoice::create(['user_id' => $this->priya()->id, 'status' => 'unpaid', 'currency' => 'INR', 'tax_type' => 'none', 'subtotal' => 100, 'total' => 100, 'billing' => [], 'due_at' => today()->subDays(3)]);
        $invoice->items()->create(['kind' => 'custom', 'description' => 'Work', 'amount' => 100]);
        Mail::fake();

        Artisan::call('billing:process-overdue', ['--dry-run' => true]);

        $this->assertStringContainsString('1 reminded', Artisan::output());
        $this->assertNull($invoice->fresh()->overdue_notified_at);
        Mail::assertNotQueued(InvoiceReminder::class);
    }

    public function test_open_pay_all_and_add_funds_invoices_stay_behind_and_a_paid_pay_all_is_no_second_sale(): void
    {
        $this->hosting(61);
        $this->invoice(610, [['Hosting', 61, 900.0]]);
        $this->invoice(611, [['Hosting', 10, 1000.0]]);
        $this->invoice(612, [['Invoice', 610, 900.0], ['Invoice', 611, 1000.0]]);
        $this->invoice(613, [['AddFunds', 1, 500.0]]);
        $this->invoice(614, [['Hosting', 10, 700.0]], ['status' => 'Paid', 'datepaid' => '2023-05-02']);
        $this->invoice(615, [['Invoice', 614, 700.0]], ['status' => 'Paid', 'datepaid' => '2023-05-02']);
        $this->importAndClose();

        $this->assertEquals(1900.0, (float) $this->priya()->invoices()->where('status', 'unpaid')->sum('total'));
        $this->assertFalse(Invoice::whereIn('legacy_whmcs_invoice_id', [612, 613])->exists());
        $this->assertSame(['mass_pay', '615'], [$this->imported(615)->type, $this->imported(615)->displayNumber()]);
        $this->assertSame(1, Invoice::billable()->whereIn('legacy_whmcs_invoice_id', [614, 615])->count());

        $mass = app(BillingService::class)->massPay($this->priya(), 'INR'); // Pay all here does the same job
        $this->assertEquals(1900.0, (float) $mass->total);
    }

    public function test_an_open_pay_all_imported_before_this_fix_is_taken_back_by_the_next_full_read(): void
    {
        $this->invoice(612, [['Invoice', 30, 900.0]]);
        $this->artisan('whmcs:import')->assertSuccessful();
        ImportRun::query()->update(['options' => json_encode(['steps' => \App\Services\Whmcs\WhmcsImporter::STEPS])]); // a run of the older version
        $old = Invoice::create(['user_id' => $this->priya()->id, 'status' => 'unpaid', 'currency' => 'INR', 'tax_type' => 'none', 'subtotal' => 900, 'total' => 900, 'billing' => [], 'due_at' => today()]);
        $old->forceFill(['legacy_whmcs_invoice_id' => 612])->save();

        $this->assertNull(WhmcsSync::since(), 'everything is read once more');
        $this->artisan('whmcs:sync', ['--force' => true])->assertSuccessful();

        $this->assertSame('cancelled', $old->fresh()->status);
        $this->assertNotNull(WhmcsSync::since(), 'then only changes again');
    }

    public function test_a_renewal_line_covers_the_years_of_the_domain_and_its_add_ons_none(): void
    {
        $this->domain(70, ['registrationperiod' => 2, 'recurringamount' => 1598]);
        $this->invoice(630, [['Domain', 70, 1598.0], ['DomainAddonIDP', 70, 100.0]], ['duedate' => '2026-12-28']);
        $this->importAndClose();

        $this->pay($this->imported(630));

        $this->assertSame(2, (int) Domain::where('legacy_whmcs_domain_id', 70)->value('pending_years'));
    }

    public function test_an_upgrade_line_is_linked_through_its_upgrade_and_never_to_another_client(): void
    {
        $schema = DB::connection('whmcs')->getSchemaBuilder();
        $schema->create('tblupgrades', function ($t) { $t->id(); $t->string('type'); $t->integer('relid'); });
        DB::connection('whmcs')->table('tblupgrades')->insert([['id' => 7, 'type' => 'package', 'relid' => 10], ['id' => 8, 'type' => 'package', 'relid' => 10]]);
        $this->invoice(640, [['Upgrade', 10, 300.0]], ['userid' => 2]);  // no upgrade 10: relid is not a service number
        $this->invoice(641, [['Upgrade', 7, 300.0]]);
        $this->invoice(642, [['Upgrade', 8, 300.0]], ['userid' => 2]);  // Priya's service on John's invoice
        $this->importAndClose();

        $service = fn (int $id) => $this->imported($id)->items()->firstOrFail()->service_id;
        $this->assertNull($service(640));
        $this->assertSame(Service::where('legacy_whmcs_service_id', 10)->value('id'), $service(641));
        $this->assertNull($service(642));
    }

    public function test_only_the_rest_of_a_partly_paid_invoice_is_asked_everywhere(): void
    {
        config(['services.razorpay' => ['key_id' => 'k', 'key_secret' => 's', 'webhook_secret' => 'h']]);
        $this->invoice(650, [['Hosting', 10, 1000.0]]);
        $this->partPayment(650, 600);
        $this->importAndClose();
        $invoice = $this->imported(650);
        Http::fake(['api.razorpay.com/*' => Http::response(['id' => 'order_1', 'amount' => 40000, 'currency' => 'INR'])]);

        $this->actingAs($this->priya())->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertSee('400.00');
        $this->post(route('invoices.pay', $invoice), ['gateway' => 'razorpay'])->assertOk()->assertSee('400.00');
        Http::assertSent(fn ($r) => $r['amount'] === 40000);

        app(BillingService::class)->markPaid($invoice, 'razorpay', 'pay_full', 1000, 'INR', 'order_x');
        $this->assertSame('unpaid', $invoice->fresh()->status, 'the full amount is not what was asked');
        app(BillingService::class)->markPaid($invoice, 'razorpay', 'pay_rest', 400, 'INR', 'order_1');
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    public function test_the_wallet_and_pay_all_also_take_only_the_rest(): void
    {
        $this->invoice(650, [['Hosting', 10, 1000.0]], ['tax' => 180, 'taxrate' => 18, 'total' => 1180]);
        $this->partPayment(650, 600);
        $this->invoice(651, [['Setup', 0, 50.0]]);
        $this->importAndClose();
        $priya = $this->priya();
        $priya->forceFill(['wallet_balance' => 1000, 'wallet_currency' => 'INR'])->save();

        $mass = app(BillingService::class)->massPay($priya, 'INR');
        $this->assertEquals(630.0, (float) $mass->total);
        app(WalletService::class)->payInvoice($mass);

        $this->assertEquals(370.0, (float) $priya->fresh()->wallet_balance);
        $this->assertSame(['paid', 'paid'], [$this->imported(650)->status, $this->imported(651)->status]);
        $this->assertEquals(1180.0, (float) $this->imported(650)->total, 'the first part was paid with GST: the invoice keeps it');
    }

    public function test_a_login_email_that_differs_in_whmcs_is_listed_for_staff(): void
    {
        $schema = DB::connection('whmcs')->getSchemaBuilder();
        $schema->create('tblusers', function ($t) { $t->id(); $t->string('email'); $t->string('password'); });
        $schema->create('tblusers_clients', function ($t) { $t->id(); $t->integer('auth_user_id'); $t->integer('client_id'); $t->boolean('owner')->default(1); });
        DB::connection('whmcs')->table('tblusers')->insert(['id' => 9, 'email' => 'login.priya@example.in', 'password' => password_hash('Whmcs8-pass!', PASSWORD_BCRYPT)]);
        DB::connection('whmcs')->table('tblusers_clients')->insert(['auth_user_id' => 9, 'client_id' => 1]);

        $this->artisan('whmcs:import')->assertSuccessful();

        $this->assertStringContainsString('login.priya@example.in', (string) ImportRun::latest('id')->value('log'));
        Artisan::call('whmcs:verify');
        $this->assertStringContainsString('login.priya@example.in', Artisan::output());
        $this->post(route('login.store'), ['email' => 'priya@example.in', 'password' => 'Whmcs8-pass!'])->assertRedirect(route('dashboard'));
    }

    public function test_a_running_order_left_pending_in_whmcs_is_accepted_on_closing(): void
    {
        DB::connection('whmcs')->table('tblorders')->insert(['id' => 800, 'ordernum' => '1234567890', 'userid' => 1, 'date' => '2026-11-01', 'amount' => 900, 'invoiceid' => 0, 'status' => 'Pending']);
        $this->hosting(80, ['orderid' => 800]);
        $this->domain(81, ['orderid' => 800, 'expirydate' => '2026-12-25', 'nextduedate' => '2026-12-25']);
        $this->importAndClose();
        $this->artisan('billing:process-overdue')->assertSuccessful();
        $domain = Domain::where('legacy_whmcs_domain_id', 81)->firstOrFail();
        $this->assertSame('expired', $domain->status);

        $this->pay(app(BillingService::class)->renewDomain($domain, 1));
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.domains.action', $domain), ['action' => 'mark_renewed'])->assertSessionHasNoErrors();

        $this->assertSame('active', $domain->fresh()->status);
    }

    public function test_an_expired_domain_can_be_ordered_again_only_after_its_grace_period(): void
    {
        $this->domain(82, ['expirydate' => '2026-12-25', 'nextduedate' => '2026-12-25']);
        $this->importAndClose();
        $this->artisan('billing:process-overdue');

        $billing = app(BillingService::class);
        $this->assertTrue($billing->liveDomainExists('d82.in'));
        $this->travel((int) config('registrars.renewal_grace_days') + 1)->days();
        $this->assertFalse($billing->liveDomainExists('d82.in'));
    }

    public function test_a_domain_not_registered_in_whmcs_is_registered_after_payment_never_renewed(): void
    {
        DB::connection('whmcs')->table('tblorders')->insert(['id' => 810, 'ordernum' => '1234567810', 'userid' => 1, 'date' => '2026-12-28', 'amount' => 1598, 'invoiceid' => 510, 'status' => 'Pending']);
        $this->domain(90, ['orderid' => 810, 'status' => 'Pending', 'expirydate' => '0000-00-00', 'registrationperiod' => 2]);
        $this->invoice(510, [['DomainRegister', 90, 1598.0]], ['duedate' => '2027-01-05']);
        $this->importAndClose();

        $this->pay($this->imported(510));

        $domain = Domain::where('legacy_whmcs_domain_id', 90)->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.orders.status', $domain->order_id), ['action' => 'accept'])->assertSessionHasNoErrors();
        $this->assertSame(['pending', 'register', 2], [$domain->refresh()->status, $domain->pending_action, (int) $domain->pending_years]);
    }

    public function test_money_for_hosting_whmcs_never_set_up_is_announced_to_the_team(): void
    {
        config(['notify.telegram.token' => '123:ABC', 'notify.telegram.chat_ids' => '-100200']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true]), '*' => Http::response([])]);
        DB::connection('whmcs')->table('tblorders')->insert(['id' => 811, 'ordernum' => '1234567811', 'userid' => 1, 'date' => '2026-12-28', 'amount' => 900, 'invoiceid' => 511, 'status' => 'Pending']);
        $this->hosting(91, ['orderid' => 811, 'domainstatus' => 'Pending']);
        $this->invoice(511, [['Hosting', 91, 900.0]], ['duedate' => '2027-01-05']);
        $this->importAndClose();
        Http::assertNothingSent();

        $this->pay($this->imported(511));

        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.telegram.org') && str_contains((string) $r->body(), '1234567811'));
    }

    public function test_an_unpaid_new_order_of_whmcs_is_never_cancelled_by_itself(): void
    {
        DB::connection('whmcs')->table('tblorders')->insert(['id' => 812, 'ordernum' => '1234567812', 'userid' => 1, 'date' => '2026-12-28', 'amount' => 799, 'invoiceid' => 512, 'status' => 'Pending']);
        $this->domain(92, ['orderid' => 812, 'status' => 'Pending', 'expirydate' => '0000-00-00']);
        $this->invoice(512, [['DomainRegister', 92, 799.0]], ['duedate' => '2027-01-05']);
        $this->importAndClose();

        $this->travel(60)->days();
        $this->artisan('billing:process-overdue')->assertSuccessful();

        $this->assertSame('unpaid', $this->imported(512)->status);
    }

    public function test_verify_lists_what_must_be_finished_in_whmcs_first(): void
    {
        $this->hosting(93, ['domainstatus' => 'Pending', 'domain' => 'notbuilt.in']);
        $this->domain(94, ['status' => 'Pending', 'domain' => 'notbought.in']);
        $this->domain(95, ['domain' => 'notrenewed.in', 'expirydate' => '2027-01-04']);
        $this->domain(96, ['domain' => 'renewed.in', 'expirydate' => '2028-01-04']);
        $this->invoice(513, [['Hosting', 93, 900.0]]);
        $this->invoice(514, [['DomainRegister', 94, 799.0]]);
        $this->invoice(515, [['Domain', 95, 799.0], ['Domain', 96, 799.0]], ['status' => 'Paid', 'datepaid' => '2026-12-20 10:00:00', 'duedate' => '2027-01-04']);
        $this->artisan('whmcs:import')->assertSuccessful();

        Artisan::call('whmcs:verify');

        $out = Artisan::output();
        $this->assertStringContainsString('3 orders not finished in WHMCS', $out);
        foreach (['notbuilt.in', 'notbought.in', 'notrenewed.in'] as $name) {
            $this->assertStringContainsString($name, $out);
        }
        $this->assertStringNotContainsString(' renewed.in', $out);
    }

    public function test_whmcs_cannot_be_closed_while_a_sync_runs_and_a_stopped_one_blocks_ten_minutes(): void
    {
        $run = ImportRun::create(['status' => 'running', 'dry_run' => false, 'options' => [], 'started_at' => now()]);
        WhmcsSync::seen($run);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.migrate.switch-over'), ['closed' => 1])->assertSessionHas('error');
        $this->assertFalse(WhmcsSync::closed());
        $this->artisan('whmcs:sync', ['--force' => true])->assertFailed();

        $this->travel(9)->minutes();
        $this->assertTrue(WhmcsSync::busy());
        $this->travel(2)->minutes();
        $this->assertFalse(WhmcsSync::busy());
        $this->actingAs($admin)->post(route('admin.migrate.switch-over'), ['closed' => 1])->assertSessionMissing('error');
        $this->assertTrue(WhmcsSync::closed());
    }

    public function test_a_second_import_is_refused_by_the_importer_itself(): void
    {
        ImportRun::create(['status' => 'running', 'dry_run' => false, 'options' => [], 'started_at' => now()]);

        try {
            app(\App\Services\Whmcs\WhmcsImporter::class)->run(['currencies'], 100, false);
            $this->fail('The second import ran.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('already running', $e->getMessage());
        }
        $this->assertSame(1, ImportRun::count());
    }

    public function test_team_messages_name_what_is_left_to_pay(): void
    {
        config(['notify.telegram.token' => '123:ABC', 'notify.telegram.chat_ids' => '-100200']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true]), '*' => Http::response([])]);
        $this->hosting(97, ['nextduedate' => '2026-12-30']);
        $this->invoice(516, [['Hosting', 97, 900.0]], ['duedate' => '2026-12-30']);
        $this->partPayment(516, 650);
        $this->importAndClose();

        app(\App\Services\Notify\RenewalDigest::class)->send();

        Http::assertSent(fn ($r) => str_contains((string) $r->body(), '250.00') && ! str_contains((string) $r->body(), '900.00'));
    }
}
