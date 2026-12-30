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
            // Titan REST API (ResellerClub KB "Titan Email API").
            'httpapi.com/restapi/product/titanmailindia/order/*/sso-url*' => Http::response(['sso_url' => 'https://app.titan.email/sso?token=one-use-abc', 'iframe_url' => 'https://app.titan.email/iframe']),
            'httpapi.com/restapi/product/titanmailindia/order/*/tenure/*' => Http::response(['status' => 'Success', 'actionstatus' => 'Success', 'actiontype' => 'Renew']),
            'httpapi.com/restapi/product/titanmailindia/order/*/suspend*' => Http::response(['status' => 'Success']),
            'httpapi.com/restapi/product/titanmailindia/order*' => fn () => $this->addFails
                ? Http::response(['error' => 'Plan id is invalid'])
                : Http::response(['status' => 'Success', 'actionstatus' => 'Success', 'entityid' => '987654', 'orderid' => '987654', 'invoiceid' => '111']),
            'httpapi.com/restapi/product/titanmailindia*' => fn (HttpRequest $r) => filled($r['order-id'] ?? null)
                ? Http::response(['orderid' => (int) $r['order-id'], 'domainname' => 'myshop.in', 'currentstatus' => 'Active', 'noofaccounts' => 3, 'plan_name' => 'Business',
                    'dns_records' => [['type' => 'MX', 'host' => '@', 'value' => 'mx1.titan.email', 'priority' => 10]]])
                : Http::response(['error' => 'No order found for this domain']),
            'httpapi.com/restapi/product/titanmailglobal*' => Http::response(['orderid' => 555123, 'domainname' => 'txtore.com', 'currentstatus' => 'Active',
                'noofaccounts' => 2, 'used_account_count' => 1, 'plan_name' => 'Business', 'endtime' => '1798761600',
                'dns_records' => [['type' => 'MX', 'host' => '@', 'value' => 'mx1.titan.email', 'priority' => 10], ['type' => 'TXT', 'host' => '@', 'value' => 'v=spf1 include:spf.titan.email ~all']]]),
            'httpapi.com/api/gapps/in/add.json*' => Http::response(['entityid' => '445500', 'status' => 'Success']),
            'httpapi.com/api/gapps/in/admin/add.json*' => Http::response(['status' => 'Success']),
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
    private function buyEmail(string $plan = 'email-professional', string $cycle = 'monthly'): Service
    {
        $user = User::factory()->billedIn('29')->create(['name' => 'Asha Rao']);
        $this->withPlanInCart($user, $plan, $cycle);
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
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => []])->assertSessionHasErrors("plan_domain.{$line}");
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$line => 'myshop.in'],
            'email_setup' => [$line => ['username' => 'bad name!', 'first_name' => 'A', 'last_name' => 'B', 'alternate_email' => 'a@myshop.in']]])
            ->assertSessionHasErrors(["email_setup.{$line}.username"]);
    }

    public function test_paid_email_order_is_bought_and_activated_with_login_details(): void
    {
        $this->configure();
        $service = $this->buyEmail()->fresh();

        $this->assertSame(['active', 'active'], [$service->status, \App\Models\Order::find($service->order_id)->status]); // the order accepted itself
        $this->assertSame(3, $service->quantity);
        $this->assertSame('987654', $service->provider_order_id);
        $this->assertSame('titanmailindia', $service->providerData('product'));
        $this->assertNull($service->provisioning_error);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_starts_with($r->url(), 'https://httpapi.com/restapi/product/titanmailindia/order?')
            && str_contains($r->url(), 'auth-userid=445566') && $r['domain-name'] === 'myshop.in' && $r['plan-id'] === '1758' && $r['customer-id'] === '778899'
            && $r['noOfMonths'] === '1' && $r['invoice-option'] === 'NoInvoice' && json_decode($r['additional-param-json'], true) === ['no_of_accounts' => '3']);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'eelite'));
        $this->assertSame('mx1.titan.email', $service->providerData('dns.0.value'));
        $this->assertTrue(collect($this->telegram())->contains(fn ($t) => str_contains($t, 'Email activated automatically: myshop.in')));
        Mail::assertSent(EmailServiceReady::class, fn ($m) => $m->hasTo($service->user->email));

        // Titan has no mailbox call: the client adds mailboxes in the Titan admin through a fresh one-use sign-in link.
        $page = $this->actingAs($service->user)->get(route('dashboard.services.show', $service))->assertOk()
            ->assertSee('Your business email')->assertSee('Open webmail')->assertSee('Email admin (add mailboxes)')->assertSee('mx1.titan.email');
        $this->assertStringNotContainsString('ResellerClub', $page->getContent());
        $this->assertStringNotContainsString('one-use-abc', $page->getContent());
        $this->post(route('dashboard.services.email-admin', $service))->assertRedirect('https://app.titan.email/sso?token=one-use-abc');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'GET' && str_contains($r->url(), 'titanmailindia/order/987654/sso-url'));
        $this->actingAs(User::factory()->create())->post(route('dashboard.services.email-admin', $service))->assertNotFound();
    }

    public function test_low_balance_holds_the_order_and_alerts_the_team_but_not_the_client(): void
    {
        $this->configure();
        $this->balance = 50;
        $service = $this->buyEmail()->fresh();

        $this->assertSame(['pending', 'paid'], [$service->status, \App\Models\Order::find($service->order_id)->status]);
        $this->assertNull($service->provider_order_id);
        $this->assertStringContainsString('balance is too low', $service->provisioning_error);
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_contains($r->url(), 'titanmailindia/order'));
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
        $this->assertSame(['active', 'active'], [$service->fresh()->status, \App\Models\Order::find($service->order_id)->status]);
        $this->assertSame('987654', $service->fresh()->provider_order_id);
    }

    public function test_google_workspace_waits_for_funds_then_is_bought_and_its_order_accepts_itself(): void
    {
        HostingPlan::where('group', 'workspace')->update(['server_module' => 'gworkspace', 'server_package' => '42']);
        $this->configure();
        $this->balance = 50;
        $service = $this->buyEmail('workspace-business', 'annually')->fresh();
        $this->assertSame(['pending', 'paid'], [$service->status, \App\Models\Order::find($service->order_id)->status]);
        $this->assertTrue(collect($this->telegram())->contains(fn ($t) => str_contains($t, 'Add ResellerClub funds: myshop.in')));
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'gapps/in/add.json'));

        $this->balance = 90000; // funds added, then Retry
        $this->actingAs($this->admin)->post(route('admin.settings.email-provider.balance'), ['retry' => '1'])->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'gapps/in/add.json') && $r['domain-name'] === 'myshop.in' && (string) $r['months'] === '12' && (string) $r['plan-id'] === '42' && (string) $r['no-of-accounts'] === '3');
        $service->refresh();
        $this->assertSame(['active', 'active', '445500', 'admin@myshop.in'], [$service->status, \App\Models\Order::find($service->order_id)->status, $service->provider_order_id, $service->username]);
        Mail::assertSent(EmailServiceReady::class);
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

        $this->post(route('admin.orders.status', $service->order_id), ['action' => 'accept'])->assertSessionHas('status'); // by hand: accept first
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
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_contains($r->url(), 'titanmailindia/order?') && $r['customer-id'] === '31337');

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

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PATCH' && str_contains($r->url(), 'titanmailindia/order/987654/tenure/1?')
            && str_contains($r->url(), 'invoice-option=NoInvoice') && str_contains($r->url(), 'api-key='));
    }

    public function test_a_mailbox_imported_from_whmcs_is_found_at_resellerclub_by_its_domain_and_never_bought_again(): void
    {
        $this->configure();
        $client = User::factory()->create();
        $service = Service::create(['user_id' => $client->id, 'plan_slug' => 'email-starter', 'group' => 'email', 'cycle' => 'monthly', 'status' => 'active',
            'domain' => 'txtore.com', 'currency' => 'INR', 'recurring_amount' => 99, 'username' => 'support@txtore.com', 'legacy_whmcs_service_id' => 13095]);

        $page = $this->actingAs($this->admin)->get(route('admin.services.show', $service))->assertOk()
            ->assertSee('Find at ResellerClub')->assertSee('imported from WHMCS')->assertDontSee('Buy at ResellerClub now');

        // Even when asked, a live imported service is never bought again.
        $this->post(route('admin.services.action', $service), ['action' => 'provision'])->assertRedirect();
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_contains($r->url(), '/order'));

        $this->post(route('admin.services.email-find', $service))->assertRedirect()->assertSessionHas('status');
        $service->refresh();
        $this->assertSame('555123', (string) $service->provider_order_id);
        $this->assertSame(['titan', 'titanmailglobal'], [$service->providerData('module'), $service->providerData('product')]);
        $this->assertSame('mx1.titan.email', $service->providerData('dns')[0]['value']);
        $this->assertSame('Active', $service->providerData('details')['currentstatus']);
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://httpapi.com/restapi/product/titanmailindia?') && str_contains($r->url(), 'domain-name=txtore.com'));
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() !== 'GET' && str_contains($r->url(), 'httpapi.com'));
        $this->get(route('admin.services.show', $service))->assertOk()->assertSee('Fetch again from ResellerClub')->assertSee('2 (1 used)');
        $this->assertStringNotContainsString(self::KEY, (string) session('status'));
    }

    public function test_finding_reports_what_resellerclub_said_when_nothing_matches(): void
    {
        $this->configure(['resellerclub_sandbox' => '1']);
        $service = Service::create(['user_id' => User::factory()->create()->id, 'plan_slug' => 'email-starter', 'group' => 'email', 'cycle' => 'monthly',
            'status' => 'active', 'domain' => 'nowhere.in', 'currency' => 'INR', 'recurring_amount' => 99, 'legacy_whmcs_service_id' => 13096]);

        $this->actingAs($this->admin)->post(route('admin.services.email-find', $service))->assertRedirect()->assertSessionHas('error');
        $this->assertStringContainsString('Test mode is on', (string) session('error'));
        $this->assertNull($service->fresh()->provider_order_id);
    }
}