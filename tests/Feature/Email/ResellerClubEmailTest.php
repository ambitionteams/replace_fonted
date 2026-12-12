<?php

namespace Tests\Feature\Email;

use App\Mail\EmailServiceReady;
use App\Mail\StaffAlert;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Email\ResellerClubSettings;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

/** Titan / Google Workspace bought from ResellerClub after payment: balance check, hold + team alerts, login details. */
class ResellerClubEmailTest extends BillingTestCase
{
    private const KEY = 'rc-secret-api-key-123';

    private float $balance = 5000;

    private bool $addFails = false;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'admin.require_two_factor' => false,
            'notify.telegram.token' => '123:abc',
            'notify.telegram.chat_ids' => '-100200',
            'notify.sales_emails' => 'sales-team@example.com',
            'ambition.contact.support_email' => 'support@example.com',
        ]);
        $this->admin = User::factory()->create(['role' => 'admin']);
        Mail::fake();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
            'test.httpapi.com/*' => Http::response('<!DOCTYPE html><html class="no-js">Forbidden</html>', 403),
            'api.ipify.org*' => Http::response('15.235.141.99'),
            'httpapi.com/api/customers/details.json*' => Http::response(['status' => 'ERROR', 'message' => 'Customer not found']),
            'httpapi.com/api/customers/v2/signup.json' => Http::response('31337'),
            'httpapi.com/api/billing/reseller-balance.json*' => fn () => Http::response(['sellingcurrencybalance' => (string) $this->balance, 'lockedamount' => '0', 'sellingcurrencysymbol' => 'INR']),
            'httpapi.com/api/eelite/in/add.json' => fn () => $this->addFails
                ? Http::response(['status' => 'ERROR', 'message' => 'Plan id is invalid'], 500)
                : Http::response(['entityid' => '987654', 'actionstatus' => 'Success', 'invoiceid' => '111']),
            'httpapi.com/api/eelite/in/admin/add.json' => Http::response(['status' => 'Success']),
            'httpapi.com/api/eelite/in/details.json*' => Http::response(['currentstatus' => 'Active', 'noofaccounts' => '3']),
            'httpapi.com/api/eelite/in/dns-record.json*' => Http::response([]),
            'httpapi.com/api/eelite/in/renew.json' => Http::response(['actionstatus' => 'Success']),
            '*' => Http::response('', 404),
        ]);
        HostingPlan::where('group', 'email')->update(['server_module' => 'titan', 'server_package' => '1758']);
    }

    private function configure(array $extra = []): void
    {
        app(ResellerClubSettings::class)->save($extra + [
            'resellerclub_reseller_id' => '445566', 'resellerclub_customer_id' => '778899', 'resellerclub_auto' => '1', 'resellerclub_min_balance' => '100',
        ], self::KEY);
    }

    /** Email plan with 3 mailboxes in the cart, checked out with the email setup and paid. */
    private function buyEmail(): Service
    {
        $user = User::factory()->billedIn('29')->create(['name' => 'Asha Rao']);
        $this->withPlanInCart($user, 'email-professional', 'monthly');
        $line = collect(session('cart.items'))->keys()->first();
        $this->post(route('cart.quantity', $line), ['qty' => 2, 'step' => 1])->assertSessionHasNoErrors();

        $this->post(route('checkout.store'), [
            'gateway' => 'test', 'terms' => '1', 'plan_domain' => [$line => 'myshop.in'],
            'email_setup' => [$line => ['username' => 'admin', 'first_name' => 'Asha', 'last_name' => 'Rao', 'alternate_email' => 'asha@gmail.com']],
        ])->assertSessionHasNoErrors();
        $this->post(route('invoices.test.complete', Invoice::latest('id')->first()), ['outcome' => 'success']);

        return Service::latest('id')->firstOrFail();
    }

    private function telegram(): array
    {
        return collect(Http::recorded())->map(fn ($p) => $p[0])->filter(fn (HttpRequest $r) => str_contains($r->url(), 'api.telegram.org'))
            ->map(fn (HttpRequest $r) => $r['text'])->values()->all();
    }

    public function test_settings_store_the_key_encrypted_and_show_the_balance(): void
    {
        $this->actingAs($this->admin)->get(route('admin.settings'))->assertOk()->assertSee('Email provider (ResellerClub)')->assertSee('Not set up');

        $this->put(route('admin.settings.email-provider'), [
            'resellerclub_reseller_id' => '445566', 'resellerclub_customer_id' => '778899', 'resellerclub_api_key' => self::KEY,
            'resellerclub_auto' => '1', 'resellerclub_sandbox' => '0', 'resellerclub_min_balance' => '250',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.settings').'#email-provider');

        $stored = SiteSetting::where('key', ResellerClubSettings::KEY)->value('value');
        $this->assertNotSame(self::KEY, $stored);
        $this->assertSame(self::KEY, app(ResellerClubSettings::class)->apiKey());

        $this->post(route('admin.settings.email-provider.balance'))->assertSessionHas('status');
        $this->get(route('admin.settings'))->assertDontSee(self::KEY)->assertSee('A key is saved')->assertSee('INR 5,000.00')->assertSee('Add funds in ResellerClub');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'reseller-balance.json') && $r['auth-userid'] === '445566' && $r['api-key'] === self::KEY && $r['reseller-id'] === '445566');
    }

    public function test_cart_prices_email_per_mailbox_and_checkout_asks_for_the_domain(): void
    {
        $user = User::factory()->billedIn('29')->create();
        $this->withPlanInCart($user, 'email-professional', 'monthly');
        $line = collect(session('cart.items'))->keys()->first();
        $one = app(\App\Services\Cart\Cart::class)->lines('INR')[0]['amount'];
        $this->post(route('cart.quantity', $line), ['qty' => 4]);
        $four = app(\App\Services\Cart\Cart::class)->lines('INR')[0];
        $this->assertEqualsWithDelta($one * 4, $four['amount'], 0.01);
        $this->assertStringContainsString('4 mailboxes', $four['detail']);
        $this->get(route('cart.index'))->assertSee('Number of mailboxes');

        $this->get(route('checkout'))->assertSee('Email setup')->assertSee('Recovery email');
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1'])->assertSessionHasErrors("plan_domain.{$line}");
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$line => 'myshop.in'],
            'email_setup' => [$line => ['username' => 'bad name!', 'first_name' => 'A', 'last_name' => 'B', 'alternate_email' => 'a@myshop.in']]])
            ->assertSessionHasErrors(["email_setup.{$line}.username"]);
    }

    public function test_paid_email_order_is_bought_and_activated_with_login_details(): void
    {
        $this->configure();
        $service = $this->buyEmail()->fresh();

        $this->assertSame('active', $service->status);
        $this->assertSame(3, $service->quantity);
        $this->assertSame('987654', $service->provider_order_id);
        $this->assertSame('admin@myshop.in', $service->username);
        $this->assertNotEmpty($service->password);
        $this->assertNull($service->provisioning_error);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'eelite/in/add.json') && $r['domain-name'] === 'myshop.in'
            && $r['no-of-accounts'] === '3' && $r['plan-id'] === '1758' && $r['customer-id'] === '778899' && $r['months'] === '1' && $r['invoice-option'] === 'NoInvoice');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'admin/add.json') && $r['email'] === 'admin@myshop.in' && $r['alternate-email'] === 'asha@gmail.com');
        $this->assertTrue(collect($this->telegram())->contains(fn ($t) => str_contains($t, 'Email activated automatically: myshop.in')));
        Mail::assertSent(EmailServiceReady::class, fn ($m) => $m->hasTo($service->user->email));

        $page = $this->actingAs($service->user)->get(route('dashboard.services.show', $service))->assertOk()
            ->assertSee('Your business email')->assertSee('Open webmail')->assertSee('admin@myshop.in')->assertSee('mx1.titan.email')->assertSee('Show password')
            ->assertDontSee($service->password);
        $this->assertStringNotContainsString('ResellerClub', $page->getContent());
        $this->post(route('dashboard.services.email-password', $service))->assertOk()->assertSee($service->password);
    }

    public function test_low_balance_holds_the_order_and_alerts_the_team_but_not_the_client(): void
    {
        $this->configure();
        $this->balance = 50;
        $service = $this->buyEmail()->fresh();

        $this->assertSame('pending', $service->status);
        $this->assertNull($service->provider_order_id);
        $this->assertStringContainsString('balance is too low', $service->provisioning_error);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'add.json'));
        $this->assertTrue(collect($this->telegram())->contains(fn ($t) => str_contains($t, 'Add ResellerClub funds: myshop.in')));
        Mail::assertQueued(StaffAlert::class, fn ($m) => $m->hasTo('sales-team@example.com') && $m->hasTo((string) config('ambition.contact.support_email')));
        Mail::assertNotSent(EmailServiceReady::class);

        $page = $this->actingAs($service->user)->get(route('dashboard.services.show', $service))->assertOk()->assertSee("We're setting up your email", false)->getContent();
        foreach (['ResellerClub', 'too low', 'needs staff', $service->provisioning_error] as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', '', $page)));
        }

        // Staff add funds, then retry every waiting order from Settings.
        $this->balance = 9000;
        $this->actingAs($this->admin)->get(route('admin.settings'))->assertSee('1 paid email order waiting');
        $this->post(route('admin.settings.email-provider.balance'), ['retry' => '1'])->assertSessionHas('status');
        $this->assertSame('active', $service->fresh()->status);
        $this->assertSame('987654', $service->fresh()->provider_order_id);
    }

    public function test_api_error_or_auto_buy_off_keeps_the_order_for_staff_who_can_finish_it_by_hand(): void
    {
        $this->configure();
        $this->addFails = true;
        $service = $this->buyEmail()->fresh();
        $this->assertSame('pending', $service->status);
        $this->assertStringContainsString('Plan id is invalid', $service->provisioning_error);
        $this->assertTrue(collect($this->telegram())->contains(fn ($t) => str_contains($t, 'Email order needs staff')));

        $this->actingAs($this->admin)->get(route('admin.services.show', $service))->assertOk()
            ->assertSee('Retry purchase')->assertSee('Save email details')->assertSee('asha@gmail.com');

        $this->put(route('admin.services.email', $service), [
            'provider_order_id' => '555', 'username' => 'admin@myshop.in', 'password' => 'Typed-by-staff-1',
            'dns' => "MX @ mx1.titan.email 10\nTXT @ v=spf1 include:spf.titan.email ~all", 'activate' => '1',
        ])->assertSessionHasNoErrors();
        $service->refresh();
        $this->assertSame('active', $service->status);
        $this->assertSame('Typed-by-staff-1', $service->password);
        $this->assertSame(10, $service->providerData('dns.0.priority'));
        Mail::assertSent(EmailServiceReady::class);

        // Auto-buy switched off: nothing is sent to ResellerClub.
        $this->configure(['resellerclub_auto' => '0']);
        $this->addFails = false;
        $other = $this->buyEmail()->fresh();
        $this->assertSame('pending', $other->status);
        $this->assertStringContainsString('Automatic email purchase is off', $other->provisioning_error);
    }

    public function test_a_refused_ip_says_what_to_whitelist_and_clients_get_their_own_customer(): void
    {
        $this->configure(['resellerclub_customer_id' => '']);

        // A client with no ResellerClub customer yet is signed up from their billing details.
        $service = $this->buyEmail()->fresh();
        $this->assertSame('active', $service->status);
        $this->assertSame('31337', $service->providerData('customer_id'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'customers/v2/signup.json') && $r['username'] === $service->user->email && $r['country'] === 'IN');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'eelite/in/add.json') && $r['customer-id'] === '31337');

        // Test mode answers 403 HTML: staff see a plain reason and the IP to whitelist, never the HTML.
        $this->configure(['resellerclub_sandbox' => '1']);
        $this->actingAs($this->admin)->post(route('admin.settings.email-provider.balance'))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'allow-list') && str_contains($m, '15.235.141.99') && ! str_contains($m, 'DOCTYPE'));
    }

    public function test_paid_renewal_extends_the_order_at_resellerclub(): void
    {
        $this->configure();
        $service = $this->buyEmail()->fresh();
        $invoice = app(\App\Services\Billing\BillingService::class)->renewService($service);
        app(\App\Services\Billing\BillingService::class)->markPaid($invoice, 'test', 'TEST-RENEW-1', (float) $invoice->total, $invoice->currency);

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'eelite/in/renew.json') && $r['order-id'] === '987654' && $r['no-of-accounts'] === '3');
    }
}
