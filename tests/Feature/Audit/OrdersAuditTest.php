<?php

namespace Tests\Feature\Audit;

use App\Models\{AuditLog, Domain, HostingPlan, Invoice, Order, Registrar, Server, Service, User, VpsNode, SiteSetting};
use App\Services\Billing\BillingService;
use App\Services\Notify\OrderAlerts;
use App\Services\Orders\OrderManager;
use App\Services\Pricing\PricingService;
use App\Services\Provisioning\{Provisioner, PaidSetups};
use App\Services\Servers\{ServerShell, ServerShellFactory, ServerTools};
use App\Services\Virtualization\VpsManager;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{Http, Mail, Queue, Event};
use Tests\Feature\Billing\BillingTestCase;

class OrdersAuditTest extends BillingTestCase
{
    private User $client;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        Mail::fake();
        $this->client = User::factory()->billedIn()->create();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
    }

    private function fakeOk(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]), 'rdap.org/*' => Http::response('', 404), '*' => Http::response(['metadata' => ['result' => 1]])]);
    }

    private function order(): Invoice
    {
        return app(BillingService::class)->placeOrder($this->client, [['id' => 'a', 'type' => 'plan', 'slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'monthly', 'title' => 'Hosting', 'detail' => '1 month', 'amount' => 100, 'price' => 100, 'renewal' => 100, 'setup' => 0]], 'INR', [], ['a' => 'site.in']);
    }

    private function pay(Invoice $i): void
    {
        app(BillingService::class)->markPaid($i, 'manual', 'UTR-'.$i->id, (float) $i->total, 'INR');
    }

    private function automatic(array $s = []): Server
    {
        $server = Server::create($s + ['name' => 'S1', 'module' => 'cpanel', 'hostname' => 'web1.example.net', 'username' => 'root', 'credentials' => 'X', 'is_active' => true]);
        HostingPlan::where('slug', 'shared-plus')->first()->update(['server_module' => 'cpanel', 'server_package' => 'pkg', 'server_id' => $server->id]);
        app(PricingService::class)->flush();

        return $server;
    }

    private function live(array $a = []): Service
    {
        return Service::create($a + ['user_id' => $this->client->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'monthly', 'domain' => 'live.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 100, 'activated_at' => now()->subMonth(), 'next_due_at' => now()->addDays(20)]);
    }

    /** An unpaid order closed after 14 days, set back to pending, dies again at the next morning run. */
    public function test_set_back_to_pending_survives_next_run(): void
    {
        $this->fakeOk();
        $this->order();
        $this->travel(22)->days();
        $this->artisan('billing:process-overdue');
        $this->assertSame('cancelled', Order::sole()->status);
        app(OrderManager::class)->setPending(Order::sole());
        $this->assertSame('pending', Order::sole()->status);
        $this->travel(1)->days();
        $this->artisan('billing:process-overdue');
        $this->assertSame('pending', Order::sole()->status, 'cancelled again the next morning');
    }

    public function test_paid_alert_for_automatic_plan_says_paid(): void
    {
        config(['notify.telegram.token' => '123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsawQ', 'notify.telegram.chat_ids' => '-100123', 'notify.sales_emails' => 's@example.com']);
        $this->fakeOk();
        $this->automatic();
        Queue::fake(); // like production: the alert runs later, from the queue cron
        $invoice = $this->order();
        $this->pay($invoice);
        app(Provisioner::class)->create(Service::sole()); // ProvisionRightAfterPayment, same request
        $this->assertSame('active', Order::sole()->status);
        app(OrderAlerts::class)->placed(Order::sole());
        app(OrderAlerts::class)->paid($invoice->fresh());
        $texts = collect(Http::recorded())->map(fn ($p) => $p[0])->filter(fn ($r) => str_contains($r->url(), 'telegram'))->map(fn ($r) => $r['text'])->implode("\n====\n");
        $this->assertStringNotContainsString('Not paid yet', $texts);
    }

    public function test_duplicate_domain_in_staff_order(): void
    {
        $this->fakeOk();
        $this->post(route('admin.orders.store'), ['user_id' => $this->client->id, 'payment' => 'invoice', 'products' => [
            ['slug' => 'shared-plus', 'cycle' => 'monthly', 'domain' => 'twice.in'], ['slug' => 'shared-plus', 'cycle' => 'monthly', 'domain' => 'twice.in']]]);
        $this->assertSame(0, Service::where('domain', 'twice.in')->count());
    }

    public function test_staff_renew_uses_recurring_amount(): void
    {
        $d = Domain::create(['user_id' => $this->client->id, 'name' => 'old.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 555, 'registered_at' => now()->subYear(), 'expires_at' => now()->addDays(20)]);
        $this->fakeOk();
        $this->post(route('admin.orders.store'), ['user_id' => $this->client->id, 'domains' => [['action' => 'renew', 'domain_id' => $d->id, 'years' => 1]], 'payment' => 'invoice'])->assertSessionHasNoErrors();
        $this->assertEquals(555.0, (float) Invoice::latest('id')->first()->items()->first()->amount);
    }

    public function test_cpanel_password_not_in_error(): void
    {
        Http::allowStrayRequests();
        $this->automatic(['hostname' => '127.0.0.1', 'port' => 9]);
        $s = $this->live(['status' => 'pending', 'activated_at' => null]);
        app(Provisioner::class)->create($s);
        $e = $s->fresh()->provisioning_error;
        $this->assertStringNotContainsString('password=', $e);
    }

    public function test_virtualizor_key_not_in_error(): void
    {
        Http::allowStrayRequests();
        $n = VpsNode::create(['name' => 'N', 'driver' => 'virtualizor', 'hostname' => '127.0.0.1', 'port' => 9, 'credentials' => ['api_key' => 'KEY-SECRET', 'api_pass' => 'PASS-SECRET'], 'verify_tls' => true, 'location' => 'India', 'is_active' => true, 'os_templates' => []]);
        $s = $this->live(['group' => 'vps', 'vps_node_id' => $n->id, 'vm_id' => '55']);
        app(Provisioner::class)->suspend($s, 'x');
        $this->assertStringNotContainsString('PASS-SECRET', $s->fresh()->provisioning_error);
    }

    public function test_unpaid_reason_lifts_on_payment(): void
    {
        $this->fakeOk();
        $out = [];
        foreach (['Overdue invoice', 'Payment pending', ''] as $i => $reason) {
            $s = $this->live(['domain' => "s$i.in"]);
            $this->post(route('admin.services.action', $s), ['action' => 'suspend', 'reason' => $reason]);
            $this->pay(app(BillingService::class)->renewService($s->fresh()));
            $out[$reason] = $s->fresh()->status.' / '.$s->fresh()->suspension_reason;
        }
        $this->assertStringStartsWith('active', $out['Payment pending']);
    }

    public function test_paid_upgrade_of_a_manual_plan_tells_someone(): void
    {
        config(['notify.telegram.token' => '123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsawQ', 'notify.telegram.chat_ids' => '-100123', 'notify.sales_emails' => 's@example.com']);
        $this->fakeOk();
        $s = $this->live(['plan_slug' => 'vps-dev-in-launch', 'group' => 'vps', 'ip_address' => '203.0.113.9', 'username' => 'root', 'password' => 'abc']);
        $s->update(['recurring_amount' => app(PricingService::class)->quote('vps-dev-in-launch', 'monthly', 'INR')['renewal']]);
        $to = array_key_first(app(BillingService::class)->upgradeOptions($s));
        $this->assertNotNull($to);
        $this->pay(app(BillingService::class)->upgradeService($s, $to));
        $this->assertSame($to, $s->fresh()->plan_slug);
        $this->assertStringContainsString('The client paid for a plan change', $s->fresh()->provisioning_error);
        $this->assertGreaterThan(0, collect(Http::recorded())->count(), 'nobody told');
    }

    public function test_vm_timeout_then_retry_builds_second(): void
    {
        $adds = 0;
        Http::fake(function ($r) use (&$adds) {
            if (str_contains($r->url(), 'act=addvs')) {
                $adds++;
                if ($adds === 1) {
                    throw new ConnectionException('cURL error 28: Operation timed out');
                }

                return Http::response(['done' => 1, 'vs_info' => ['vpsid' => '101', 'ips' => ['203.0.113.7']]]);
            }

            return Http::response([]);
        });
        HostingPlan::where('slug', 'vps-dev-in-launch')->update(['server_module' => 'vps', 'server_package' => '7']);
        VpsNode::create(['name' => 'N', 'driver' => 'virtualizor', 'hostname' => 'v.example.net', 'credentials' => ['api_key' => 'K', 'api_pass' => 'P'], 'verify_tls' => true, 'location' => 'India', 'is_active' => true, 'os_templates' => ['ubuntu-24.04' => '1']]);
        $s = $this->live(['plan_slug' => 'vps-dev-in-launch', 'group' => 'vps', 'status' => 'pending']);
        app(Provisioner::class)->create($s);
        app(Provisioner::class)->create($s->fresh());
        $this->assertSame(1, $adds);
    }

    public function test_terminal_cd_and_command(): void
    {
        $ran = new \ArrayObject;
        $this->app->instance(ServerShellFactory::class, new class($ran) extends ServerShellFactory {
            public function __construct(private $ran) {}
            public function make(Service $service, ?string $password = null): ServerShell
            {
                return new class($this->ran) implements ServerShell {
                    public function __construct(private $ran) {}
                    public function run(string $script, int $timeout = 30, bool $sudo = false): array { $this->ran[] = $script; return [1, '', false]; }
                };
            }
        });
        app(ServerTools::class)->terminal($this->live(['group' => 'vps']), 'cd /var/www && ls', '~');
        $this->assertStringNotContainsString("cd '/var/www && ls'", $ran[0]);
    }

    public function test_accept_twice_buys_hand_bought_email_again(): void
    {
        SiteSetting::query()->count();
        $bought = 0;
        Http::fake(function ($r) use (&$bought) {
            if (str_contains($r->url(), 'balance')) {
                return Http::response(['availablebalance' => '90000', 'sellingcurrencysymbol' => 'INR']);
            }
            if (preg_match('#customers/#', $r->url())) {
                return Http::response(['customerid' => '77']);
            }
            if ($r->method() === 'POST' && ! str_contains($r->url(), 'telegram')) {
                $bought++;

                return Http::response(['entityid' => '900', 'status' => 'Success']);
            }

            return Http::response(['x' => 1]);
        });
        $plan = HostingPlan::where('group', 'email')->first();
        $plan->update(['server_module' => 'titan', 'server_package' => '1762']);
        app(PricingService::class)->flush();
        $this->instance(\App\Services\Email\ResellerClubSettings::class, \Mockery::mock(\App\Services\Email\ResellerClubSettings::class)->shouldReceive('configured')->andReturn(true)->shouldReceive('automatic')->andReturn(true)
            ->shouldReceive('minBalance')->andReturn(100.0)->shouldReceive('resellerId')->andReturn('1')->shouldReceive('apiKey')->andReturn('k')->shouldReceive('sandbox')->andReturn(true)->shouldReceive('customerId')->andReturn('77')->getMock());
        $order = Order::create(['user_id' => $this->client->id, 'number' => 'T1', 'currency' => 'INR', 'status' => 'active', 'total' => 118, 'accepted_at' => now()]);
        $s = $this->live(['order_id' => $order->id, 'plan_slug' => $plan->slug, 'group' => 'email', 'domain' => 'mail.in', 'username' => 'admin@mail.in', 'password' => 'byhand']);
        $inv = Invoice::create(['user_id' => $this->client->id, 'order_id' => $order->id, 'status' => 'paid', 'type' => 'tax', 'currency' => 'INR', 'tax_type' => 'intra', 'tax_rate' => 18, 'subtotal' => 100, 'cgst' => 9, 'sgst' => 9, 'igst' => 0, 'total' => 118, 'billing' => [], 'due_at' => now()]);
        $inv->items()->create(['kind' => 'new_service', 'service_id' => $s->id, 'description' => 'x', 'amount' => 100, 'meta' => []]);
        $this->post(route('admin.orders.bulk'), ['bulk_action' => 'accept', 'ids' => [$order->id]]);
        $this->assertSame(0, $bought);
    }

    public function test_domain_is_not_expired_on_its_last_day(): void
    {
        $this->fakeOk();
        $this->travelTo('2027-02-10 01:10:00'); // 06:40 IST
        $d = Domain::create(['user_id' => $this->client->id, 'name' => 'last.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 555, 'expires_at' => '2027-02-10']);
        $this->artisan('billing:process-overdue');
        $this->assertSame('active', $d->fresh()->status);
    }

    public function test_paid_meanwhile_is_not_cancelled(): void
    {
        $this->fakeOk();
        $a = $this->order();
        $b = app(BillingService::class)->placeOrder($this->client, [['id' => 'a', 'type' => 'plan', 'slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'monthly', 'title' => 'Hosting', 'detail' => '1 month', 'amount' => 100, 'price' => 100, 'renewal' => 100, 'setup' => 0]], 'INR', [], ['a' => 'site2.in']);
        $this->travel(25)->days();
        $done = false;
        Invoice::updated(function (Invoice $i) use ($a, $b, &$done) { // the client pays B while A is being handled
            if ($i->id === $a->id && $i->status === 'cancelled' && ! $done) { $done = true; $this->pay($b); }
        });
        $this->artisan('billing:process-overdue');
        $this->assertTrue($done);
        $this->assertSame('paid', $b->fresh()->status);
    }

    public function test_cancel_during_setup(): void
    {
        $this->automatic();
        $inv = null;
        Http::fake(function ($r) {
            if (str_contains($r->url(), 'createacct')) {
                app(OrderManager::class)->cancel(Order::sole()); // staff press Cancel while WHM works
            }

            return Http::response(['metadata' => ['result' => 1]]);
        });
        Queue::fake();
        $inv = $this->order();
        $this->pay($inv);
        app(Provisioner::class)->create(Service::sole());
        $this->assertSame(['cancelled', 'cancelled'], [Order::sole()->status, Service::sole()->status]);
    }
}
