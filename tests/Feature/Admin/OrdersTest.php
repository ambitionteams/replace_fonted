<?php

namespace Tests\Feature\Admin;

use App\Mail\OrderConfirmation;
use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\Server;
use App\Models\Service;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\Billing\WalletService;
use App\Services\Pricing\PricingService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

/** WHMCS-style Orders module: list, detail, accept / cancel / fraud / delete, staff "Add new order", first payment vs recurring. */
class OrdersTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        Mail::fake();
        Http::fake(['rdap.org/*' => Http::response('', 404)]); // the names ordered here are free
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function member(string $slug): User
    {
        $role = StaffRole::where('slug', $slug)->firstOrFail();

        return User::factory()->create(['role' => $role->legacyRole(), 'staff_role_id' => $role->id]);
    }

    private function pricing(): PricingService
    {
        return app(PricingService::class);
    }

    /** A client order through the real checkout (test gateway), optionally paid. */
    private function checkoutOrder(User $client, bool $pay = false, string $domain = 'myshop.in'): Order
    {
        $this->withPlanInCart($client);
        $this->post(route('cart.add'), ['type' => 'domain', 'domain' => $domain, 'action' => 'register']);
        $planLine = collect(session('cart.items'))->search(fn ($item) => ($item['type'] ?? null) === 'plan');
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$planLine => $domain]])->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->first();
        if ($pay) {
            $this->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);
        }
        auth()->logout();

        return $invoice->order->fresh();
    }

    private function whm(): Server
    {
        HostingPlan::where('slug', 'shared-plus')->update(['server_module' => 'cpanel', 'server_package' => 'ah_business']);

        return Server::create([
            'name' => 'Mumbai 1', 'module' => 'cpanel', 'hostname' => 'web1.example.net', 'username' => 'root',
            'auth_type' => 'token', 'credentials' => 'WHMTOKEN123', 'is_active' => true,
        ]);
    }

    public function test_checkout_stores_ip_and_first_payment_vs_recurring(): void
    {
        $client = User::factory()->billedIn()->create();
        $order = $this->checkoutOrder($client);
        $quote = $this->pricing()->quote('shared-plus', 'annually', 'INR');

        $this->assertSame('127.0.0.1', $order->ip_address);
        $service = Service::first();
        $this->assertEquals($quote['price'] + $quote['setup'], (float) $service->first_payment_amount);
        $this->assertEquals($quote['renewal'], (float) $service->recurring_amount);
        $domain = Domain::first();
        $this->assertEquals(0, (float) $domain->first_payment_amount); // the free .in of the yearly plan (FreeDomainTest)
        $this->assertEquals($this->pricing()->tldPrice('in', 'renew', 'INR'), (float) $domain->recurring_amount);

        // Shown on the client's service and domain pages and in admin.
        $this->actingAs($client)->get(route('dashboard.services.show', $service))->assertOk()
            ->assertSee('First payment amount')->assertSee('Recurring amount')->assertSee('Registration date');
        $this->actingAs($client)->get(route('dashboard.domains.show', $domain))->assertOk()->assertSee('First payment amount');
        $this->actingAs($this->admin())->get(route('admin.services.show', $service))->assertOk()
            ->assertSee('First payment amount')->assertSee('Save billing');
        $this->get(route('admin.clients.show', $client))->assertOk()->assertSee('First payment');
    }

    public function test_list_filters_and_search(): void
    {
        $alice = User::factory()->billedIn()->create(['name' => 'Alice Rao', 'email' => 'alice@example.in']);
        $bob = User::factory()->billedIn()->create(['name' => 'Bob Shah', 'email' => 'bob@example.in']);
        $a = $this->checkoutOrder($alice, false, 'alicesite.in');
        $b = $this->checkoutOrder($bob, false, 'bobsite.in');
        $a->update(['number' => 'AH-7001']);
        $b->update(['number' => 'AH-7002', 'status' => 'fraud']);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.orders'))->assertOk()->assertSee($a->number)->assertSee($b->number);
        $this->get(route('admin.orders', ['status' => 'pending']))->assertSee($a->number)->assertDontSee($b->number);
        $this->get(route('admin.orders', ['status' => 'fraud']))->assertSee($b->number)->assertDontSee($a->number);
        $this->get(route('admin.orders', ['q' => 'bob@example']))->assertSee($b->number)->assertDontSee($a->number);
        $this->get(route('admin.orders', ['q' => 'alicesite']))->assertSee($a->number)->assertDontSee($b->number);
        $this->get(route('admin.orders', ['q' => $a->number]))->assertSee($a->number)->assertDontSee($b->number);

        // Pending badge in the sidebar.
        $this->get(route('admin.dashboard'))->assertOk()->assertSee(route('admin.orders'), false);
    }

    public function test_detail_shows_client_ip_items_invoices_and_alerts(): void
    {
        $client = User::factory()->billedIn()->create(['name' => 'Detail Client']);
        $order = $this->checkoutOrder($client, true);

        $this->actingAs($this->member('sales'))->get(route('admin.orders.show', $order))->assertOk()
            ->assertSee('Detail Client')->assertSee('127.0.0.1')->assertSee('myshop.in')
            ->assertSee('First payment')->assertSee('Invoices and payments')->assertSee('Team alerts')->assertSee('Audit trail')
            ->assertDontSee('Cancel order'); // sales accepts, never cancels
    }

    public function test_accept_provisions_paid_items_and_respects_manual_domains(): void
    {
        $this->whm();
        Http::fake([
            'web1.example.net:2087/json-api/createacct*' => Http::sequence()
                ->push(['metadata' => ['result' => 0, 'reason' => 'Temporary failure']])
                ->push(['metadata' => ['result' => 1, 'reason' => 'OK'], 'data' => []]),
            '*' => Http::response('', 404),
        ]);
        $client = User::factory()->billedIn()->create();
        $order = $this->checkoutOrder($client, true);
        $service = Service::first();
        $this->assertSame('pending', $service->fresh()->status); // the automatic attempt failed
        $this->assertSame('paid', $order->fresh()->status);

        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.orders.status', $order), ['action' => 'accept'])->assertSessionHas('status');

        $order->refresh();
        $this->assertSame('active', $order->status);
        $this->assertSame($admin->id, $order->accepted_by_id);
        $this->assertSame('active', $service->fresh()->status);
        $this->assertNotNull($service->fresh()->server_id);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'createacct'));
        // Domains stay with the domain team (no auto-purchase on .in).
        $this->assertSame('pending', Domain::first()->status);
        $this->assertSame('register', Domain::first()->pending_action);
        $this->assertTrue(AuditLog::where('action', 'order.accepted')->where('subject_id', $order->id)->exists());
    }

    public function test_an_unpaid_order_cannot_be_accepted(): void
    {
        $order = $this->checkoutOrder(User::factory()->billedIn()->create());
        $this->actingAs($this->admin())->get(route('admin.orders.show', $order))->assertOk()->assertSee('Record payment and accept')->assertSee('Open unpaid invoice');
        $this->post(route('admin.orders.status', $order), ['action' => 'accept'])->assertSessionHas('error');
        $this->post(route('admin.orders.bulk'), ['bulk_action' => 'accept', 'ids' => [$order->id]]);
        $this->assertSame(['pending', null], [$order->fresh()->status, $order->fresh()->accepted_at]);
    }

    public function test_cancel_cancels_unpaid_invoice_and_items_then_delete(): void
    {
        $client = User::factory()->billedIn()->create();
        $order = $this->checkoutOrder($client);
        $invoice = $order->invoices()->first();
        $admin = $this->admin();

        // Delete is refused while the order is pending.
        $this->actingAs($admin)->delete(route('admin.orders.destroy', $order))->assertSessionHas('error');
        $this->assertNotNull($order->fresh());

        $this->post(route('admin.orders.status', $order), ['action' => 'cancel'])->assertSessionHas('status');
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('cancelled', $invoice->fresh()->status);
        $this->assertSame('cancelled', Service::first()->status);
        $this->assertSame('cancelled', Domain::first()->status);
        $this->assertNull(Domain::first()->pending_action);

        // Back to pending restores the never-paid invoice and the items.
        $this->post(route('admin.orders.status', $order), ['action' => 'pending']);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame('unpaid', $invoice->fresh()->status);
        $this->assertSame('pending', Service::first()->status);

        $this->post(route('admin.orders.status', $order), ['action' => 'fraud']);
        $this->assertSame('fraud', $order->fresh()->status);
        $this->assertTrue(AuditLog::where('action', 'order.fraud')->exists());

        $this->delete(route('admin.orders.destroy', $order))->assertRedirect(route('admin.orders'));
        $this->assertNull(Order::find($order->id));
        $this->assertNull(Invoice::find($invoice->id));
        $this->assertSame(0, Service::count());
        $this->assertTrue(AuditLog::where('action', 'order.deleted')->exists());
    }

    public function test_paid_invoice_survives_delete_and_payment_keeps_accepted_status(): void
    {
        $client = User::factory()->billedIn()->create();
        $order = $this->checkoutOrder($client, true);
        $invoice = $order->invoices()->first();
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.orders.status', $order), ['action' => 'cancel']);
        $this->delete(route('admin.orders.destroy', $order));

        $this->assertNull(Order::find($order->id));
        $this->assertSame('paid', $invoice->fresh()->status); // tax record kept
    }

    public function test_admin_creates_an_order_for_an_indian_client_with_gst(): void
    {
        $client = User::factory()->billedIn('29')->create(); // Karnataka: IGST
        $admin = $this->admin();
        $quote = $this->pricing()->quote('shared-plus', 'annually', 'INR');
        $domainPrice = 2 * $this->pricing()->tldPrice('co.in', 'register', 'INR'); // 2 years at the first-year price

        $this->actingAs($admin)->get(route('admin.orders.create', ['find' => $client->email]))->assertOk()->assertSee($client->name);
        $this->get(route('admin.orders.create', ['client' => $client->id]))->assertOk()->assertSee('Place order');

        $this->post(route('admin.orders.store'), [
            'user_id' => $client->id,
            'products' => [['slug' => 'shared-plus', 'cycle' => 'annually', 'domain' => 'clientshop.co.in']],
            'domains' => [['action' => 'register', 'name' => 'clientshop.co.in', 'years' => 2]],
            'payment' => 'invoice', 'send_email' => '1', 'run_automation' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $invoice = Invoice::latest('id')->first();
        $order = $invoice->order;
        $subtotal = round($quote['price'] + $quote['setup'] + $domainPrice, 2);
        $this->assertEquals($subtotal, (float) $invoice->subtotal);
        $this->assertEquals(round($subtotal * 0.18, 2), (float) $invoice->igst);
        $this->assertEquals(round($subtotal * 1.18, 2), (float) $invoice->total);
        $this->assertSame('INR', $invoice->currency);
        $this->assertSame($admin->id, $order->placed_by_id);
        $this->assertSame('pending', $order->status); // unpaid: nothing to accept yet
        $this->assertSame('clientshop.co.in', Service::first()->domain);
        $this->assertSame(2, (int) $invoice->items()->where('kind', 'new_domain')->first()->meta['years']);
        $this->assertTrue(AuditLog::where('action', 'order.created_by_staff')->where('subject_id', $order->id)->exists());
        Mail::assertQueued(OrderConfirmation::class, fn ($m) => $m->hasTo($client->email));

        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('by staff: '.$admin->name);
    }

    public function test_foreign_client_is_billed_in_usd_and_promo_applies(): void
    {
        $client = User::factory()->billedAbroad()->create();
        PromoCode::create(['code' => 'save10', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
        $quote = $this->pricing()->quote('shared-plus', 'annually', 'USD');

        $this->actingAs($this->admin())->post(route('admin.orders.store'), [
            'user_id' => $client->id,
            'products' => [['slug' => 'shared-plus', 'cycle' => 'annually', 'domain' => 'clientsite.in']],
            'promo_code' => 'SAVE10', 'payment' => 'invoice',
        ])->assertSessionHasNoErrors();

        $invoice = Invoice::latest('id')->first();
        $line = round($quote['price'] + $quote['setup'], 2);
        $discount = round($line * 0.10, 2);
        $this->assertSame('USD', $invoice->currency);
        $this->assertEquals(0, (float) $invoice->igst + (float) $invoice->cgst);
        $this->assertEquals(round($line - $discount, 2), (float) $invoice->total);
        $this->assertTrue($invoice->items()->where('kind', 'discount')->exists());
        $service = Service::first();
        $this->assertEquals(round($line - $discount, 2), (float) $service->first_payment_amount);
        $this->assertEquals($quote['renewal'], (float) $service->recurring_amount);
        $this->assertNotNull($invoice->order->promo_code_id);
    }

    public function test_price_override_is_applied_and_audited(): void
    {
        $client = User::factory()->billedIn()->create();
        $quote = $this->pricing()->quote('shared-plus', 'annually', 'INR');

        $this->actingAs($this->admin())->post(route('admin.orders.store'), [
            'user_id' => $client->id,
            'products' => [['slug' => 'shared-plus', 'cycle' => 'annually', 'domain' => 'clientsite.in', 'override' => '999']],
            'payment' => 'invoice',
        ])->assertSessionHasNoErrors();

        $invoice = Invoice::latest('id')->first();
        $this->assertEquals(999, (float) $invoice->subtotal);
        $this->assertEquals(round(999 * 1.18, 2), (float) $invoice->total);
        $this->assertEquals(999, (float) Service::first()->first_payment_amount);
        $this->assertEquals($quote['renewal'], (float) Service::first()->recurring_amount);
        $log = AuditLog::where('action', 'order.price_override')->firstOrFail();
        $this->assertEquals($quote['price'] + $quote['setup'], $log->meta['original']);
        $this->assertEquals(999, $log->meta['override']);
    }

    public function test_pay_from_wallet_and_run_automation(): void
    {
        $client = User::factory()->billedIn()->create();
        $admin = $this->admin();
        $quote = $this->pricing()->quote('shared-plus', 'annually', 'INR');
        app(WalletService::class)->topUp($client, $admin, 50000, 'INR', 'upi', 'UTR-ORDER-1');

        $this->actingAs($admin)->post(route('admin.orders.store'), [
            'user_id' => $client->id,
            'products' => [['slug' => 'shared-plus', 'cycle' => 'annually', 'domain' => 'walletshop.in']],
            'payment' => 'wallet', 'run_automation' => '1',
        ])->assertSessionHasNoErrors();

        $invoice = Invoice::latest('id')->first();
        $this->assertSame('paid', $invoice->status);
        $this->assertTrue($invoice->payments()->where('gateway', 'wallet')->where('status', 'captured')->exists());
        $this->assertEquals(round(50000 - (float) $invoice->total, 2), (float) $client->fresh()->wallet_balance);
        $this->assertSame('active', $invoice->order->fresh()->status); // accepted
        // The plan has no automatic set-up: hosting waits for its account, and staff are told what to do.
        $this->assertSame('pending', Service::first()->status);
        $this->assertEquals((float) $quote['price'] + (float) $quote['setup'], (float) $invoice->total); // wallet: no GST on top

        // Hosting without a primary domain is refused.
        $this->post(route('admin.orders.store'), [
            'user_id' => $client->id, 'products' => [['slug' => 'shared-plus', 'cycle' => 'annually']], 'payment' => 'invoice',
        ])->assertSessionHasErrors('products.0.domain');

        // Not enough in the wallet: refused before anything is created.
        $poor = User::factory()->billedIn()->create();
        $this->post(route('admin.orders.store'), [
            'user_id' => $poor->id, 'products' => [['slug' => 'shared-plus', 'cycle' => 'annually', 'domain' => 'clientsite.in']], 'payment' => 'wallet',
        ])->assertSessionHasErrors('payment');
        $this->assertSame(0, Order::where('user_id', $poor->id)->count());
    }

    public function test_mark_paid_needs_permission_and_transaction_id(): void
    {
        $client = User::factory()->billedIn()->create();
        $role = StaffRole::create(['slug' => 'order-desk', 'name' => 'Order desk', 'permissions' => ['orders.view', 'orders.manage', 'clients.view']]);
        $desk = User::factory()->create(['role' => 'staff', 'staff_role_id' => $role->id]);
        $line = ['user_id' => $client->id, 'products' => [['slug' => 'shared-plus', 'cycle' => 'annually', 'domain' => 'clientsite.in']]];

        $this->actingAs($desk)->post(route('admin.orders.store'), $line + ['payment' => 'paid', 'method' => 'bank', 'reference' => 'UTR1'])->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.orders.store'), $line + ['payment' => 'paid', 'method' => 'bank'])->assertSessionHasErrors('reference');
        $this->assertSame(0, Order::count());

        $this->post(route('admin.orders.store'), $line + ['payment' => 'paid', 'method' => 'bank', 'reference' => 'UTR-777', 'received' => 'gst'])->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->first();
        $this->assertSame('paid', $invoice->status);
        $this->assertNotNull($invoice->number);
        $this->assertTrue($invoice->payments()->where('gateway', 'manual')->where('gateway_payment_id', 'manual-'.$invoice->id.'-UTR-777')->exists());
    }

    public function test_transfer_epp_is_stored_encrypted_and_never_echoed(): void
    {
        $client = User::factory()->billedIn()->create();
        $this->actingAs($this->admin())->post(route('admin.orders.store'), [
            'user_id' => $client->id,
            'domains' => [['action' => 'transfer', 'name' => 'moving.in', 'epp' => 'Secret#EPP42']],
            'payment' => 'invoice',
        ])->assertSessionHasNoErrors();
        $domain = Domain::where('name', 'moving.in')->firstOrFail();
        $this->assertSame('Secret#EPP42', $domain->epp_code);
        $this->assertNotSame('Secret#EPP42', $domain->getRawOriginal('epp_code'));
        $this->get(route('admin.orders.show', $domain->order_id))->assertOk()->assertDontSee('Secret#EPP42');

        // A failed form never flashes the EPP code back.
        $this->post(route('admin.orders.store'), [
            'user_id' => $client->id, 'domains' => [['action' => 'transfer', 'name' => 'moving.in', 'epp' => 'Other#EPP99']], 'payment' => 'invoice',
        ])->assertSessionHasErrors('domains.0.name');
        $this->assertNull(session()->getOldInput('domains.0.epp'));
    }

    public function test_renew_an_existing_domain_in_a_staff_order(): void
    {
        $client = User::factory()->billedIn()->create();
        $domain = Domain::create([
            'user_id' => $client->id, 'name' => 'oldname.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR',
            'recurring_amount' => 799, 'registered_at' => now()->subYear(), 'expires_at' => now()->addDays(20),
        ]);
        $this->actingAs($this->admin())->post(route('admin.orders.store'), [
            'user_id' => $client->id, 'domains' => [['action' => 'renew', 'domain_id' => $domain->id, 'years' => 2]], 'payment' => 'invoice',
        ])->assertSessionHasNoErrors();

        $item = Invoice::latest('id')->first()->items()->firstOrFail();
        $this->assertSame('renew_domain', $item->kind);
        $this->assertEquals(1598.0, (float) $item->amount); // the domain's own renewal price, not the price list
    }

    public function test_client_gets_404_and_a_role_without_orders_gets_403_on_create(): void
    {
        $client = User::factory()->billedIn()->create();
        $this->actingAs($client)->get(route('admin.orders'))->assertNotFound();
        $this->actingAs($client)->get(route('admin.orders.create'))->assertNotFound();

        $team = $this->member('managed');
        $this->actingAs($team)->get(route('admin.orders.create'))->assertForbidden();
        $this->actingAs($team)->post(route('admin.orders.store'), ['user_id' => $client->id, 'payment' => 'invoice'])->assertForbidden();
    }

    /** Owner 2027-01-01: the sales team places an order for any client, for every product; the price stays with others and nothing is accepted unpaid. */
    public function test_sales_places_orders_at_catalogue_prices_and_never_changes_a_price(): void
    {
        $client = User::factory()->billedIn()->create();
        $sales = $this->member('sales');
        $this->actingAs($sales)->get(route('admin.orders'))->assertOk()->assertSee('Add new order');
        $page = $this->get(route('admin.orders.create', ['client' => $client->id]))->assertOk()->assertDontSee('Price override')->assertSee('Accept the order now');
        foreach ($this->pricing()->groups() as $group => $info) {
            foreach ($this->pricing()->plans($group) as $plan) {
                $page->assertSee('value="'.$plan['slug'].'"', false);
            }
        }

        $order = fn (array $extra = [], array $row = []) => $this->post(route('admin.orders.store'), $extra + ['user_id' => $client->id, 'payment' => 'invoice', 'run_automation' => '1',
            'products' => [$row + ['slug' => 'rdp-8-core', 'cycle' => 'monthly']]]);
        $order([], ['override' => '0'])->assertForbidden();
        $this->assertSame(0, Order::count());

        $order()->assertSessionHasNoErrors();
        $placed = Order::sole();
        $service = $placed->services()->sole();
        $this->assertSame(['rdp-8-core', 'pending', $client->id], [$service->plan_slug, $service->status, $service->user_id]);
        $this->assertEquals(1299.0, (float) Invoice::latest('id')->first()->items()->first()->amount);
        $this->post(route('admin.orders.status', $placed), ['action' => 'accept'])->assertSessionHas('error'); // not paid
        $this->assertSame('pending', $placed->fresh()->status);

        $this->actingAs($client)->get(route('dashboard.services'))->assertOk()->assertSee('Windows RDP');
        $this->get(route('dashboard.vps'))->assertSee('Being set up by our team');
    }

    public function test_admin_edits_service_billing_and_it_is_audited(): void
    {
        $client = User::factory()->billedIn()->create();
        $this->checkoutOrder($client);
        $service = Service::first();

        $this->actingAs($this->member('support'))->put(route('admin.services.billing', $service), ['recurring_amount' => 1, 'cycle' => 'monthly'])->assertForbidden();
        $this->actingAs($this->admin())->put(route('admin.services.billing', $service), [
            'first_payment_amount' => '1500', 'recurring_amount' => '2400.50', 'cycle' => 'annually', 'next_due_at' => '2027-03-01',
        ])->assertSessionHas('status');

        $service->refresh();
        $this->assertEquals(2400.50, (float) $service->recurring_amount);
        $this->assertEquals(1500, (float) $service->first_payment_amount);
        $this->assertSame('2027-03-01', $service->next_due_at->toDateString());
        $log = AuditLog::where('action', 'service.billing_updated')->firstOrFail();
        $this->assertSame('2027-03-01', $log->meta['after']['next_due_at']);
    }

    public function test_a_used_transaction_id_cannot_pay_a_new_order(): void
    {
        $client = User::factory()->billedIn()->create();
        $order = fn (string $domain, string $reference) => $this->actingAs($this->admin())->post(route('admin.orders.store'), ['user_id' => $client->id, 'payment' => 'paid', 'method' => 'bank', 'received' => 'gst', 'reference' => $reference,
            'products' => [['slug' => 'shared-plus', 'cycle' => 'annually', 'domain' => $domain]]]);
        $order('one.in', 'UTR 4455 66')->assertSessionHasNoErrors();
        $order('two.in', 'utr445566')->assertSessionHasErrors('reference');

        $this->assertSame(1, Order::count()); // no half order is left behind
    }
}
