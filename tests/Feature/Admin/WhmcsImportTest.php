<?php

namespace Tests\Feature\Admin;

use App\Models\Domain;
use App\Models\ImportRun;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Registrar;
use App\Models\Server;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Billing\BillingTestCase;

/** whmcs:import against a small WHMCS schema on an in-memory SQLite "whmcs" connection. */
class WhmcsImportTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.connections.whmcs' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false],
            'whmcs.connection' => 'whmcs',
            'whmcs.products' => [1 => 'shared-business'],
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
        $this->assertSame(['shared-business', 'annually', 'active', 'priya123'], [$service->plan_slug, $service->cycle, $service->status, $service->username]);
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
        $this->assertSame(0, Ticket::where('legacy_whmcs_ticket_id', 41)->count()); // guest ticket

        // The WHMCS password signs the client in and is replaced by a bcrypt hash.
        $this->post(route('login.store'), ['email' => 'priya@example.in', 'password' => 'old-whmcs-pass'])->assertRedirect(route('dashboard'));
        $this->assertNull($priya->fresh()->legacy_password);
        $this->assertTrue(Hash::check('old-whmcs-pass', $priya->fresh()->password));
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
        $this->get(route('admin.migrate'))->assertOk()->assertSee('Not connected');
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
            foreach (['domain', 'billingcycle', 'domainstatus', 'username', 'suspendreason', 'regdate', 'nextduedate'] as $c) {
                $t->string($c)->default('');
            }
            $t->decimal('amount', 10, 2)->default(0);
        });
        $schema->create('tbldomains', function (Blueprint $t) {
            $t->id();
            $t->integer('userid'); $t->integer('registrationperiod')->default(1); $t->integer('donotrenew')->default(0);
            foreach (['domain', 'registrar', 'status', 'registrationdate', 'expirydate', 'nextduedate'] as $c) {
                $t->string($c)->default('');
            }
            $t->decimal('recurringamount', 10, 2)->default(0);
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
            $t->integer('merged_ticket_id')->default(0);
        });
        $schema->create('tblticketreplies', function (Blueprint $t) {
            $t->id(); $t->integer('tid'); $t->integer('userid'); $t->string('name'); $t->string('admin'); $t->text('message'); $t->string('date');
        });

        $db->table('tblcurrencies')->insert([['id' => 1, 'code' => 'INR'], ['id' => 2, 'code' => 'USD']]);
        $db->table('tblclients')->insert([
            ['id' => 1, 'firstname' => 'Priya', 'lastname' => 'Shah', 'email' => 'Priya@Example.in', 'state' => 'Maharashtra', 'country' => 'IN',
                'tax_id' => '27AAPFU0939F1ZV', 'password' => md5('old-whmcs-pass'), 'status' => 'Active', 'currency' => 1, 'datecreated' => '2021-04-02'],
            ['id' => 2, 'firstname' => 'John', 'lastname' => 'Doe', 'email' => 'john@example.com', 'state' => 'CA', 'country' => 'US',
                'tax_id' => 'NOT-A-GSTIN', 'password' => '', 'status' => 'Active', 'currency' => 2, 'datecreated' => '0000-00-00'],
        ]);
        $db->table('tblservers')->insert([
            ['id' => 5, 'name' => 'IN-1', 'hostname' => 'in1.example.net', 'ipaddress' => '203.0.113.10', 'username' => 'root', 'type' => 'cpanel'],
            ['id' => 6, 'name' => 'Old Plesk', 'hostname' => 'p.example.net', 'ipaddress' => '', 'username' => 'admin', 'type' => 'plesk'],
        ]);
        $db->table('tblproducts')->insert([['id' => 1, 'name' => 'Business'], ['id' => 2, 'name' => 'Legacy Gold']]);
        $db->table('tblhosting')->insert([
            ['id' => 10, 'userid' => 1, 'packageid' => 1, 'server' => 5, 'domain' => 'priya.in', 'billingcycle' => 'Annually', 'domainstatus' => 'Active',
                'username' => 'priya123', 'regdate' => '2023-03-01', 'nextduedate' => '2025-03-01', 'amount' => 1000],
            ['id' => 11, 'userid' => 2, 'packageid' => 2, 'server' => 5, 'domain' => 'john.com', 'billingcycle' => 'Monthly', 'domainstatus' => 'Active',
                'username' => 'john', 'regdate' => '2023-03-01', 'nextduedate' => '2025-03-01', 'amount' => 9],
        ]);
        $db->table('tbldomains')->insert([
            ['id' => 20, 'userid' => 1, 'domain' => 'priya.in', 'registrar' => 'namecheap', 'status' => 'Active', 'donotrenew' => 1,
                'registrationdate' => '2023-03-01', 'expirydate' => '2027-03-01', 'nextduedate' => '2027-03-01', 'recurringamount' => 1398, 'registrationperiod' => 2],
        ]);
        $db->table('tblinvoices')->insert([
            ['id' => 30, 'userid' => 1, 'invoicenum' => 'AH/24-25/0007', 'status' => 'Paid', 'date' => '2024-03-01', 'duedate' => '2024-03-01',
                'datepaid' => '2024-03-02 11:00:00', 'subtotal' => 1000, 'tax' => 90, 'tax2' => 90, 'total' => 1180, 'taxrate' => 9, 'taxrate2' => 9],
            ['id' => 31, 'userid' => 2, 'invoicenum' => '', 'status' => 'Unpaid', 'date' => '2024-05-01', 'duedate' => '2024-05-08',
                'datepaid' => '0000-00-00 00:00:00', 'subtotal' => 9, 'tax' => 0, 'tax2' => 0, 'total' => 9, 'taxrate' => 0, 'taxrate2' => 0],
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
                'status' => 'Answered', 'urgency' => 'High', 'service' => 'S10', 'date' => '2024-06-01 09:00:00', 'lastreply' => '2024-06-02 09:00:00'],
            ['id' => 41, 'tid' => 'GST-000001', 'did' => 1, 'userid' => 0, 'title' => 'Pre-sales', 'message' => 'Hi', 'status' => 'Open', 'urgency' => 'Low',
                'service' => '', 'date' => '2024-06-01', 'lastreply' => '2024-06-01'],
        ]);
        $db->table('tblticketreplies')->insert([
            ['id' => 51, 'tid' => 40, 'userid' => 0, 'name' => '', 'admin' => 'Asha (Billing)', 'message' => 'Fixed it.', 'date' => '2024-06-02 09:00:00'],
        ]);
    }
}
