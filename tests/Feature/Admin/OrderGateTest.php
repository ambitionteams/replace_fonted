<?php

namespace Tests\Feature\Admin;

use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Billing\BillingTestCase;

/** Owner 2026-12-30, like WHMCS: paid, then accepted, then active. Only automatic plans skip the Accept click; domains never do. */
class OrderGateTest extends BillingTestCase
{
    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        Mail::fake();
        Http::fake(['rdap.org/*' => Http::response('', 404), '*' => Http::response(['metadata' => ['result' => 1]])]); // the names ordered here are free
        $this->client = User::factory()->billedIn()->create();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function order(bool $hosting = true, ?string $domain = null): Invoice
    {
        $lines = [];
        if ($hosting) {
            $lines[] = ['id' => 'a', 'type' => 'plan', 'slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'monthly', 'title' => 'Hosting', 'detail' => '1 month', 'amount' => 100, 'price' => 100, 'renewal' => 100, 'setup' => 0];
        }
        if ($domain) {
            $lines[] = ['id' => 'b', 'type' => 'domain', 'domain' => $domain, 'tld' => 'in', 'action' => 'register', 'years' => 1, 'amount' => 700, 'renewal' => 700];
        }

        return app(BillingService::class)->placeOrder($this->client, $lines, 'INR', [], ['a' => 'site.in']);
    }

    private function pay(Invoice $invoice): void
    {
        app(BillingService::class)->markPaid($invoice, 'manual', 'UTR-'.$invoice->id, (float) $invoice->total, 'INR');
    }

    private function automatic(): Server
    {
        $server = Server::create(['name' => 'S1', 'module' => 'cpanel', 'hostname' => 'web1.example.net', 'username' => 'root', 'credentials' => 'X', 'is_active' => true]);
        HostingPlan::where('slug', 'shared-plus')->first()->update(['server_module' => 'cpanel', 'server_package' => 'pkg', 'server_id' => $server->id]);
        app(PricingService::class)->flush();

        return $server;
    }

    private function details(Service $service, array $change)
    {
        return $this->put(route('admin.services.details', $service), $change + ['plan_slug' => $service->plan_slug, 'domain' => $service->domain, 'status' => $service->status]);
    }

    public function test_a_manual_plan_waits_for_payment_then_for_accept(): void
    {
        $invoice = $this->order();
        [$order, $service] = [Order::sole(), Service::sole()];
        $this->details($service, ['status' => 'active'])->assertSessionHasErrors('status', null, 'details');
        $this->get(route('admin.services.show', $service))->assertOk()->assertSee('Please accept the order first')->assertSee('is not paid yet')->assertSee(route('admin.orders.show', $order))->assertSee('Open order '.$order->number);
        $this->post(route('admin.orders.status', $order), ['action' => 'accept'])->assertSessionHas('error');

        $this->pay($invoice);
        $this->assertSame(['pending', 'paid'], [$service->fresh()->status, $order->fresh()->status]); // manual: nothing by itself
        $this->details($service->fresh(), ['status' => 'active'])->assertSessionHasErrors('status', null, 'details');

        $this->post(route('admin.orders.status', $order), ['action' => 'accept'])->assertSessionHas('status');
        $this->assertSame(['pending', 'active'], [$service->fresh()->status, $order->fresh()->status]);
        $this->details($service->fresh(), ['status' => 'active', 'username' => 'site'])->assertSessionHasNoErrors();
        $this->assertSame('active', $service->fresh()->status);
        $this->assertNotNull($service->fresh()->next_due_at);
    }

    public function test_no_way_around_the_order(): void
    {
        $server = $this->automatic();
        $this->order(domain: 'site.in');
        [$order, $service, $domain] = [Order::sole(), Service::sole(), Domain::sole()];
        Http::fake();
        // Unpaid: create account, bulk, suspended first and then active, a typed server followed by cancel and back to pending.
        $this->post(route('admin.services.action', $service), ['action' => 'provision'])->assertSessionHas('error');
        $this->post(route('admin.services.bulk'), ['bulk_action' => 'provision', 'ids' => [$service->id]]);
        $this->assertFalse(app(\App\Services\Provisioning\Provisioner::class)->create($service->fresh()));
        $this->details($service->fresh(), ['status' => 'suspended', 'server_id' => $server->id, 'username' => 'site']);
        $this->details($service->fresh(), ['status' => 'active'])->assertSessionHasErrors('status', null, 'details');
        $this->post(route('admin.services.action', $service), ['action' => 'unsuspend']);
        $this->assertNotSame('active', $service->fresh()->status);
        $this->details($service->fresh(), ['status' => 'pending', 'server_id' => $server->id, 'username' => 'site']);
        $this->post(route('admin.orders.status', $order), ['action' => 'cancel']);
        $this->details($service->fresh(), ['status' => 'active'])->assertSessionHasErrors('status', null, 'details');
        $this->post(route('admin.orders.status', $order), ['action' => 'pending']);
        $this->assertSame(['pending', 'pending'], [$service->fresh()->status, $domain->fresh()->status]);

        // The domain: page, bulk, the edit form, and code that forgets to ask.
        $form = ['name' => 'site.in', 'status' => 'active', 'recurring_amount' => 700, 'registered_at' => '2026-12-01'];
        $this->post(route('admin.domains.action', $domain), ['action' => 'mark_active', 'expires_at' => '2027-12-30'])->assertSessionHas('error');
        $this->post(route('admin.domains.bulk'), ['bulk_action' => 'mark_active', 'ids' => [$domain->id]]);
        $this->put(route('admin.domains.update', $domain), $form)->assertSessionHas('error');
        $this->assertSame('pending', $domain->fresh()->status);
        $this->get(route('admin.domains.show', $domain))->assertOk()->assertSee('Open order '.$order->number);
        try {
            $domain->fresh()->update(['status' => 'active']);
            $this->fail('The model let it through.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('accept the order first', $e->getMessage());
        }
        $this->assertSame([], Http::recorded(fn ($r) => ! str_contains($r->url(), 'rdap.org'))->map(fn ($r) => $r[0]->url())->values()->all());
    }

    public function test_an_automatic_plan_is_accepted_by_itself_once_paid_but_never_with_a_domain(): void
    {
        $this->automatic();
        $first = $this->order();
        $this->pay($first);
        $this->assertSame(['active', 'active'], [Service::sole()->status, Order::sole()->status]);

        $second = $this->order(domain: 'other.in');
        $order = Order::latest('id')->first();
        $this->pay($second);
        $this->assertSame(['active', 'paid'], [$order->services()->sole()->status, $order->fresh()->status]);
        $domain = $order->domains()->sole();
        $this->post(route('admin.domains.action', $domain), ['action' => 'mark_active', 'expires_at' => '2027-12-30'])->assertSessionHas('error');
        $this->post(route('admin.orders.status', $order), ['action' => 'accept'])->assertSessionHas('status');
        $this->post(route('admin.domains.action', $domain), ['action' => 'mark_active', 'expires_at' => '2027-12-30'])->assertSessionHas('status');
        $this->assertSame(['active', 'active'], [$domain->fresh()->status, $order->fresh()->status]);
    }

    /** QA 2026-12-30: the time limit of the set-up after a payment is for one web request; here it would end the whole test run. */
    public function test_the_set_up_after_a_payment_leaves_the_time_limit_of_a_test_run_alone(): void
    {
        $this->automatic();
        Http::fake(['*' => Http::response(['metadata' => ['result' => 1], 'data' => []])]);
        $invoice = $this->order();
        Queue::fake(); // only the listener in the paying request
        $before = ini_get('max_execution_time');
        $this->pay($invoice);
        $this->app->terminate();
        $this->assertNotSame('pending', Service::sole()->status); // it did run
        $this->assertSame($before, ini_get('max_execution_time'));
    }

    /** A small refund before Accept: the order counted as paid, was accepted, and nothing in it was set up (found 2026-12-31). */
    public function test_a_partly_refunded_order_is_still_set_up_when_it_is_accepted(): void
    {
        $invoice = $this->order();
        $this->pay($invoice);
        app(\App\Services\Billing\RefundService::class)->issue($invoice->fresh(), auth()->user(), 1.0, 'manual', 'Goodwill', 'RF-1');
        $this->assertSame(['partially_refunded', 'pending'], [$invoice->fresh()->status, Service::sole()->status]);
        $this->automatic();

        $order = Order::sole();
        $this->post(route('admin.orders.status', $order), ['action' => 'accept'])->assertSessionHas('status');
        $this->assertSame(['active', 'active'], [$order->fresh()->status, Service::sole()->status]);

        $this->post(route('admin.orders.status', $order), ['action' => 'cancel', 'server' => 'keep']);
        $this->post(route('admin.orders.status', $order), ['action' => 'pending']);
        $this->assertSame('paid', $order->fresh()->status); // set back: it is a paid order, not an unpaid one
    }
}
