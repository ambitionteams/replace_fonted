<?php

namespace Tests\Feature\Billing;

use App\Mail\DomainPurchased;
use App\Mail\HostingReady;
use App\Mail\PaymentReceipt;
use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\WalletService;
use App\Services\Provisioning\Provisioner;
use App\Services\Registrars\DomainOperations;
use App\Support\IndianAddress;
use App\Support\MailHtml;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/** Owner's fixes of 2026-12-25: password rule, PIN button, wallet without extra GST, primary domain, cPanel login, address, mails. */
class OrderFlowTest extends BillingTestCase
{
    private function server(): Server
    {
        HostingPlan::where('slug', 'shared-plus')->update(['server_module' => 'cpanel', 'server_package' => 'ah_business']);

        return Server::create(['name' => 'Mumbai 1', 'module' => 'cpanel', 'hostname' => 'web1.example.net', 'username' => 'root',
            'credentials' => 'TESTTOKEN', 'is_active' => true, 'nameservers' => ['ns1.web1.example.net', 'ns2.web1.example.net']]);
    }

    private function whmAnswers(int $result = 1): void
    {
        Http::fake(['web1.example.net:2087/*' => Http::response(['metadata' => ['result' => $result, 'reason' => $result ? 'OK' : 'No space'], 'data' => []]), '*/domain/*' => Http::response(['objectClassName' => 'domain'], 200), '*' => Http::response('', 404)]);
    }

    private function fund(User $client, float $amount): void
    {
        app(WalletService::class)->topUp($client, User::factory()->create(['role' => 'billing']), $amount, 'INR', 'upi', 'UTR'.random_int(1000, 999999));
    }

    private function planLine(): string
    {
        return (string) collect(session('cart.items'))->search(fn ($item) => ($item['type'] ?? null) === 'plan');
    }

    public function test_account_passwords_need_a_letter_a_number_a_symbol_and_twelve_characters_everywhere(): void
    {
        $this->get(route('register'))->assertOk()->assertSee('data-password-checklist="f-password"', false)
            ->assertSee('data-rule="letter"', false)->assertSee('data-rule="number"', false)->assertSee('data-rule="symbol"', false)
            ->assertSeeInOrder(['Alphabet', 'Number', 'Special character', 'Minimum 12 characters'])->assertSee('data-reveal="f-password"', false)->assertSee('data-reveal="f-password_confirmation"', false);
        $this->get(route('login'))->assertSee('data-reveal="f-password"', false);
        $this->get(route('admin.login'))->assertSee('data-reveal="s-password"', false);

        $user = User::factory()->billedIn('27')->create();
        $this->actingAs($user)->get(route('dashboard.account'))->assertOk()->assertSee('data-password-checklist="f-new-password"', false);
        foreach (['short2026ab', 'onlylettersherenow', '123456789012345', 'twelvechars12', '!!!!!!!!!!!!', 'Short#2026'] as $bad) {
            $this->put(route('dashboard.account.password'), ['current_password' => 'password', 'password' => $bad, 'password_confirmation' => $bad])
                ->assertSessionHasErrorsIn('password', ['password']);
        }
        $this->put(route('dashboard.account.password'), ['current_password' => 'password', 'password' => 'twelve#chars1', 'password_confirmation' => 'twelve#chars1'])
            ->assertSessionHasNoErrors();
    }

    public function test_regenerate_pin_opens_its_dialog_on_every_client_page(): void
    {
        $user = User::factory()->billedIn('27')->create();
        $user->regenerateSupportPin();
        foreach (['dashboard', 'dashboard.account'] as $page) {
            $html = $this->actingAs($user)->get(route($page))->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'id="regen-pin"'), $page);
            $this->assertStringContainsString('action="'.route('dashboard.account.pin').'"', $html);
            $this->assertStringContainsString('data-dialog-open="regen-pin"', $html);
        }
        $old = $user->fresh()->support_pin;
        $this->post(route('dashboard.account.pin'))->assertRedirect();
        $this->assertNotSame($old, $user->fresh()->support_pin);
    }

    public function test_wallet_pays_the_price_without_gst_on_top_and_online_pays_with_gst(): void
    {
        $user = User::factory()->billedIn('29')->create();
        $this->fund($user, 675);
        $order = fn () => app(BillingService::class)->placeOrder($user->fresh(), [['id' => 'd', 'type' => 'domain', 'domain' => 'shop'.random_int(1, 99999).'.in', 'tld' => 'in',
            'action' => 'register', 'years' => 1, 'title' => 'Domain', 'detail' => '1 year', 'amount' => 675.0, 'price' => 675.0, 'renewal' => 799.0, 'setup' => 0]], 'INR');

        $online = $order();
        $this->assertEquals(796.5, (float) $online->total);

        $invoice = $order();
        $this->actingAs($user)->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertSee('no GST added on top')->assertSee('₹675.00');
        $this->post(route('invoices.pay', $invoice), ['gateway' => 'wallet'])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame(['675.00', '675.00', '0.00', 'none'], [$invoice->total, $invoice->subtotal, $invoice->igst, $invoice->tax_type]);
        $this->assertEqualsWithDelta(675, (float) $invoice->items()->sum('amount'), 0.001);
        $this->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertSee('Paid from wallet')->assertDontSee('IGST')->assertDontSee('Taxable value')
            ->assertDontSee('Tax invoice')->assertDontSee('Place of supply')->assertDontSee('Wallet price');
        $pdf = app(\App\Services\Billing\InvoicePdf::class)->render($invoice->fresh());
        $this->assertStringNotContainsString('TAX INVOICE', $pdf);
        $this->assertStringNotContainsString('IGST', (new PaymentReceipt($invoice))->render());
        $this->assertEquals(0.0, (float) $user->fresh()->wallet_balance);
        $this->assertEquals(675.0, (float) $invoice->payments()->sole()->amount);
        $this->assertEquals(675.0, (float) $invoice->order->total);
        $this->assertEquals(796.5, (float) $online->fresh()->total); // the other one is untouched
    }

    public function test_wallet_invoices_written_with_gst_inside_are_put_right_once(): void
    {
        $user = User::factory()->billedIn('29')->create();
        $invoice = Invoice::create(['user_id' => $user->id, 'number' => 'AH/T/1', 'status' => 'paid', 'type' => 'tax', 'currency' => 'INR', 'tax_type' => 'inter', 'tax_rate' => 18,
            'subtotal' => 63.56, 'cgst' => 0, 'sgst' => 0, 'igst' => 11.44, 'total' => 75, 'place_of_supply' => '29', 'billing' => $user->billingSnapshot(), 'due_at' => today()]);
        $invoice->items()->create(['kind' => 'new_service', 'description' => 'Hosting', 'amount' => 75]);
        $invoice->items()->create(['kind' => 'discount', 'description' => 'Wallet price: GST is included in the amount', 'amount' => -11.44, 'meta' => ['wallet_price' => true]]);
        $migration = require database_path('migrations/2026_12_25_000001_remove_gst_from_wallet_paid_invoices.php');
        $migration->up();
        $migration->up();
        $invoice->refresh();
        $this->assertSame(['75.00', '0.00', '75.00', 'none'], [$invoice->subtotal, $invoice->igst, $invoice->total, $invoice->tax_type]);
        $this->assertEquals([75.0], $invoice->items()->pluck('amount')->map(fn ($a) => (float) $a)->all());
    }

    public function test_a_combined_payment_from_the_wallet_has_no_extra_gst_and_a_short_wallet_changes_nothing(): void
    {
        $user = User::factory()->billedIn('27')->create();
        foreach ([100.0, 250.5] as $i => $amount) {
            app(BillingService::class)->placeOrder($user, [['id' => 'd', 'type' => 'domain', 'domain' => "mass{$i}.in", 'tld' => 'in', 'action' => 'register', 'years' => 1,
                'title' => 'Domain', 'detail' => '1 year', 'amount' => $amount, 'price' => $amount, 'renewal' => $amount, 'setup' => 0]], 'INR');
        }
        $mass = app(BillingService::class)->massPay($user, 'INR');
        $wallet = app(WalletService::class);
        $this->assertEquals(350.5, $wallet->priceOf($mass));

        $this->fund($user, 350);
        $this->actingAs($user->fresh())->post(route('invoices.pay', $mass), ['gateway' => 'wallet'])->assertSessionHasErrors('gateway');
        $before = Invoice::pluck('total', 'id')->all();
        try {
            $wallet->payInvoice($mass);
            $this->fail('A short wallet must be refused.');
        } catch (\Illuminate\Validation\ValidationException) {
        }
        $this->assertSame($before, Invoice::pluck('total', 'id')->all());

        $this->fund($user->fresh(), 0.5);
        $wallet->payInvoice($mass->fresh());
        $this->assertSame(0, Invoice::where('status', 'unpaid')->count());
        $this->assertEquals(0.0, (float) $user->fresh()->wallet_balance);
        $this->assertEquals(350.5, (float) Invoice::billable()->sum('total'));
    }

    public function test_hosting_needs_a_primary_domain_and_each_plan_its_own(): void
    {
        $user = User::factory()->billedIn('27')->create();
        $this->withPlanInCart($user);
        $line = $this->planLine();
        $this->get(route('checkout'))->assertOk()->assertSee('Primary domain for this hosting')->assertDontSee('Domain for this plan (optional)');
        foreach (['', 'nodot', '   '] as $bad) {
            $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$line => $bad]])->assertSessionHasErrors("plan_domain.{$line}");
        }
        $this->assertSame(0, Service::count());

        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'shared-starter', 'cycle' => 'annually']);
        $ids = collect(session('cart.items'))->filter(fn ($i) => $i['type'] === 'plan')->keys();
        $this->assertCount(2, $ids);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$ids[0] => 'one.in', $ids[1] => 'one.in']])
            ->assertSessionHasErrors("plan_domain.{$ids[1]}");
    }

    public function test_hosting_is_active_only_with_an_account_and_shows_login_and_nameservers(): void
    {
        Mail::fake();
        $this->server();
        $this->whmAnswers();
        $user = User::factory()->billedIn('27')->create();
        $this->withPlanInCart($user);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$this->planLine() => 'myshop.in']])->assertSessionHasNoErrors();
        $service = Service::sole();
        $this->get(route('dashboard.services.show', $service))->assertOk()->assertSee('Waiting for payment');

        $this->post(route('invoices.test.complete', Invoice::sole()), ['outcome' => 'success']);
        $service->refresh();
        $this->assertSame('active', $service->status);
        $this->assertTrue($service->hasPanel());
        $this->assertTrue($service->next_due_at->isSameDay(now()->addYear()));
        $this->get(route('dashboard.services.show', $service))->assertOk()->assertSee('cPanel login details')
            ->assertSee('ns1.web1.example.net')->assertSee('ns2.web1.example.net')->assertDontSee((string) $service->password);
        $this->post(route('dashboard.services.panel-login', $service))->assertOk()->assertSee((string) $service->password)->assertSee('ns1.web1.example.net')
            ->assertSee('data-copy="'.$service->username.'"', false)->assertSee('data-copy="'.e($service->password).'"', false);
        $this->assertStringNotContainsString('Ctrl+C', (string) file_get_contents(resource_path('js/ui.js')));

        $this->get('/dashboard/services/'.$service->id.'/panel-login')->assertRedirect(route('dashboard.services.show', $service));

        Mail::assertSent(HostingReady::class, function (HostingReady $m) use ($user, $service) {
            $text = $m->render();

            return $m->hasTo($user->email) && str_contains($text, 'myshop.in') && str_contains($text, 'ns1.web1.example.net') && ! str_contains($text, (string) $service->password);
        });
        Mail::assertSent(PaymentReceipt::class, function (PaymentReceipt $m) use ($user) {
            $text = $m->render();

            return $m->hasTo($user->email) && str_contains($text, 'Sub total:') && str_contains($text, 'Status: Paid') && str_contains($text, now('Asia/Kolkata')->format('d/m/Y'));
        });
        Mail::assertSent(PaymentReceipt::class, 1);
    }

    public function test_hosting_stays_pending_without_an_account_and_staff_can_create_it_later(): void
    {
        $user = User::factory()->billedIn('27')->create();
        $this->withPlanInCart($user);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$this->planLine() => 'myshop.in']]);
        $this->post(route('invoices.test.complete', Invoice::sole()), ['outcome' => 'success']);
        $service = Service::sole();
        $this->assertSame('pending', $service->status); // the plan has no automatic set-up yet
        $this->get(route('dashboard.services.show', $service))->assertOk()->assertSee('We are setting up your control panel');

        // The plan is set to Automatic later and staff only chose the server: "Create account" still makes the account.
        $server = $this->server();
        $this->whmAnswers();
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        \App\Models\Order::sole()->forceFill(['status' => 'active', 'accepted_at' => now()])->save(); // accepted by staff
        $service->forceFill(['server_id' => $server->id, 'status' => 'active'])->save();
        $this->actingAs($admin)->get(route('admin.services.show', $service))->assertOk()->assertSee('Create account')->assertSee('No control panel account exists');
        $this->post(route('admin.services.action', $service), ['action' => 'provision'])->assertSessionHas('status');
        $service->refresh();
        $this->assertSame(['myshop', 'active', $server->id], [$service->username, $service->status, $service->server_id]);

        // Once built, it is never created twice.
        $this->assertTrue(app(Provisioner::class)->create($service));
        Http::assertSentCount(1);
        $this->get(route('admin.services.show', $service))->assertOk()->assertDontSee('No control panel account exists');
    }

    /** Owner 2026-12-30: a paid order placed while the plan was Manual is built as soon as the plan is Automatic; an unpaid one never. */
    public function test_paid_orders_are_built_as_soon_as_their_plan_is_made_automatic(): void
    {
        $buy = function (string $domain, bool $pay): Service {
            $this->withPlanInCart(User::factory()->billedIn('27')->create());
            $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$this->planLine() => $domain]]);
            if ($pay) {
                $this->post(route('invoices.test.complete', Invoice::latest('id')->first()), ['outcome' => 'success']);
            }

            return Service::latest('id')->first();
        };
        $paid = $buy('paidshop.in', true);
        $unpaid = $buy('unpaidshop.in', false);
        $cancelled = $buy('goneshop.in', true);
        \App\Models\Order::find($cancelled->order_id)->update(['status' => 'cancelled']);
        $byHand = $buy('handshop.in', true);
        $byHand->forceFill(['username' => 'handshop'])->save();
        $this->assertSame('pending', $paid->fresh()->status);

        $server = Server::create(['name' => 'Mumbai 1', 'module' => 'cpanel', 'hostname' => 'web1.example.net', 'username' => 'root', 'credentials' => 'TESTTOKEN', 'is_active' => true]);
        $this->whmAnswers();
        config(['admin.require_two_factor' => false]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('admin.orders.show', \App\Models\Order::find($paid->order_id)))->assertOk()->assertSee('This plan is set to Manual');

        $this->travelTo(now()->startOfSecond());
        Service::query()->update(['updated_at' => now()]); // changed in this very second: MySQL then counts no changed row
        $plan = HostingPlan::where('slug', 'shared-plus')->first();
        $this->put(route('admin.pricing.plan.update', $plan), ['name' => 'Plus', 'setup' => 'auto', 'server_module' => 'cpanel', 'server_id' => $server->id, 'server_package' => 'ah_pro', 'is_active' => '1'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn ($s) => str_contains($s, '1 paid order of this plan is being set up now'));

        $paid->refresh();
        $this->assertSame(['active', 'paidshop', $server->id], [$paid->status, $paid->username, $paid->server_id]);
        $this->assertSame('active', \App\Models\Order::find($paid->order_id)->fresh()->status);
        foreach ([$unpaid, $cancelled, $byHand] as $other) {
            $this->assertSame(['pending', null], [$other->fresh()->status, $other->fresh()->server_id]);
        }

        // Paid later by staff: built too, and the cron never makes a second account.
        $this->post(route('admin.invoices.paid', \App\Models\Order::find($unpaid->order_id)->invoices()->first()), ['method' => 'upi', 'reference' => 'UTR-LATER-1'])->assertSessionHasNoErrors();
        $this->assertSame('active', $unpaid->fresh()->status);
        $this->artisan('services:provision-paid')->assertSuccessful();
        $this->assertCount(2, Http::recorded(fn ($r) => str_contains($r->url(), 'createacct')));
    }

    public function test_the_cron_builds_what_waits_and_a_failed_one_waits_for_the_plan_to_be_saved(): void
    {
        $this->withPlanInCart(User::factory()->billedIn('27')->create());
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$this->planLine() => 'myshop.in']]);
        $this->post(route('invoices.test.complete', Invoice::sole()), ['outcome' => 'success']);
        $this->server(); // plan made automatic outside the plan page
        $this->whmAnswers(0);
        $this->artisan('services:provision-paid')->assertSuccessful();
        $this->artisan('services:provision-paid')->assertSuccessful();
        $this->assertStringContainsString('No space', (string) Service::sole()->provisioning_error);
        $this->assertCount(1, Http::recorded(fn ($r) => str_contains($r->url(), 'createacct'))); // not every minute
        $this->assertSame(1, app(\App\Services\Provisioning\PaidSetups::class)->retryPlan('shared-plus'));
        $this->assertNull(Service::sole()->provisioning_error);
    }

    public function test_a_refused_account_leaves_the_paid_service_pending_with_the_reason_for_staff(): void
    {
        $this->server();
        $this->whmAnswers(0);
        $user = User::factory()->billedIn('27')->create();
        $this->withPlanInCart($user);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$this->planLine() => 'myshop.in']]);
        $this->post(route('invoices.test.complete', Invoice::sole()), ['outcome' => 'success']);
        $service = Service::sole();
        $this->assertSame('pending', $service->status);
        $this->assertStringContainsString('No space', (string) $service->provisioning_error);
        $this->get(route('dashboard.services.show', $service))->assertOk()->assertDontSee('No space')->assertSee('We are setting up your control panel');
    }

    /** A paid hosting order whose account exists on the (faked) server. */
    private function builtOrder(): Service
    {
        $this->server();
        $this->whmAnswers();
        config(['admin.require_two_factor' => false]);
        $this->withPlanInCart(User::factory()->billedIn('27')->create());
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$this->planLine() => 'myshop.in']]);
        $this->post(route('invoices.test.complete', Invoice::sole()), ['outcome' => 'success']);
        $this->assertSame('active', Service::sole()->status);

        return Service::sole();
    }

    public function test_cancelling_an_order_cancels_its_active_hosting_and_suspends_the_account(): void
    {
        $service = $this->builtOrder();
        $order = \App\Models\Order::sole();
        $renewal = app(BillingService::class)->renewService($service);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Account on the server')->assertSee('Delete it with all files');

        $this->post(route('admin.orders.status', $order), ['action' => 'cancel'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'suspended on the server') && str_contains($s, 'paid invoice stays paid'));
        $this->assertSame(['cancelled', 'cancelled', 'cancelled'], [$order->fresh()->status, $service->fresh()->status, $renewal->fresh()->status]);
        $this->assertSame('paid', $order->firstInvoice()->status);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'suspendacct'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'removeacct'));

        // The client no longer sees it as active and cannot open the login.
        $this->actingAs($service->user)->get(route('dashboard.services.show', $service))->assertOk()->assertSee('Cancelled')->assertDontSee('cPanel login details');

        // Set back to pending: the account runs again.
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.orders.status', $order), ['action' => 'pending'])->assertSessionHas('status');
        $this->assertSame(['paid', 'active'], [$order->fresh()->status, $service->fresh()->status]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'unsuspendacct'));
    }

    public function test_an_order_cancelled_earlier_can_still_cancel_its_active_service_and_delete_needs_the_right(): void
    {
        $service = $this->builtOrder();
        $order = \App\Models\Order::sole();
        $order->forceFill(['status' => 'cancelled'])->save(); // how the old Cancel order left it
        $role = \App\Models\StaffRole::create(['slug' => 'desk', 'name' => 'Desk', 'permissions' => ['orders.view', 'orders.manage']]);
        $desk = User::factory()->create(['role' => 'staff', 'staff_role_id' => $role->id]);
        $this->actingAs($desk)->get(route('admin.orders.show', $order))->assertOk()->assertSee('Cancel its active services')->assertDontSee('Delete it with all files');
        $this->post(route('admin.orders.status', $order), ['action' => 'cancel', 'server' => 'terminate'])->assertForbidden();
        $this->assertSame('active', $service->fresh()->status);

        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.orders.status', $order), ['action' => 'cancel', 'server' => 'terminate'])->assertSessionHas('status');
        $this->assertSame('terminated', $service->fresh()->status);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'removeacct'));
    }

    public function test_a_server_that_refuses_is_reported_but_the_client_side_is_cancelled(): void
    {
        $service = $this->builtOrder();
        $this->app->forgetInstance(\Illuminate\Http\Client\Factory::class);
        Http::clearResolvedInstances();
        $this->whmAnswers(0);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.orders.status', \App\Models\Order::sole()), ['action' => 'cancel'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'the server refused to suspend'));
        $this->assertSame('cancelled', $service->fresh()->status);
    }

    public function test_the_account_is_made_right_after_payment_without_waiting_for_the_queue(): void
    {
        \Illuminate\Support\Facades\Queue::fake(); // the cron has not run yet
        $service = $this->builtOrder();
        $this->assertNotNull($service->username);
        $this->assertSame('active', \App\Models\Order::sole()->status); // everything delivered: nothing for staff to accept
        app(\App\Services\Provisioning\Provisioner::class)->create($service); // the queue comes later: no second account
        $this->assertCount(1, Http::recorded(fn ($r) => str_contains($r->url(), 'createacct')));
        $this->actingAs($service->user)->get(route('dashboard.services.show', $service))->assertOk()->assertSee('Show login details');
    }

    public function test_a_paid_service_that_is_being_set_up_does_not_ask_for_payment(): void
    {
        $user = User::factory()->billedIn()->create();
        $this->withPlanInCart($user);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()]);
        $service = Service::where('user_id', $user->id)->sole();
        $pages = [route('dashboard.services'), route('dashboard.services.show', $service)];
        foreach ($pages as $page) {
            $this->get($page)->assertOk()->assertSee('Activates when paid');
        }
        $this->post(route('invoices.test.complete', Invoice::where('user_id', $user->id)->sole()), ['outcome' => 'success']);
        $this->assertSame('pending', $service->fresh()->status); // a manual plan: staff build it
        foreach ($pages as $page) {
            $this->get($page)->assertOk()->assertSee('Being set up')->assertDontSee('Activates when paid');
        }
    }

    public function test_an_order_with_a_domain_never_accepts_itself(): void
    {
        $order = $this->builtOrder() ? \App\Models\Order::sole() : null;
        $order->forceFill(['status' => 'paid', 'accepted_at' => null])->save();
        $domain = \App\Models\Domain::create(['user_id' => $order->user_id, 'order_id' => $order->id, 'name' => 'handmade.in', 'tld' => 'in', 'status' => 'pending', 'currency' => 'INR', 'recurring_amount' => 799]);
        \App\Models\Order::settle($order->id);
        $this->assertSame('paid', $order->fresh()->status);
        app(\App\Services\Orders\OrderManager::class)->accept($order->fresh(), User::factory()->create(['role' => 'admin']));
        $domain->update(['status' => 'active']);
        $this->assertSame('active', $order->fresh()->status);
    }

    public function test_the_primary_domain_must_be_a_real_main_domain(): void
    {
        $this->builtOrder(); // myshop.in is hosted now
        $other = User::factory()->billedIn('27')->create();
        \App\Models\Domain::create(['user_id' => User::factory()->create()->id, 'name' => 'theirs.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 799]);
        $this->app->forgetInstance(\App\Services\Cart\Cart::class);
        $this->withPlanInCart($other);
        foreach (['blog.shop.in' => 'use shop.in', 'a.b.shop.co.in' => 'use shop.co.in', 'my.shop.com.au' => 'use shop.com.au', 'co.in' => 'full domain', '192.168.1.1' => 'full domain', 'shop' => 'like yourbusiness.in',
            'myshop.in' => 'already added in our hosting. Please contact our support team', 'theirs.in' => 'in another account', 'ambitionhost.com' => 'our own domain'] as $bad => $why) {
            $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$this->planLine() => $bad]])
                ->assertSessionHasErrors('plan_domain.'.$this->planLine());
            $this->assertStringContainsString($why, session('errors')->first('plan_domain.'.$this->planLine()), $bad);
        }
        $check = app(\App\Services\Domains\PrimaryDomain::class);
        foreach (['shop.in', 'shop.co.in', 'shop.com', 'shop.co.uk', 'my-shop.org'] as $good) {
            $this->assertNull($check->formError($good), $good);
        }
        // A name nobody has registered yet is fine: the client builds first and buys the domain later.
        $this->assertNull($check->error('notboughtyet.in', $other));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/domain/notboughtyet.in'));
    }

    public function test_a_domain_that_is_an_addon_on_one_of_our_servers_is_refused_and_a_dead_server_never_blocks(): void
    {
        $this->server();
        Server::create(['name' => 'DA', 'module' => 'directadmin', 'hostname' => 'da.example.net', 'username' => 'admin', 'credentials' => 'K', 'is_active' => true]);
        Server::create(['name' => 'Dead', 'module' => 'cpanel', 'hostname' => 'dead.example.net', 'username' => 'root', 'credentials' => 'K', 'is_active' => true]);
        Http::fake([
            '*/json-api/getdomainowner*domain=addon.in*' => Http::response(['metadata' => ['result' => 1], 'data' => ['user' => 'someone']]),
            'web1.example.net:2087/*' => Http::response(['metadata' => ['result' => 1], 'data' => ['user' => null]]),
            'da.example.net:2222/*' => Http::response('pointer.co.in=bob&other.com=amy'),
            '*' => Http::response('', 500),
        ]);
        $client = User::factory()->billedIn('27')->create();
        $check = app(\App\Services\Domains\PrimaryDomain::class);
        $this->assertStringContainsString('addon.in is already added in our hosting', $check->error('addon.in', $client));
        $this->assertStringContainsString('already added', $check->error('pointer.co.in', $client));
        $this->assertNull($check->error('free.in', $client));
    }

    public function test_cancelling_the_last_item_cancels_the_order_for_any_product(): void
    {
        $staff = User::factory()->create(['role' => 'admin']);
        config(['admin.require_two_factor' => false]);
        $make = function (string $group, string $slug) {
            $user = User::factory()->billedIn('27')->create();
            $order = \App\Models\Order::create(['user_id' => $user->id, 'number' => strtoupper($slug), 'status' => 'active', 'currency' => 'INR', 'total' => 100]);
            Service::create(['user_id' => $user->id, 'order_id' => $order->id, 'plan_slug' => $slug, 'group' => $group, 'cycle' => 'monthly', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 100]);

            return $order;
        };
        foreach (['vps' => 'vps-x', 'email' => 'email-x', 'vps-managed' => 'managed-x'] as $group => $slug) {
            // From the order: the service follows.
            $order = $make($group, $slug.'-a');
            $this->actingAs($staff)->post(route('admin.orders.status', $order), ['action' => 'cancel'])->assertSessionHas('status');
            $this->assertSame(['cancelled', 'cancelled'], [$order->fresh()->status, $order->services()->sole()->status], $group);
            // From the service: the order follows, once nothing in it is left.
            $order = $make($group, $slug.'-b');
            $domain = \App\Models\Domain::create(['user_id' => $order->user_id, 'order_id' => $order->id, 'name' => $slug.'.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 799]);
            $this->post(route('admin.services.cancel', $order->services()->sole()))->assertSessionHas('status');
            $this->assertSame('active', $order->fresh()->status, $group);
            $domain->update(['status' => 'cancelled']);
            $this->assertSame('cancelled', $order->fresh()->status, $group);
        }
    }

    public function test_mail_greetings_name_the_person_only(): void
    {
        $service = $this->builtOrder();
        $service->user->forceFill(['name' => 'Asha Rao', 'company' => 'Zebra Traders'])->save();
        $text = view('mail.hosting-ready', ['service' => $service->fresh('user')])->render();
        $this->assertStringContainsString('Dear Asha Rao,', $text);
        $this->assertStringNotContainsString('Zebra', $text);
        foreach (glob(resource_path('views/mail/*.blade.php')) as $file) {
            $this->assertDoesNotMatchRegularExpression('/^Dear .*company/m', file_get_contents($file), $file);
        }
    }

    public function test_order_numbers_are_short_and_start_where_the_admin_says(): void
    {
        config(['admin.require_two_factor' => false]);
        $user = User::factory()->billedIn('27')->create();
        $place = fn () => app(BillingService::class)->placeOrder($user, [['id' => 'd', 'type' => 'domain', 'domain' => 'n'.random_int(1, 999999).'.in', 'tld' => 'in', 'action' => 'register',
            'years' => 1, 'title' => 'Domain', 'detail' => '1 year', 'amount' => 675.0, 'price' => 675.0, 'renewal' => 799.0, 'setup' => 0]], 'INR')->order->number;
        $this->assertSame(['1', '2'], [$place(), $place()]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.settings'))->assertOk()->assertSee('Next order number');
        $set = fn ($v) => $this->put(route('admin.settings.order-number'), ['order_number' => $v]);
        $set('AH-0099')->assertSessionHasNoErrors();
        $this->assertSame(['AH-0099', 'AH-0100'], [$place(), $place()]);
        $set('5001')->assertSessionHasNoErrors();
        $this->assertSame('5001', $place());
        $set('ORD-')->assertSessionHasNoErrors(); // text only: the count goes on
        $this->assertSame('ORD-5002', $place());
        $set('AH-0098');
        $this->assertSame(['AH-0098', 'AH-0101'], [$place(), $place()]); // numbers in use are passed over
        foreach (['', 'two words', '<b>1', 'AH-0099', '12345678901', str_repeat('A', 21), ['x']] as $bad) {
            $set($bad)->assertSessionHasErrorsIn('orderNumber', ['order_number']);
        }
        $this->actingAs($user)->put(route('admin.settings.order-number'), ['order_number' => '1'])->assertNotFound();
    }

    public function test_the_pin_code_must_be_in_the_chosen_state(): void
    {
        $this->assertNull(IndianAddress::pinError('821115', '10'));
        $this->assertStringContainsString('Bihar', (string) IndianAddress::pinError('821115', '06'));
        foreach (['110001' => '07', '122001' => '06', '400001' => '27', '403001' => '30', '560001' => '29', '500001' => '36', '737101' => '11', '744101' => '35',
            '682555' => '31', '194101' => '38', '248001' => '05', '605001' => '34', '396210' => '26', '781001' => '18', '793001' => '17', '834001' => '20', '600001' => '33'] as $pin => $state) {
            $this->assertNull(IndianAddress::pinError((string) $pin, (string) $state), "{$pin} / {$state}");
        }

        $user = User::factory()->create();
        $address = ['name' => 'Asha', 'phone' => '+91 98765 43210', 'country' => 'IN', 'state' => '06', 'address_line1' => '1 Road', 'city' => 'Rohtas', 'postcode' => '821115'];
        $this->actingAs($user)->put(route('dashboard.account.update'), $address)->assertSessionHasErrors('postcode');
        $this->put(route('dashboard.account.update'), ['state' => '10', 'phone' => '+91 41651436151'] + $address)->assertSessionHasErrors('phone');
        $this->put(route('dashboard.account.update'), ['state' => '10', 'city' => 'My own village'] + $address)->assertSessionHasNoErrors();
        $this->assertSame(['My own village', '821115', '10'], array_values($user->fresh()->only(['city', 'postcode', 'state'])));
        // Abroad nothing changes.
        $this->put(route('dashboard.account.update'), ['country' => 'US', 'region' => 'CA', 'postcode' => '94105', 'phone' => '+1 415 555 0100'] + $address)->assertSessionHasNoErrors();
    }

    public function test_every_state_has_a_city_list_and_known_codes(): void
    {
        $states = array_map('strval', array_keys(config('billing.states')));
        $this->assertEqualsCanonicalizing($states, array_map('strval', array_keys(config('india.cities'))));
        $this->assertSame([], array_diff(array_merge(...array_values(config('india.pin_states'))), $states));
        foreach (config('india.cities') as $code => $cities) {
            $this->assertSame(count($cities), count(array_unique($cities)), "Duplicate city in {$code}");
        }
    }

    public function test_the_domain_purchase_mail_goes_out_when_the_domain_is_active(): void
    {
        Mail::fake();
        $user = User::factory()->billedIn('27')->create();
        $domain = Domain::create(['user_id' => $user->id, 'name' => 'vastvital.com', 'tld' => 'com', 'status' => 'pending', 'currency' => 'INR', 'recurring_amount' => 1099, 'first_payment_amount' => 749]);
        $domain->forceFill(['pending_action' => 'register', 'pending_years' => 1])->save();
        app(DomainOperations::class)->markActive($domain, null, now()->addYear());
        Mail::assertQueued(DomainPurchased::class, function (DomainPurchased $m) use ($user) {
            $text = $m->render();

            return $m->hasTo($user->email) && str_contains($text, 'Domain: vastvital.com') && str_contains($text, 'Registration period: 1 year') && str_contains($text, '₹749.00 INR')
                && str_contains($text, 'Next due date: '.now()->addYear()->format('l, j F Y'));
        });
    }

    public function test_mail_layout_has_headline_items_table_and_no_dashed_code_box(): void
    {
        $html = MailHtml::fromText("Dear Asha,\n\nBasic for a.in | ₹447.00 INR\nDomain a.in | ₹749.00 INR\n\nTotal: ₹1,411.28 INR\nStatus: Paid\n\n482913\n\nAmbitionHost", 'S', 'Payment <received>');
        $this->assertStringContainsString('>Payment &lt;received&gt;</h1>', $html);
        $this->assertMatchesRegularExpression('~align="right"[^>]*>₹749.00 INR</td>~u', $html);
        $this->assertStringNotContainsString('dashed', $html);
        $this->assertStringNotContainsString('<a ', $html);

        $sent = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSent::class, function ($e) use (&$sent) {
            $sent[] = $e->message;
        });
        Mail::to('asha@example.in')->send(new \App\Mail\EmailVerificationCode(User::factory()->make(['name' => 'Āsha']), '482913'));
        $this->assertStringContainsString('Please verify your email, Āsha</h1>', $sent[0]->getHtmlBody());
        $this->assertFalse($sent[0]->getHeaders()->has('X-Mail-Title'));
    }
}
