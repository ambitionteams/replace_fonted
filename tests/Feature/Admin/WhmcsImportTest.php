<?php

namespace Tests\Feature\Admin;

use App\Models\Domain;
use App\Models\ImportRun;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Registrar;
use App\Models\Server;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Whmcs\WhmcsCrypt;
use App\Services\Whmcs\WhmcsImporter;
use App\Support\WhmcsSync;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Billing\BillingTestCase;

/** whmcs:import against a small WHMCS schema on an in-memory SQLite "whmcs" connection. */
class WhmcsImportTest extends BillingTestCase
{
    private const CC_HASH = 'test-cc-encryption-hash-0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.connections.whmcs' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false],
            'whmcs.connection' => 'whmcs',
            'whmcs.products' => [1 => 'shared-plus'],
        ]);
        DB::purge('whmcs');
        $this->buildWhmcs();
    }

    public function test_full_import_maps_every_table_and_legacy_passwords_work(): void
    {
        Registrar::create(['module' => 'namecheap', 'name' => 'Namecheap', 'is_active' => false]);

        $this->artisan('whmcs:import', ['--chunk' => 50])->assertSuccessful();

        $priya = User::where('legacy_whmcs_client_id', 1)->firstOrFail();
        $this->assertSame('priya@example.in', $priya->email);
        $this->assertSame('27', $priya->state);                       // "Maharashtra" -> GST state code
        $this->assertSame('27AAPFU0939F1ZV', $priya->gstin);
        $this->assertSame('INR', $priya->currency);
        $this->assertNotNull($priya->legacy_password);
        $john = User::where('legacy_whmcs_client_id', 2)->firstOrFail();
        $this->assertSame('USD', $john->currency);
        $this->assertNull($john->gstin);                                // invalid tax id dropped

        $this->assertSame(1, Server::count());                          // the "plesk" server is skipped
        $this->assertFalse(Server::first()->is_active);                 // token must be re-entered

        $service = Service::where('legacy_whmcs_service_id', 10)->firstOrFail();
        $this->assertSame(['shared-plus', 'annually', 'active', 'priya123'], [$service->plan_slug, $service->cycle, $service->status, $service->username]);
        $this->assertSame(Server::first()->id, $service->server_id);
        $this->assertNull(Service::where('legacy_whmcs_service_id', 11)->first()); // unmapped product

        $domain = Domain::where('legacy_whmcs_domain_id', 20)->firstOrFail();
        $this->assertSame(['priya.in', 'in', 'active', 'INR'], [$domain->name, $domain->tld, $domain->status, $domain->currency]);
        $this->assertFalse($domain->auto_renew);
        $this->assertSame(Registrar::first()->id, $domain->registrar_id);
        $this->assertSame('2027-03-01', $domain->expires_at->toDateString());

        $paid = Invoice::where('legacy_whmcs_invoice_id', 30)->firstOrFail();
        $this->assertSame(['paid', 'AH/24-25/0007', 'intra', 'INR'], [$paid->status, $paid->number, $paid->tax_type, $paid->currency]);
        $this->assertSame('1180.00', (string) $paid->total);
        $this->assertSame(['renew_service', 'renew_domain'], $paid->items()->orderBy('id')->pluck('kind')->all());
        $this->assertSame(1, Payment::where('invoice_id', $paid->id)->count());
        $unpaid = Invoice::where('legacy_whmcs_invoice_id', 31)->firstOrFail();
        $this->assertSame(['unpaid', null, 'export', 'USD'], [$unpaid->status, $unpaid->number, $unpaid->tax_type, $unpaid->currency]);

        $ticket = Ticket::where('legacy_whmcs_ticket_id', 40)->firstOrFail();
        $this->assertSame(['ABC-123456', 'billing', 'answered', $service->id], [$ticket->number, $ticket->department, $ticket->status, $ticket->service_id]);
        $this->assertSame([false, true], $ticket->messages()->orderBy('id')->pluck('is_staff')->all());
        $this->assertSame("Hello\nPlease check", $ticket->messages()->orderBy('id')->first()->body);
        // Guest tickets come over too: kept with the sender's name and email, or given to the client with that email.
        $guest = Ticket::where('legacy_whmcs_ticket_id', 41)->firstOrFail();
        $this->assertSame([null, 'Ravi Guest', 'ravi@guest.in', 'closed'], [$guest->user_id, $guest->guest_name, $guest->guest_email, $guest->status]);
        $this->assertSame($priya->id, Ticket::where('legacy_whmcs_ticket_id', 43)->value('user_id'));
        $admin = User::factory()->create(['role' => 'admin']);
        config(['admin.require_two_factor' => false]);
        $this->actingAs($admin)->get(route('admin.tickets', ['q' => 'ravi@guest']))->assertOk()->assertSee('GST-000001')->assertSee('Guest');
        $this->get(route('admin.tickets.show', $guest))->assertOk()->assertSee('Ravi Guest')->assertSee('Guest (no account, from WHMCS)');
        $this->get(route('admin.tickets', ['q' => 'Please check']))->assertOk()->assertSee('ABC-123456'); // words inside a message
        $this->post(route('admin.tickets.reply', $guest), ['body' => 'Answered by phone', 'status' => 'closed'])->assertRedirect();
        auth()->logout();

        // The WHMCS password signs the client in and is replaced by a bcrypt hash.
        $this->post(route('login.store'), ['email' => 'priya@example.in', 'password' => 'old-whmcs-pass'])->assertRedirect(route('dashboard'));
        $this->assertNull($priya->fresh()->legacy_password);
        $this->assertTrue(Hash::check('old-whmcs-pass', $priya->fresh()->password));
    }

    public function test_a_server_added_by_hand_is_linked_and_a_vps_keeps_its_ip(): void
    {
        config(['whmcs.products' => [1 => 'shared-plus', 2 => 'vps-dev-in-launch']]);
        $mine = Server::create(['name' => 'My WHM', 'module' => 'cpanel', 'hostname' => 'in1.example.net', 'username' => 'root', 'credentials' => 'TOKEN', 'is_active' => true]);
        DB::connection('whmcs')->table('tblhosting')->where('id', 11)->update(['server' => 0, 'username' => 'root', 'dedicatedip' => '198.51.100.7']);

        $this->artisan('whmcs:import')->assertSuccessful();
        $this->artisan('whmcs:import')->assertSuccessful();

        $this->assertSame(1, Server::count());                          // no copy of the server added by hand
        $mine->refresh();
        $this->assertSame([5, true, 'TOKEN', 'My WHM'], [$mine->legacy_whmcs_server_id, $mine->is_active, $mine->credentials, $mine->name]);
        $this->assertSame($mine->id, Service::where('legacy_whmcs_service_id', 10)->value('server_id'));

        $vps = Service::where('legacy_whmcs_service_id', 11)->firstOrFail();
        $this->assertSame(['vps', '198.51.100.7'], [$vps->group, $vps->ip_address]);
        $this->assertTrue($vps->hasServerLogin());
    }

    public function test_rerun_is_idempotent_and_picks_up_changes(): void
    {
        $this->artisan('whmcs:import')->assertSuccessful();
        $counts = [User::count(), Service::count(), Domain::count(), Invoice::count(), Payment::count(), Ticket::count(), DB::table('ticket_messages')->count(), DB::table('invoice_items')->count()];

        DB::connection('whmcs')->table('tblhosting')->where('id', 10)->update(['domainstatus' => 'Suspended']);
        DB::connection('whmcs')->table('tblticketreplies')->insert(['id' => 52, 'tid' => 40, 'userid' => 1, 'name' => '', 'admin' => '', 'message' => 'Thanks', 'date' => '2024-06-03 10:00:00']);

        $this->artisan('whmcs:import')->assertSuccessful();
        $counts[6]++;
        $this->assertSame($counts, [User::count(), Service::count(), Domain::count(), Invoice::count(), Payment::count(), Ticket::count(), DB::table('ticket_messages')->count(), DB::table('invoice_items')->count()]);
        $this->assertSame('suspended', Service::where('legacy_whmcs_service_id', 10)->value('status'));
        $this->assertSame(2, ImportRun::where('status', 'completed')->count());
    }

    public function test_live_sync_runs_when_on_and_due_and_sync_now_runs_once(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->artisan('whmcs:sync')->assertSuccessful();
        $this->assertSame(0, ImportRun::count());                       // off by default

        $this->actingAs($admin)->post(route('admin.migrate.sync'), ['enabled' => '1', 'minutes' => 60])->assertRedirect();
        $this->assertTrue(WhmcsSync::enabled());
        $this->get(route('admin.migrate'))->assertOk()->assertSee('Live sync')->assertSee('Sync now');

        $this->artisan('whmcs:sync')->assertSuccessful();
        $run = ImportRun::sole();
        $this->assertSame(['completed', true], [$run->status, $run->options['sync']]);
        $this->artisan('whmcs:sync')->assertSuccessful();
        $this->assertSame(1, ImportRun::count());                       // not due yet

        DB::connection('whmcs')->table('tblhosting')->where('id', 10)->update(['domainstatus' => 'Suspended']);
        $this->travel(61)->minutes();
        $this->artisan('whmcs:sync')->assertSuccessful();
        $this->assertSame(2, ImportRun::count());
        $this->assertSame('suspended', Service::where('legacy_whmcs_service_id', 10)->value('status'));

        // Off: nothing on its own, but "Sync now" still runs one sync, once.
        $this->post(route('admin.migrate.sync'), ['minutes' => 60])->assertRedirect();
        $this->assertFalse(WhmcsSync::enabled());
        $this->travel(2)->hours();
        $this->artisan('whmcs:sync')->assertSuccessful();
        $this->assertSame(2, ImportRun::count());
        $this->post(route('admin.migrate.sync-now'))->assertRedirect();
        $this->travel(1)->minutes();
        $this->artisan('whmcs:sync')->assertSuccessful();
        $this->artisan('whmcs:sync')->assertSuccessful();
        $this->assertSame(3, ImportRun::count());
        $this->get(route('admin.migrate'))->assertSee('Live sync');
    }

    public function test_while_the_sync_is_on_whmcs_bills_its_own_clients_and_a_paid_invoice_stays_paid(): void
    {
        $this->artisan('whmcs:import')->assertSuccessful();
        $service = Service::where('legacy_whmcs_service_id', 10)->firstOrFail();
        $this->assertSame('active', $service->status);                   // next due 2025-03-01: long overdue here
        $invoices = Invoice::count();

        WhmcsSync::set(true, 60);
        $this->artisan('billing:generate-renewals')->assertSuccessful();
        $this->artisan('billing:process-overdue')->assertSuccessful();
        $this->assertSame($invoices, Invoice::count());
        $this->assertSame('active', $service->fresh()->status);

        // Paid here (wallet) while WHMCS still says unpaid: the next sync keeps it paid.
        $unpaid = Invoice::where('legacy_whmcs_invoice_id', 31)->firstOrFail();
        $unpaid->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
        $this->artisan('whmcs:sync', ['--force' => true])->assertSuccessful();
        $this->assertSame('paid', $unpaid->fresh()->status);
        $this->assertStringContainsString('paid here but unpaid in WHMCS', ImportRun::latest('id')->first()->log);

        // Sync off but WHMCS not closed yet: imported clients still get nothing from here.
        WhmcsSync::set(false, 60);
        $this->artisan('billing:generate-renewals')->assertSuccessful();
        $this->assertSame($invoices, Invoice::count());

        // "WHMCS is closed": this app takes over billing, and the sync stops.
        WhmcsSync::set(true, 60);
        WhmcsSync::close(true);
        $this->assertFalse(WhmcsSync::enabled());
        $this->artisan('billing:generate-renewals')->assertSuccessful();
        $this->assertGreaterThan($invoices, Invoice::count());
    }

    public function test_only_live_records_come_over_and_imported_clients_get_no_email(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $db = DB::connection('whmcs');
        $db->table('tblhosting')->insert([
            ['id' => 13, 'userid' => 1, 'packageid' => 1, 'server' => 5, 'domain' => 'old.priya.in', 'billingcycle' => 'Annually', 'domainstatus' => 'Terminated',
                'username' => 'oldpriya', 'password' => '', 'regdate' => '2020-03-01', 'nextduedate' => '2021-03-01', 'firstpaymentamount' => 900, 'amount' => 900],
            ['id' => 14, 'userid' => 1, 'packageid' => 1, 'server' => 5, 'domain' => 'gone.priya.in', 'billingcycle' => 'Annually', 'domainstatus' => 'Cancelled',
                'username' => 'gone', 'password' => '', 'regdate' => '2020-03-01', 'nextduedate' => '2021-03-01', 'firstpaymentamount' => 900, 'amount' => 900],
            ['id' => 15, 'userid' => 1, 'packageid' => 1, 'server' => 5, 'domain' => 'late.priya.in', 'billingcycle' => 'Annually', 'domainstatus' => 'Suspended',
                'username' => 'late', 'password' => '', 'regdate' => '2020-03-01', 'nextduedate' => '2021-03-01', 'firstpaymentamount' => 900, 'amount' => 900],
        ]);
        $db->table('tbldomains')->insert([
            ['id' => 21, 'userid' => 1, 'domain' => 'expired.in', 'registrar' => 'namecheap', 'status' => 'Expired', 'donotrenew' => 0,
                'registrationdate' => '2020-03-01', 'expirydate' => '2021-03-01', 'nextduedate' => '2021-03-01', 'firstpaymentamount' => 799, 'recurringamount' => 799, 'registrationperiod' => 1],
            ['id' => 22, 'userid' => 1, 'domain' => 'gone.in', 'registrar' => 'namecheap', 'status' => 'Cancelled', 'donotrenew' => 0,
                'registrationdate' => '2020-03-01', 'expirydate' => '2021-03-01', 'nextduedate' => '2021-03-01', 'firstpaymentamount' => 799, 'recurringamount' => 799, 'registrationperiod' => 1],
            ['id' => 23, 'userid' => 1, 'domain' => 'waiting.in', 'registrar' => 'namecheap', 'status' => 'Pending Registration', 'donotrenew' => 0,
                'registrationdate' => '2026-12-14', 'expirydate' => '0000-00-00', 'nextduedate' => '2026-12-14', 'firstpaymentamount' => 799, 'recurringamount' => 799, 'registrationperiod' => 1],
        ]);
        $db->table('tblinvoices')->insert([
            ['id' => 33, 'userid' => 1, 'invoicenum' => '', 'status' => 'Cancelled', 'date' => '2024-08-01', 'duedate' => '2024-08-08',
                'datepaid' => '0000-00-00 00:00:00', 'subtotal' => 5, 'tax' => 0, 'tax2' => 0, 'total' => 5, 'taxrate' => 0, 'taxrate2' => 0],
            ['id' => 34, 'userid' => 1, 'invoicenum' => 'R-1', 'status' => 'Refunded', 'date' => '2024-08-01', 'duedate' => '2024-08-08',
                'datepaid' => '2024-08-02 00:00:00', 'subtotal' => 5, 'tax' => 0, 'tax2' => 0, 'total' => 5, 'taxrate' => 0, 'taxrate2' => 0],
        ]);
        $db->table('tblaccounts')->insert([['id' => 72, 'userid' => 1, 'invoiceid' => 34, 'gateway' => 'razorpay', 'transid' => 'pay_R', 'date' => '2024-08-02', 'amountin' => 5]]);

        $this->artisan('whmcs:import')->assertSuccessful();

        $this->assertSame([10, 12, 15], Service::whereNotNull('legacy_whmcs_service_id')->orderBy('legacy_whmcs_service_id')->pluck('legacy_whmcs_service_id')->all());
        $this->assertSame([20, 23], Domain::orderBy('legacy_whmcs_domain_id')->pluck('legacy_whmcs_domain_id')->all()); // pending in WHMCS comes too
        $this->assertSame('pending', Domain::where('legacy_whmcs_domain_id', 23)->value('status'));
        $this->assertSame([30, 31, 34], Invoice::orderBy('legacy_whmcs_invoice_id')->pluck('legacy_whmcs_invoice_id')->all());
        $refunded = Invoice::where('legacy_whmcs_invoice_id', 34)->firstOrFail();
        $this->assertSame(['refunded', 'R-1'], [$refunded->status, $refunded->number]); // shown to the client, with its payment
        $this->assertSame(1, Payment::where('gateway_payment_id', 'whmcs-72')->count());
        $run = ImportRun::latest('id')->first();
        $this->assertSame([2, 2, 2], [$run->counts['services']['left_out'], $run->counts['domains']['left_out'], $run->counts['invoices']['left_out']]);

        // Terminated later in WHMCS: the one already here follows.
        $db->table('tblhosting')->where('id', 10)->update(['domainstatus' => 'Terminated']);
        $db->table('tblinvoices')->where('id', 31)->update(['status' => 'Cancelled']);
        $this->artisan('whmcs:import')->assertSuccessful();
        $this->assertSame('terminated', Service::where('legacy_whmcs_service_id', 10)->value('status'));
        $this->assertSame('cancelled', Invoice::where('legacy_whmcs_invoice_id', 31)->value('status'));

        // Daily billing jobs and mass mail leave imported clients alone until WHMCS is closed.
        $this->travel(1)->days();
        $this->artisan('billing:generate-renewals')->assertSuccessful();
        $this->artisan('billing:send-reminders')->assertSuccessful();
        $this->artisan('billing:process-overdue')->assertSuccessful();
        \Illuminate\Support\Facades\Mail::assertNothingOutgoing();
        $this->assertSame('suspended', Service::where('legacy_whmcs_service_id', 15)->value('status'));

        config(['admin.require_two_factor' => false]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.mass-mail'))
            ->assertOk()->assertSee('left out until WHMCS is closed')->assertDontSee('priya@example.in');
    }

    public function test_dry_run_saves_nothing_but_reports_counts(): void
    {
        $this->artisan('whmcs:import', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, User::whereNotNull('legacy_whmcs_client_id')->count());
        $this->assertSame(0, Invoice::count());
        $run = ImportRun::sole();
        $this->assertSame('rolled_back', $run->status);
        $this->assertSame(2, $run->counts['clients']['created']);
        $this->assertStringContainsString('pid 2', $run->log);         // unmapped product explained
    }

    public function test_the_same_email_twice_is_merged_into_one_account_with_all_its_services(): void
    {
        DB::connection('whmcs')->table('tblclients')->insert([
            ['id' => 3, 'firstname' => 'Priya', 'lastname' => 'Again', 'email' => ' PRIYA@Example.in ', 'country' => 'IN', 'status' => 'Active'],
        ]);
        DB::connection('whmcs')->table('tblhosting')->insert([
            ['id' => 16, 'userid' => 3, 'packageid' => 1, 'server' => 5, 'domain' => 'second.priya.in', 'billingcycle' => 'Annually', 'domainstatus' => 'Active',
                'username' => 'priya2', 'password' => '', 'regdate' => '2024-03-01', 'nextduedate' => '2027-03-01', 'firstpaymentamount' => 900, 'amount' => 900],
        ]);

        $run = app(\App\Services\Whmcs\WhmcsImporter::class)->run(['currencies', 'clients', 'servers', 'services'], 50);

        $this->assertSame(0, $run->totals()['errors']);
        $this->assertSame(1, $run->totals()['merged']);
        $priya = User::where('email', 'priya@example.in')->sole();
        $this->assertSame(1, (int) $priya->legacy_whmcs_client_id);
        $this->assertSame($priya->id, Service::where('legacy_whmcs_service_id', 16)->value('user_id'));
        $this->assertStringContainsString('same email as WHMCS client 1: merged', (string) $run->log);

        // A second run changes nothing.
        $again = app(\App\Services\Whmcs\WhmcsImporter::class)->run(['clients', 'services'], 50);
        $this->assertSame(0, $again->totals()['errors']);
        $this->assertSame(1, DB::table('whmcs_client_aliases')->count());
    }

    public function test_transactions_show_the_whmcs_gateway_and_transaction_id_and_credit_as_opening_balance(): void
    {
        $this->artisan('whmcs:import', ['--chunk' => 50])->assertSuccessful();
        config(['admin.require_two_factor' => false]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('admin.transactions'))->assertOk()
            ->assertSee('Razorpay')->assertSee('pay_X')->assertSee('Paid in WHMCS')
            ->assertDontSee('Carried over from WHMCS') // opening balances are not payments (owner 2026-12-15)
            ->assertDontSee('whmcs-70')->assertDontSee('WHMCS-CREDIT-1')->assertDontSee('Imported from WHMCS');
        $this->get(route('admin.transactions', ['kind' => 'opening']))->assertOk()
            ->assertSee('Opening balance (WHMCS credit)')->assertSee('Carried over from WHMCS')->assertDontSee('pay_X')->assertDontSee('WHMCS-CREDIT-1');
        $this->get(route('admin.transactions', ['q' => 'pay_X']))->assertOk()->assertSee('pay_X');
        $csv = $this->get(route('admin.transactions.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('pay_X', $csv);
        $this->assertStringContainsString('Paid in WHMCS', $csv);
    }

    public function test_verify_compares_whmcs_with_what_was_imported(): void
    {
        $this->artisan('whmcs:import', ['--chunk' => 50])->assertSuccessful();

        $this->artisan('whmcs:verify')
            ->expectsOutputToContain('Clients')->expectsOutputToContain('Invoices (paid / unpaid / refunded)')
            ->expectsOutputToContain('OK')->assertSuccessful();
        $this->artisan('whmcs:verify', ['--client' => 'PRIYA@example.in'])
            ->expectsOutputToContain('WHMCS client 1')->expectsOutputToContain('Here: Client #1')->assertSuccessful();
        $this->artisan('whmcs:verify', ['--client' => 'nobody@example.in'])->assertFailed();
    }

    public function test_live_sync_reads_only_what_changed_since_the_last_full_pass(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-14 22:00'));
        $this->artisan('whmcs:import', ['--chunk' => 50])->assertSuccessful();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-15 10:00'));

        $db = DB::connection('whmcs');
        $db->table('tblinvoices')->insert([
            ['id' => 35, 'userid' => 1, 'invoicenum' => '', 'status' => 'Unpaid', 'date' => '2026-12-15', 'duedate' => '2026-12-22',
                'datepaid' => '0000-00-00 00:00:00', 'subtotal' => 100, 'tax' => 9, 'tax2' => 9, 'total' => 118, 'taxrate' => 9, 'taxrate2' => 9],
        ]);
        $db->table('tblinvoiceitems')->insert([['id' => 350, 'invoiceid' => 35, 'userid' => 1, 'type' => 'Hosting', 'relid' => 10, 'description' => 'Business - priya.in', 'amount' => 100]]);
        $db->table('tblinvoices')->where('id', 31)->update(['status' => 'Paid', 'datepaid' => '2026-12-15 09:00:00']);
        $db->table('tblaccounts')->insert([['id' => 73, 'userid' => 2, 'invoiceid' => 31, 'gateway' => 'stripe', 'transid' => 'ch_NEW', 'date' => '2026-12-15 09:00:00', 'amountin' => 9]]);

        $this->assertSame('2026-12-13 22:00:00', WhmcsSync::since()?->toDateTimeString()); // last full pass, one day back
        $this->artisan('whmcs:sync', ['--force' => true])->expectsOutputToContain('Reading WHMCS changes since')->assertSuccessful();

        $run = ImportRun::latest('id')->first();
        $this->assertSame('2026-12-13 22:00:00', $run->options['since']);
        $this->assertSame(1, $run->counts['invoices']['created']);
        $this->assertLessThanOrEqual(1, $run->counts['invoices']['updated'] ?? 0);   // only the unpaid one, not every invoice
        $this->assertSame('unpaid', Invoice::where('legacy_whmcs_invoice_id', 35)->value('status'));
        $this->assertSame('paid', Invoice::where('legacy_whmcs_invoice_id', 31)->value('status'));
        $this->assertTrue(Payment::where('gateway_payment_id', 'whmcs-73')->exists());
        $this->assertSame(0, $run->counts['clients']['updated'] ?? 0);              // no client changed, none re-read

        $this->artisan('whmcs:sync', ['--force' => true, '--full' => true])->expectsOutputToContain('full sync')->assertSuccessful();
    }

    public function test_a_last_sync_dated_in_the_future_does_not_hold_the_sync_back(): void
    {
        // Moved to another folder / server whose app saved times in another timezone: the last run looks hours ahead.
        WhmcsSync::set(true, 15);
        ImportRun::create(['user_id' => null, 'status' => 'completed', 'dry_run' => false, 'options' => ['steps' => WhmcsImporter::STEPS, 'sync' => true],
            'counts' => [], 'started_at' => now()->addHours(5), 'finished_at' => now()->addHours(5)]);
        $this->assertTrue(WhmcsSync::due());

        $this->artisan('whmcs:sync')->assertSuccessful();
        $this->assertSame(2, ImportRun::count());
        $this->assertFalse(WhmcsSync::due());                          // the new run is dated now: next one in 15 minutes
        $this->artisan('whmcs:sync')->assertSuccessful();
        $this->assertSame(2, ImportRun::count());
    }

    public function test_live_sync_brings_a_domain_that_became_active_later_under_an_old_id(): void
    {
        // Ordered in WHMCS (id 19, below the newest domain 20), left out while Cancelled, then made Active by staff in WHMCS
        // without a newer id or updated_at: the next sync must still bring it.
        DB::connection('whmcs')->table('tbldomains')->insert([
            ['id' => 19, 'userid' => 1, 'domain' => 'late-active.org', 'registrar' => '', 'status' => 'Cancelled', 'donotrenew' => 0,
                'registrationdate' => '2026-12-15', 'expirydate' => '0000-00-00', 'nextduedate' => '2027-12-15', 'firstpaymentamount' => 799, 'recurringamount' => 1349, 'registrationperiod' => 1],
        ]);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-14 22:00'));
        $this->artisan('whmcs:import', ['--chunk' => 50])->assertSuccessful();
        $this->assertFalse(Domain::where('name', 'late-active.org')->exists());

        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-15 10:00'));
        DB::connection('whmcs')->table('tbldomains')->where('id', 19)->update(['status' => 'Active']);
        $this->artisan('whmcs:sync', ['--force' => true])->expectsOutputToContain('Reading WHMCS changes since')->assertSuccessful();

        $domain = Domain::where('legacy_whmcs_domain_id', 19)->firstOrFail();
        $this->assertSame(['late-active.org', 'active', '1349.00'], [$domain->name, $domain->status, (string) $domain->recurring_amount]);
        $this->assertSame(0, ImportRun::latest('id')->first()->counts['domains']['updated'] ?? 0); // priya.in is not re-read
    }

    public function test_only_option_and_existing_accounts_are_linked(): void
    {
        $existing = User::factory()->create(['email' => 'priya@example.in']);

        $this->artisan('whmcs:import', ['--only' => 'clients'])->assertSuccessful();
        $this->assertSame(1, $existing->fresh()->legacy_whmcs_client_id);
        $this->assertSame(0, Service::count());
        $this->assertSame(2, User::count());

        $this->artisan('whmcs:import', ['--only' => 'bogus'])->assertExitCode(2);
    }

    public function test_admin_page_checks_source_and_queues_a_run(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs(User::factory()->create(['role' => 'billing']))->get(route('admin.migrate'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.migrate'))->assertOk()->assertSee('tblclients')->assertSee('Dry run');

        // The queue is sync in tests, so the run finishes inside the request.
        $this->post(route('admin.migrate.store'), ['steps' => ['clients'], 'mode' => 'dry', 'chunk' => 100])->assertRedirect();
        $run = ImportRun::sole();
        $this->assertSame(['rolled_back', $admin->id], [$run->status, $run->user_id]);
        $this->get(route('admin.migrate.show', $run))->assertOk()->assertSee('Run #'.$run->id);
        $this->get(route('admin.migrate'))->assertSee($admin->name);

        config(['database.connections.whmcs.database' => '/nonexistent/dir/whmcs.sqlite']);
        DB::purge('whmcs');
        $this->get(route('admin.migrate', ['fresh' => 1]))->assertOk()->assertSee('Not connected');
    }

    public function test_client_ids_pins_amounts_wallet_credit_and_invoice_numbers_carry_over(): void
    {
        config(['whmcs.cc_encryption_hash' => self::CC_HASH]);
        // An account made here before the import already holds number 1: it moves above every WHMCS id.
        $early = User::factory()->create(['email' => 'early@example.in']);
        $this->assertSame(1, $early->client_number);

        $this->artisan('whmcs:import')->assertSuccessful();

        $priya = User::where('legacy_whmcs_client_id', 1)->firstOrFail();
        $john = User::where('legacy_whmcs_client_id', 2)->firstOrFail();
        $this->assertSame([1, 2], [$priya->client_number, $john->client_number]);
        $this->assertSame(3, $early->fresh()->client_number);
        foreach ([$priya, $john] as $client) {
            $this->assertMatchesRegularExpression('/^[1-9]\d{5}$/', $client->support_pin);
        }
        $this->assertNotSame($priya->support_pin, $john->support_pin);
        $this->assertSame('business', $priya->account_type);         // has a GSTIN
        $this->assertSame('NOT-A-GSTIN', $john->tax_id);               // foreign tax ID kept as tax ID

        // WHMCS amounts: first payment and recurring, one-time services never renew.
        $service = Service::where('legacy_whmcs_service_id', 10)->firstOrFail();
        $this->assertSame(['1200.00', '1000.00'], [(string) $service->first_payment_amount, (string) $service->recurring_amount]);
        $this->assertSame('S3cret!pass-for-cPanel', $service->password);  // decrypted with cc_encryption_hash, stored encrypted
        $this->assertNotSame('S3cret!pass-for-cPanel', DB::table('services')->where('id', $service->id)->value('password'));
        $oneTime = Service::where('legacy_whmcs_service_id', 12)->firstOrFail();
        $this->assertSame(['onetime', null, '0.00', '499.00', 'One time'], [$oneTime->cycle, $oneTime->next_due_at, (string) $oneTime->recurring_amount, (string) $oneTime->first_payment_amount, $oneTime->cycleLabel()]);
        $this->assertFalse($oneTime->isRecurring());
        $domain = Domain::where('legacy_whmcs_domain_id', 20)->firstOrFail();
        $this->assertSame(['799.00', '699.00'], [(string) $domain->first_payment_amount, (string) $domain->recurring_amount]);

        // WHMCS credit balance -> wallet, through the ledger.
        $this->assertSame(['250.50', 'INR'], [(string) $priya->wallet_balance, $priya->wallet_currency]);
        $line = WalletTransaction::where('user_id', $priya->id)->sole();
        $this->assertSame(['credit', 'imported', 'WHMCS-CREDIT-1', '250.50'], [$line->type, $line->source, $line->reference, (string) $line->balance_after]);
        $this->assertSame(0, WalletTransaction::where('user_id', $john->id)->count());

        // Invoice numbers: paid keeps the WHMCS number, unpaid stays a proforma, drafts are not imported.
        $this->assertSame('AH/24-25/0007', Invoice::where('legacy_whmcs_invoice_id', 30)->value('number'));
        $this->assertNull(Invoice::where('legacy_whmcs_invoice_id', 31)->value('number'));
        $this->assertNull(Invoice::where('legacy_whmcs_invoice_id', 32)->first());

        // Second run: nothing duplicates or renumbers; a changed WHMCS credit writes only the difference.
        $pins = User::orderBy('id')->pluck('support_pin', 'id')->all();
        DB::connection('whmcs')->table('tblclients')->where('id', 1)->update(['credit' => 300]);
        $this->artisan('whmcs:import')->assertSuccessful();

        $this->assertSame($pins, User::orderBy('id')->pluck('support_pin', 'id')->all());
        $this->assertSame([1, 2, 3], [$priya->fresh()->client_number, $john->fresh()->client_number, $early->fresh()->client_number]);
        $this->assertSame('AH/24-25/0007', Invoice::where('legacy_whmcs_invoice_id', 30)->value('number'));
        $this->assertSame(1, Invoice::where('legacy_whmcs_invoice_id', 30)->count());
        $this->assertSame('300.00', (string) $priya->fresh()->wallet_balance);
        $this->assertSame(['250.50', '49.50'], WalletTransaction::where('user_id', $priya->id)->orderBy('id')->pluck('amount')->map(fn ($a) => (string) $a)->all());

        $run = ImportRun::latest('id')->first();
        $this->assertSame(['updated' => 2], $run->counts['clients']);
        $this->assertSame(1, $run->counts['wallet']['updated']);
        $this->assertSame(0, $run->totals()['errors']);

        // A third run with no change writes no wallet line.
        $this->artisan('whmcs:import')->assertSuccessful();
        $this->assertSame(2, WalletTransaction::where('user_id', $priya->id)->count());
    }

    public function test_without_the_encryption_key_passwords_are_left_out_and_explained(): void
    {
        $this->artisan('whmcs:import', ['--only' => 'clients,services'])->assertSuccessful();

        $this->assertNull(Service::where('legacy_whmcs_service_id', 10)->value('password'));
        $this->assertStringContainsString('WHMCS_CC_ENCRYPTION_HASH', ImportRun::sole()->log);

        config(['whmcs.cc_encryption_hash' => 'the-wrong-key']);
        $this->artisan('whmcs:import', ['--only' => 'services'])->assertSuccessful();
        $this->assertNull(Service::where('legacy_whmcs_service_id', 10)->value('password'));
        $this->assertStringContainsString('could not be decrypted', ImportRun::latest('id')->first()->log);
    }

    public function test_a_failing_row_is_counted_as_an_error_and_the_run_goes_on(): void
    {
        Service::saving(function (Service $service) {
            if ($service->legacy_whmcs_service_id === 12) {
                throw new \RuntimeException('Disk full');
            }
        });

        $this->artisan('whmcs:import')->assertSuccessful();

        $run = ImportRun::sole();
        $this->assertSame('completed', $run->status);
        $this->assertSame(1, $run->counts['services']['errors']);
        $this->assertSame(1, $run->totals()['errors']);
        $this->assertSame(['Service 12: Disk full'], $run->logLines('error'));
        $this->assertNotNull(Service::where('legacy_whmcs_service_id', 10)->first());
        $this->assertNull(Service::where('legacy_whmcs_service_id', 12)->first());
        $this->assertSame(2, Invoice::count());                      // later steps still ran

        config(['admin.require_two_factor' => false]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.migrate.show', $run))
            ->assertOk()->assertSee('Errors (row not imported')->assertSee('Service 12: Disk full');
    }

    public function test_products_are_mapped_in_the_admin_without_env(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.migrate.products'), ['map' => [1 => 'shared-plus', 2 => 'no-such-plan']])->assertSessionHasErrors('map.2');
        $this->actingAs($admin)->post(route('admin.migrate.products'), ['map' => [1 => 'shared-plus', 2 => 'shared-plus']])->assertRedirect();

        $this->artisan('whmcs:import', ['--chunk' => 50])->assertSuccessful();
        $this->assertSame('shared-plus', Service::where('legacy_whmcs_service_id', 11)->value('plan_slug'));
        $this->actingAs($admin)->get(route('admin.migrate'))->assertOk()->assertSee('Save mapping')->assertDontSee('WHMCS_PRODUCT_MAP');
    }

    public function test_a_whmcs_product_can_keep_its_own_name_and_its_vps_gets_the_root_login(): void
    {
        config(['admin.require_two_factor' => false, 'whmcs.products' => [1 => 'shared-plus']]);
        DB::connection('whmcs')->table('tblproducts')->where('id', 2)->update(['name' => 'Mega VPS']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.migrate'))->assertOk()->assertSee('Keep WHMCS names for all 1 unmapped')->assertSee('Keep WHMCS name as VPS / server');
        // The page keeps what it read from WHMCS for 10 minutes; Refresh WHMCS counts re-reads it.
        DB::connection('whmcs')->table('tblproducts')->where('id', 1)->update(['name' => 'Business Renamed']);
        $this->get(route('admin.migrate'))->assertOk()->assertDontSee('Business Renamed')->assertSee('Refresh WHMCS counts');
        $this->get(route('admin.migrate', ['fresh' => 1]))->assertOk()->assertSee('Business Renamed');

        $this->post(route('admin.migrate.products'), ['map' => [1 => 'shared-plus'], 'auto' => '1'])->assertRedirect()->assertSessionHasNoErrors();

        $plan = \App\Models\HostingPlan::where('slug', 'whmcs-mega-vps')->firstOrFail();
        $this->assertSame(['vps', 'Mega VPS', false], [$plan->group, $plan->name, $plan->is_active]);
        $this->assertNull(app(\App\Services\Pricing\PricingService::class)->plan('whmcs-mega-vps')); // never sold on the site

        $this->artisan('whmcs:import', ['--chunk' => 50])->assertSuccessful();
        $vps = Service::where('legacy_whmcs_service_id', 11)->firstOrFail();
        $this->assertSame(['whmcs-mega-vps', 'vps'], [$vps->plan_slug, $vps->group]);
        $this->assertStringContainsString('Mega VPS', $vps->name());
        $this->assertSame('shared-plus', Service::where('legacy_whmcs_service_id', 10)->value('plan_slug'));

        // Saved again: the same plan is reused; a real plan chosen later wins over it.
        $this->post(route('admin.migrate.products'), ['map' => [1 => 'shared-plus', 2 => 'keep:vps']])->assertRedirect();
        $this->assertSame(1, \App\Models\HostingPlan::where('slug', 'like', 'whmcs-%')->count());

        // Root login: the admin service page of that VPS.
        $this->get(route('admin.services.show', $vps))->assertOk()->assertSee('VPS login details');
        $this->put(route('admin.services.login-details', $vps), ['ip_address' => '160.187.68.59', 'ssh_port' => 22, 'username' => 'root',
            'password' => 'R00t-pass-for-test', 'ticket' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $vps->refresh();
        $this->assertSame(['160.187.68.59', 'root', 'R00t-pass-for-test'], [$vps->ip_address, $vps->username, $vps->password]);
        $this->assertTrue(Ticket::where('user_id', $vps->user_id)->where('subject', 'like', 'VPS login details%')->exists());

        $this->post(route('admin.migrate.products'), ['map' => [1 => 'shared-plus', 2 => 'vps-dev-in-launch']])->assertRedirect();
        $this->assertSame('vps-dev-in-launch', app(WhmcsImporter::class)->productMap()[2]);
        // The VPS already imported follows the new mapping at once, its login untouched.
        $vps->refresh();
        $this->assertSame(['vps-dev-in-launch', 'vps', 'R00t-pass-for-test'], [$vps->plan_slug, $vps->group, $vps->password]);

        // Mail first mapped to the wrong product family moves with its plan (Titan vs Google decides the webmail and DNS).
        $this->post(route('admin.migrate.products'), ['map' => [1 => 'shared-plus', 2 => 'keep:email']])->assertRedirect()->assertSessionHas('status');
        $this->assertSame('email', $vps->fresh()->group);

        // Titan and Google Workspace are two products: both are named apart in the list and guessed apart.
        $this->get(route('admin.migrate'))->assertOk()->assertSee('Business Email (Titan): Starter')
            ->assertSee('Business Gmail (Google Workspace): Google Workspace Business Email')->assertSee('Keep WHMCS name as Business Gmail (Google Workspace)');
        $guess = fn (string $name) => \App\Http\Controllers\Admin\MigrateController::guessGroup(['name' => $name, 'group' => '', 'type' => 'other']);
        $this->assertSame(['email', 'workspace', 'workspace', 'vps', 'shared'], [$guess('Business Email'), $guess('Business Gmail'), $guess('Google Workspace'), $guess('Customized VPS'), $guess('Seed')]);
    }

    public function test_source_database_is_entered_in_the_admin_and_the_password_is_never_shown(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $form = ['whmcs_db_host' => '127.0.0.1', 'whmcs_db_port' => 1, 'whmcs_db_database' => 'acct_whmcs', 'whmcs_db_username' => 'acct_reader'];

        $this->actingAs($admin)->post(route('admin.migrate.source'), $form)->assertSessionHasErrors('whmcs_db_password');
        $this->actingAs($admin)->post(route('admin.migrate.source'), $form + ['whmcs_db_password' => 'S3cret-Pass!', 'whmcs_cc_hash' => 'hash-xyz'])
            ->assertRedirect()->assertSessionHas('error');

        $this->assertSame('mysql', config('database.connections.whmcs.driver'));
        $this->assertSame(['acct_whmcs', 'acct_reader', 'S3cret-Pass!', 'hash-xyz'], [config('database.connections.whmcs.database'),
            config('database.connections.whmcs.username'), config('database.connections.whmcs.password'), config('whmcs.cc_encryption_hash')]);
        $stored = \App\Models\SiteSetting::where('key', 'whmcs_db_password')->value('value');
        $this->assertNotSame('S3cret-Pass!', $stored);
        $this->assertStringNotContainsString('S3cret', json_encode(\App\Models\AuditLog::pluck('meta')));
        $this->assertStringNotContainsString('hash-xyz', json_encode(\App\Models\AuditLog::pluck('meta')));

        // Blank password keeps the saved one; the page never prints it.
        $this->actingAs($admin)->post(route('admin.migrate.source'), $form)->assertSessionHasNoErrors();
        $this->assertSame($stored, \App\Models\SiteSetting::where('key', 'whmcs_db_password')->value('value'));
        $this->actingAs($admin)->get(route('admin.migrate'))->assertOk()->assertSee('acct_reader')->assertSee('Saved. Leave blank to keep it.')
            ->assertDontSee('S3cret-Pass!')->assertDontSee('hash-xyz');

        $this->actingAs($admin)->delete(route('admin.migrate.source.forget'))->assertRedirect();
        $this->assertFalse(\App\Models\SiteSetting::whereIn('key', ['whmcs_db_password', 'whmcs_cc_hash', 'whmcs_db_username'])->exists());
    }

    public function test_map_option_saves_the_mapping_from_the_shell(): void
    {
        $this->artisan('whmcs:import', ['--map' => '2:no-such-plan'])->assertExitCode(2);
        $this->artisan('whmcs:import', ['--map' => '2:shared-plus'])->expectsOutputToContain('Product mapping saved')->assertSuccessful();
        $this->assertSame([2 => 'shared-plus'], app(\App\Services\Whmcs\WhmcsSource::class)->productMap());
        $this->artisan('whmcs:import', ['--map' => '2:'])->assertSuccessful();
        $this->assertSame([], app(\App\Services\Whmcs\WhmcsSource::class)->productMap());
        $this->assertSame(0, ImportRun::count());
    }

    public function test_products_option_lists_the_mapping(): void
    {
        $this->artisan('whmcs:import', ['--products' => true])
            ->expectsOutputToContain('NOT MAPPED')->expectsOutputToContain('Active/suspended')
            ->expectsOutputToContain('shared-plus')
            ->assertSuccessful();
        $this->assertSame(0, ImportRun::count());

        config(['admin.require_two_factor' => false]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.migrate'))
            ->assertOk()->assertSee('Product mapping')->assertSee('Legacy Gold')->assertSee('Not mapped')->assertSee('Active / suspended');
    }

    public function test_whmcs_orders_come_over_linked_to_their_invoice_services_and_domains_without_alerts(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-14 22:00'));
        $db = DB::connection('whmcs');
        $db->table('tblorders')->insert([
            ['id' => 90, 'ordernum' => '4455667788', 'userid' => 1, 'date' => '2024-03-01 10:00:00', 'amount' => 1180, 'invoiceid' => 30, 'status' => 'Active', 'ipaddress' => '203.0.113.9'],
            ['id' => 91, 'ordernum' => '9988776655', 'userid' => 2, 'date' => '2026-12-14 09:00:00', 'amount' => 9, 'invoiceid' => 31, 'status' => 'Pending', 'ipaddress' => ''],
            ['id' => 92, 'ordernum' => '1112223334', 'userid' => 1, 'date' => '2023-01-01 09:00:00', 'amount' => 50, 'invoiceid' => 0, 'status' => 'Fraud', 'ipaddress' => ''],
        ]);
        $db->table('tblhosting')->where('id', 10)->update(['orderid' => 90]);
        $db->table('tbldomains')->where('id', 20)->update(['orderid' => 90]);

        $this->artisan('whmcs:import', ['--chunk' => 50])->assertSuccessful();

        $order = Order::where('legacy_whmcs_order_id', 90)->firstOrFail();
        $this->assertSame(['4455667788', 'active', '1180.00', '203.0.113.9', 'INR'], [$order->number, $order->status, (string) $order->total, $order->ip_address, $order->currency]);
        $this->assertSame('2024-03-01', $order->created_at->toDateString());
        $this->assertSame($order->id, Invoice::where('legacy_whmcs_invoice_id', 30)->value('order_id'));
        $this->assertSame($order->id, Service::where('legacy_whmcs_service_id', 10)->value('order_id'));
        $this->assertSame($order->id, Domain::where('legacy_whmcs_domain_id', 20)->value('order_id'));
        $this->assertSame('pending', Order::where('legacy_whmcs_order_id', 91)->value('status'));
        $this->assertSame('fraud', Order::where('legacy_whmcs_order_id', 92)->value('status'));
        $this->assertNotNull(Order::where('legacy_whmcs_order_id', 91)->value('alerted_at')); // never announced as a new order

        // Admin: listed, with the WHMCS note; not counted as waiting here while WHMCS is open.
        config(['admin.require_two_factor' => false]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('admin.orders'))->assertOk()->assertSee('4455667788')->assertSee('9988776655');
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Imported from WHMCS');
        $this->assertSame(0, app(\App\Services\Admin\StaffNotifications::class)->badges($this->app['auth']->user())['orders']);

        // Live sync: WHMCS accepts the pending order, re-run is idempotent.
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-15 10:00'));
        $db->table('tblorders')->where('id', 91)->update(['status' => 'Active']);
        $this->artisan('whmcs:sync', ['--force' => true])->assertSuccessful();
        $this->assertSame('active', Order::where('legacy_whmcs_order_id', 91)->value('status'));
        $this->assertSame(3, Order::whereNotNull('legacy_whmcs_order_id')->count());
        $this->artisan('whmcs:verify')->expectsOutputToContain('Orders')->assertSuccessful();
    }

    public function test_wallet_shows_the_whmcs_credit_as_carried_over_and_verify_explains_it(): void
    {
        DB::connection('whmcs')->table('tblcredit')->insert([
            ['id' => 1, 'clientid' => 1, 'date' => '2024-03-05', 'description' => 'Overpayment on Invoice #30', 'amount' => 250.50],
        ]);
        $this->artisan('whmcs:import', ['--chunk' => 50])->assertSuccessful();
        config(['admin.require_two_factor' => false]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('admin.wallet'))->assertOk()
            ->assertSee('credit they already had in WHMCS')->assertSee('250.50')->assertSee('WHMCS credit');
        $this->artisan('whmcs:verify', ['--credit' => true])
            ->expectsOutputToContain('Overpayment on Invoice #30')->expectsOutputToContain('Credit Balance')->assertSuccessful();
    }

    public function test_live_sync_tells_the_team_on_telegram_about_new_whmcs_clients_orders_tickets_and_replies(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-14 22:00'));
        config(['notify.telegram.token' => '123:ABC', 'notify.telegram.chat_ids' => '-100200']);
        \Illuminate\Support\Facades\Http::fake(['api.telegram.org/*' => \Illuminate\Support\Facades\Http::response(['ok' => true])]);
        $this->artisan('whmcs:import', ['--chunk' => 50])->assertSuccessful();
        \Illuminate\Support\Facades\Http::assertNothingSent(); // a manual import never alerts

        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-15 10:00'));
        $db = DB::connection('whmcs');
        $db->table('tblclients')->insert(['id' => 3, 'firstname' => 'Neha', 'lastname' => 'Verma', 'email' => 'neha@shop.test', 'country' => 'IN', 'status' => 'Active', 'datecreated' => '2026-12-15']);
        $db->table('tblorders')->insert([
            ['id' => 93, 'ordernum' => '5550001', 'userid' => 3, 'date' => '2026-12-15 09:30:00', 'amount' => 499, 'invoiceid' => 0, 'status' => 'Pending', 'ipaddress' => ''],
            ['id' => 94, 'ordernum' => '5550002', 'userid' => 1, 'date' => '2021-01-01 09:30:00', 'amount' => 10, 'invoiceid' => 0, 'status' => 'Cancelled', 'ipaddress' => ''],
        ]);
        $db->table('tbltickets')->insert(['id' => 42, 'tid' => 'NEW-777777', 'did' => 1, 'userid' => 3, 'title' => 'Site down', 'message' => 'Help', 'status' => 'Open',
            'urgency' => 'High', 'service' => '', 'date' => '2026-12-15 09:40:00', 'lastreply' => '2026-12-15 09:40:00']);
        $db->table('tblticketreplies')->insert(['id' => 52, 'tid' => 40, 'userid' => 1, 'name' => '', 'admin' => '', 'message' => 'Any update?', 'date' => '2026-12-15 09:50:00']);
        $db->table('tbltickets')->where('id', 40)->update(['lastreply' => '2026-12-15 09:50:00']);

        $this->artisan('whmcs:sync', ['--force' => true])->assertSuccessful();

        $sent = collect(\Illuminate\Support\Facades\Http::recorded())->map(fn ($pair) => (string) $pair[0]['text'])->implode("\n---\n");
        $this->assertStringContainsString('1 new order on the old site (WHMCS)', $sent);
        $this->assertStringContainsString('Order 5550001', $sent);
        $this->assertStringNotContainsString('5550002', $sent);                 // an old order found late stays quiet
        $this->assertStringContainsString('1 new client signed up', $sent);
        $this->assertStringContainsString('neha@shop.test', $sent);
        $this->assertStringContainsString('#NEW-777777 Site down', $sent);
        $this->assertStringContainsString('1 new client reply on tickets', $sent);
        $this->assertStringContainsString('#ABC-123456', $sent);
        $this->assertStringNotContainsString('123:ABC', $sent);

        // Nothing new: no message.
        $before = count(\Illuminate\Support\Facades\Http::recorded());
        $this->artisan('whmcs:sync', ['--force' => true])->assertSuccessful();
        $this->assertCount($before, \Illuminate\Support\Facades\Http::recorded());
    }
    private function buildWhmcs(): void
    {
        $schema = Schema::connection('whmcs');
        $db = DB::connection('whmcs');

        $schema->create('tblcurrencies', function (Blueprint $t) { $t->id(); $t->string('code'); });
        $schema->create('tblclients', function (Blueprint $t) {
            $t->id();
            foreach (['firstname', 'lastname', 'companyname', 'email', 'address1', 'address2', 'city', 'state', 'postcode', 'country', 'phonenumber', 'tax_id', 'password', 'status'] as $c) {
                $t->string($c)->default('');
            }
            $t->integer('currency')->default(1);
            $t->decimal('credit', 10, 2)->default(0);
            $t->string('datecreated')->default('0000-00-00');
        });
        $schema->create('tblservers', function (Blueprint $t) {
            $t->id();
            foreach (['name', 'hostname', 'ipaddress', 'username', 'type'] as $c) {
                $t->string($c)->default('');
            }
            $t->integer('maxaccounts')->default(0);
        });
        $schema->create('tblproducts', function (Blueprint $t) { $t->id(); $t->string('name'); });
        $schema->create('tblhosting', function (Blueprint $t) {
            $t->id();
            $t->integer('userid'); $t->integer('packageid'); $t->integer('server')->default(0);
            foreach (['domain', 'billingcycle', 'domainstatus', 'username', 'password', 'suspendreason', 'regdate', 'nextduedate', 'dedicatedip'] as $c) {
                $t->string($c)->default('');
            }
            $t->decimal('firstpaymentamount', 10, 2)->default(0);
            $t->decimal('amount', 10, 2)->default(0);
            $t->integer('orderid')->default(0);
        });
        $schema->create('tbldomains', function (Blueprint $t) {
            $t->id();
            $t->integer('userid'); $t->integer('registrationperiod')->default(1); $t->integer('donotrenew')->default(0);
            foreach (['domain', 'registrar', 'status', 'registrationdate', 'expirydate', 'nextduedate'] as $c) {
                $t->string($c)->default('');
            }
            $t->decimal('firstpaymentamount', 10, 2)->default(0);
            $t->decimal('recurringamount', 10, 2)->default(0);
            $t->integer('orderid')->default(0);
        });
        $schema->create('tblorders', function (Blueprint $t) {
            $t->id(); $t->string('ordernum'); $t->integer('userid'); $t->string('date'); $t->decimal('amount', 10, 2)->default(0);
            $t->integer('invoiceid')->default(0); $t->string('status'); $t->string('ipaddress')->default('');
        });
        $schema->create('tblcredit', function (Blueprint $t) {
            $t->id(); $t->integer('clientid'); $t->string('date'); $t->string('description'); $t->decimal('amount', 10, 2);
        });
        $schema->create('tblinvoices', function (Blueprint $t) {
            $t->id();
            $t->integer('userid');
            foreach (['invoicenum', 'status', 'date', 'duedate', 'datepaid'] as $c) {
                $t->string($c)->default('');
            }
            foreach (['subtotal', 'tax', 'tax2', 'total', 'taxrate', 'taxrate2'] as $c) {
                $t->decimal($c, 10, 2)->default(0);
            }
        });
        $schema->create('tblinvoiceitems', function (Blueprint $t) {
            $t->id(); $t->integer('invoiceid'); $t->integer('userid'); $t->string('type'); $t->integer('relid'); $t->text('description'); $t->decimal('amount', 10, 2);
        });
        $schema->create('tblaccounts', function (Blueprint $t) {
            $t->id(); $t->integer('userid'); $t->integer('invoiceid'); $t->string('gateway'); $t->string('transid'); $t->string('date');
            $t->decimal('amountin', 10, 2)->default(0);
        });
        $schema->create('tblticketdepartments', function (Blueprint $t) { $t->id(); $t->string('name'); });
        $schema->create('tbltickets', function (Blueprint $t) {
            $t->id(); $t->string('tid'); $t->integer('did'); $t->integer('userid'); $t->string('title'); $t->text('message');
            $t->string('status'); $t->string('urgency'); $t->string('service')->default(''); $t->string('date'); $t->string('lastreply');
            $t->integer('merged_ticket_id')->default(0); $t->string('name')->default(''); $t->string('email')->default('');
        });
        $schema->create('tblticketreplies', function (Blueprint $t) {
            $t->id(); $t->integer('tid'); $t->integer('userid'); $t->string('name'); $t->string('admin'); $t->text('message'); $t->string('date');
        });

        $db->table('tblcurrencies')->insert([['id' => 1, 'code' => 'INR'], ['id' => 2, 'code' => 'USD']]);
        $db->table('tblclients')->insert([
            ['id' => 1, 'firstname' => 'Priya', 'lastname' => 'Shah', 'email' => 'Priya@Example.in', 'state' => 'Maharashtra', 'country' => 'IN',
                'tax_id' => '27AAPFU0939F1ZV', 'password' => md5('old-whmcs-pass'), 'status' => 'Active', 'currency' => 1, 'credit' => 250.50, 'datecreated' => '2021-04-02'],
            ['id' => 2, 'firstname' => 'John', 'lastname' => 'Doe', 'email' => 'john@example.com', 'state' => 'CA', 'country' => 'US',
                'tax_id' => 'NOT-A-GSTIN', 'password' => '', 'status' => 'Active', 'currency' => 2, 'credit' => 0, 'datecreated' => '0000-00-00'],
        ]);
        $db->table('tblservers')->insert([
            ['id' => 5, 'name' => 'IN-1', 'hostname' => 'in1.example.net', 'ipaddress' => '203.0.113.10', 'username' => 'root', 'type' => 'cpanel'],
            ['id' => 6, 'name' => 'Old Plesk', 'hostname' => 'p.example.net', 'ipaddress' => '', 'username' => 'admin', 'type' => 'plesk'],
        ]);
        $db->table('tblproducts')->insert([['id' => 1, 'name' => 'Business'], ['id' => 2, 'name' => 'Legacy Gold']]);
        $db->table('tblhosting')->insert([
            ['id' => 10, 'userid' => 1, 'packageid' => 1, 'server' => 5, 'domain' => 'priya.in', 'billingcycle' => 'Annually', 'domainstatus' => 'Active',
                'username' => 'priya123', 'password' => (new WhmcsCrypt(self::CC_HASH))->encrypt('S3cret!pass-for-cPanel'), 'regdate' => '2023-03-01', 'nextduedate' => '2025-03-01',
                'firstpaymentamount' => 1200, 'amount' => 1000],
            ['id' => 11, 'userid' => 2, 'packageid' => 2, 'server' => 5, 'domain' => 'john.com', 'billingcycle' => 'Monthly', 'domainstatus' => 'Active',
                'username' => 'john', 'password' => '', 'regdate' => '2023-03-01', 'nextduedate' => '2025-03-01', 'firstpaymentamount' => 9, 'amount' => 9],
            ['id' => 12, 'userid' => 1, 'packageid' => 1, 'server' => 0, 'domain' => 'shop.priya.in', 'billingcycle' => 'One Time', 'domainstatus' => 'Active',
                'username' => '', 'password' => '', 'regdate' => '2024-01-10', 'nextduedate' => '2024-01-10', 'firstpaymentamount' => 499, 'amount' => 499],
        ]);
        $db->table('tbldomains')->insert([
            ['id' => 20, 'userid' => 1, 'domain' => 'priya.in', 'registrar' => 'namecheap', 'status' => 'Active', 'donotrenew' => 1,
                'registrationdate' => '2023-03-01', 'expirydate' => '2027-03-01', 'nextduedate' => '2027-03-01', 'firstpaymentamount' => 799, 'recurringamount' => 1398, 'registrationperiod' => 2],
        ]);
        $db->table('tblinvoices')->insert([
            ['id' => 30, 'userid' => 1, 'invoicenum' => 'AH/24-25/0007', 'status' => 'Paid', 'date' => '2024-03-01', 'duedate' => '2024-03-01',
                'datepaid' => '2024-03-02 11:00:00', 'subtotal' => 1000, 'tax' => 90, 'tax2' => 90, 'total' => 1180, 'taxrate' => 9, 'taxrate2' => 9],
            ['id' => 31, 'userid' => 2, 'invoicenum' => '', 'status' => 'Unpaid', 'date' => '2024-05-01', 'duedate' => '2024-05-08',
                'datepaid' => '0000-00-00 00:00:00', 'subtotal' => 9, 'tax' => 0, 'tax2' => 0, 'total' => 9, 'taxrate' => 0, 'taxrate2' => 0],
            ['id' => 32, 'userid' => 1, 'invoicenum' => '', 'status' => 'Draft', 'date' => '2024-07-01', 'duedate' => '2024-07-08',
                'datepaid' => '0000-00-00 00:00:00', 'subtotal' => 5, 'tax' => 0, 'tax2' => 0, 'total' => 5, 'taxrate' => 0, 'taxrate2' => 0],
        ]);
        $db->table('tblinvoiceitems')->insert([
            ['id' => 300, 'invoiceid' => 30, 'userid' => 1, 'type' => 'Hosting', 'relid' => 10, 'description' => 'Business - priya.in', 'amount' => 700],
            ['id' => 301, 'invoiceid' => 30, 'userid' => 1, 'type' => 'Domain', 'relid' => 20, 'description' => 'Domain renewal &amp; DNS', 'amount' => 300],
            ['id' => 310, 'invoiceid' => 31, 'userid' => 2, 'type' => 'Hosting', 'relid' => 11, 'description' => 'Legacy Gold', 'amount' => 9],
        ]);
        $db->table('tblaccounts')->insert([
            ['id' => 70, 'userid' => 1, 'invoiceid' => 30, 'gateway' => 'razorpay', 'transid' => 'pay_X', 'date' => '2024-03-02 11:00:00', 'amountin' => 1180],
            ['id' => 71, 'userid' => 1, 'invoiceid' => 0, 'gateway' => 'banktransfer', 'transid' => 'credit', 'date' => '2024-03-02', 'amountin' => 50],
        ]);
        $db->table('tblticketdepartments')->insert([['id' => 1, 'name' => 'Technical Support'], ['id' => 2, 'name' => 'Billing & Accounts']]);
        $db->table('tbltickets')->insert([
            ['id' => 40, 'tid' => 'ABC-123456', 'did' => 2, 'userid' => 1, 'title' => 'Invoice question', 'message' => '<p>Hello</p><p>Please check</p>',
                'status' => 'Answered', 'urgency' => 'High', 'service' => 'S10', 'date' => '2024-06-01 09:00:00', 'lastreply' => '2024-06-02 09:00:00', 'name' => '', 'email' => ''],
            ['id' => 41, 'tid' => 'GST-000001', 'did' => 1, 'userid' => 0, 'title' => 'Pre-sales', 'message' => 'Hi', 'status' => 'Closed', 'urgency' => 'Low',
                'service' => '', 'date' => '2024-06-01', 'lastreply' => '2024-06-01', 'name' => 'Ravi Guest', 'email' => 'Ravi@Guest.in'],
            ['id' => 43, 'tid' => 'GST-000002', 'did' => 1, 'userid' => 0, 'title' => 'Wrote from my account email', 'message' => 'Hi again', 'status' => 'Closed', 'urgency' => 'Low',
                'service' => '', 'date' => '2024-06-03', 'lastreply' => '2024-06-03', 'name' => 'P', 'email' => 'PRIYA@example.in'],
        ]);
        $db->table('tblticketreplies')->insert([
            ['id' => 51, 'tid' => 40, 'userid' => 0, 'name' => '', 'admin' => 'Asha (Billing)', 'message' => 'Fixed it.', 'date' => '2024-06-02 09:00:00'],
        ]);
    }
}
