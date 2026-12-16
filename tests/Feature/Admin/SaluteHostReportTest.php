<?php

namespace Tests\Feature\Admin;

use App\Models\SiteSetting;
use App\Models\User;
use App\Services\SaluteHost\SaluteHostSource;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Owner 2026-12-16: administrators read SaluteHost (other Laravel site, same server) from this dashboard: sales by date and
 * month, domains, hosting, VPS and WHM servers. Read-only; other staff never see it; the database password is write-only.
 */
class SaluteHostReportTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
    }

    private function fakeSaluteHost(): void
    {
        config(['database.connections.salutehost' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        $schema = Schema::connection('salutehost');
        $schema->create('users', function (Blueprint $t) {
            $t->id(); $t->string('email'); $t->string('role')->default('client'); $t->timestamps(); $t->softDeletes();
        });
        $schema->create('orders', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->json('items'); $t->decimal('total_amount', 10, 2); $t->string('status');
            $t->string('payment_method')->nullable(); $t->string('transaction_id')->nullable(); $t->timestamp('payment_date')->nullable(); $t->timestamps();
        });
        $schema->create('domains', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->string('domain_name'); $t->string('status'); $t->timestamp('expiry_date')->nullable(); $t->timestamps();
        });
        $schema->create('hosting_accounts', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->string('domain_name'); $t->string('plan_name'); $t->unsignedBigInteger('server_id')->nullable(); $t->string('status'); $t->timestamps();
        });
        $schema->create('hermes_instances', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->string('instance_id'); $t->string('region'); $t->string('status'); $t->timestamps();
        });
        $schema->create('whm_servers', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('host'); $t->string('server_ip')->nullable(); $t->integer('max_accounts'); $t->string('status'); $t->boolean('is_default')->default(false); $t->timestamps();
        });
        // wallets, wallet_transactions and support_tickets are left out on purpose: those sections must say "Not available".

        $db = DB::connection('salutehost');
        $db->table('users')->insert([['id' => 1, 'email' => 'buyer@salute.test', 'role' => 'client', 'created_at' => now()], ['id' => 2, 'email' => 'old@salute.test', 'role' => 'client', 'created_at' => now()->subYear()]]);
        $db->table('orders')->insert([
            ['user_id' => 1, 'status' => 'completed', 'total_amount' => 3497, 'payment_method' => 'razorpay', 'transaction_id' => 'pay_SALUTE1', 'payment_date' => now(), 'created_at' => now(),
                'items' => json_encode([
                    'example.in' => ['type' => 'domain', 'domain' => 'example.in', 'action' => 'register', 'price' => 499],
                    'old.com' => ['type' => 'domain', 'domain' => 'old.com', 'action' => 'renewal', 'price' => 999],
                    'bundle_1' => ['type' => 'bundle', 'plan_name' => 'Starter', 'domain_name' => 'shop.co.in', 'domain_action' => 'register', 'hosting_price' => 1199, 'domain_price' => 300, 'price' => 1499],
                    'hermes_1' => ['type' => 'hermes', 'name' => 'Hermes Pro', 'price' => 500],
                ])],
            ['user_id' => 2, 'status' => 'pending', 'total_amount' => 999, 'payment_method' => null, 'transaction_id' => null, 'payment_date' => null, 'created_at' => now(),
                'items' => json_encode(['x' => ['type' => 'domain', 'domain' => 'unpaid.com', 'action' => 'register', 'price' => 999]])],
        ]);
        $db->table('domains')->insert([
            ['user_id' => 1, 'domain_name' => 'example.in', 'status' => 'active', 'expiry_date' => now()->addDays(10)],
            ['user_id' => 1, 'domain_name' => 'gone.com', 'status' => 'expired', 'expiry_date' => now()->subDays(10)],
        ]);
        $db->table('whm_servers')->insert(['id' => 1, 'name' => 'Salute WHM 1', 'host' => 'whm1.salute.test', 'server_ip' => '10.0.0.9', 'max_accounts' => 100, 'status' => 'active', 'is_default' => true]);
        $db->table('hosting_accounts')->insert([
            ['user_id' => 1, 'domain_name' => 'shop.co.in', 'plan_name' => 'Starter', 'server_id' => 1, 'status' => 'active'],
            ['user_id' => 1, 'domain_name' => 'b.com', 'plan_name' => 'Starter', 'server_id' => 1, 'status' => 'suspended'],
        ]);
        $db->table('hermes_instances')->insert(['user_id' => 1, 'instance_id' => 'HRM-1', 'region' => 'in', 'status' => 'active']);
    }

    public function test_administrators_read_salutehost_sales_domains_hosting_vps_and_whm(): void
    {
        $this->fakeSaluteHost();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.salutehost'))->assertOk()
            ->assertSee('SaluteHost reports')->assertSee('Switch dashboard', false)
            ->assertSee('₹3,497.00', false)              // paid order only, the pending one is left out
            ->assertSee('Domain registrations')->assertSee('.co.in')->assertSee('.in')
            ->assertSee('Salute WHM 1')->assertSee('2 of 100')
            ->assertSee('example.in')                    // expiring in 30 days
            ->assertSee('Hermes Pro')->assertSee('pay_SALUTE1')->assertSee('buyer@salute.test')
            ->assertSee('Open tickets')->assertDontSee('Held in client wallets') // wallet / tickets tables missing: page still works
            ->assertDontSee('unpaid.com');

        $lines = \App\Services\SaluteHost\SaluteHostReport::lines(DB::connection('salutehost')->table('orders')->value('items'));
        $this->assertEqualsCanonicalizing(['domain_register', 'domain_renew', 'hosting_new', 'domain_register', 'vps_new'], array_column($lines, 'kind'));
        $this->assertSame(1199.0, collect($lines)->firstWhere('kind', 'hosting_new')['amount']);

        // Earlier period: nothing sold then.
        $this->get(route('admin.salutehost', ['period' => 'custom', 'from' => now()->subYears(2)->format('Y-m-d'), 'to' => now()->subYears(2)->addDay()->format('Y-m-d')]))
            ->assertOk()->assertSee('No paid orders in this period');
    }

    public function test_only_administrators_see_it_and_the_password_is_write_only(): void
    {
        $billing = User::factory()->create(['role' => 'billing']);
        $this->actingAs($billing)->get(route('admin.salutehost'))->assertForbidden();
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('SaluteHost');

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.salutehost'))->assertOk()->assertSee('How to make a read-only login');

        $this->put(route('admin.salutehost.connection'), ['salutehost_db_host' => 'localhost', 'salutehost_db_port' => 3306, 'salutehost_db_database' => 'bad name;', 'salutehost_db_username' => 'u', 'salutehost_db_password' => 'x'])
            ->assertSessionHasErrors('salutehost_db_database', null, 'connection');

        $this->put(route('admin.salutehost.connection'), ['salutehost_db_host' => '127.0.0.1', 'salutehost_db_port' => 1, 'salutehost_db_database' => 'salute_db', 'salutehost_db_username' => 'salute_report', 'salutehost_db_password' => 'Sup3rSecretPw'])
            ->assertRedirect(route('admin.salutehost'));
        $this->assertNotSame('Sup3rSecretPw', SiteSetting::find(SaluteHostSource::PASSWORD)->value);
        $this->assertStringNotContainsString('Sup3rSecretPw', (string) session('error').session('status'));
        $this->assertStringNotContainsString('Sup3rSecretPw', \App\Models\AuditLog::query()->get()->toJson());
        $this->get(route('admin.salutehost'))->assertOk()->assertDontSee('Sup3rSecretPw')->assertSee('salute_report')->assertSee('did not answer');

        $this->delete(route('admin.salutehost.forget'))->assertRedirect();
        $this->assertNull(SiteSetting::find(SaluteHostSource::PASSWORD));
    }
}
