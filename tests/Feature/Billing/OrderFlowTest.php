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
use App\Services\Billing\TaxCalculator;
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
        Http::fake(['web1.example.net:2087/*' => Http::response(['metadata' => ['result' => $result, 'reason' => $result ? 'OK' : 'No space'], 'data' => []]), '*' => Http::response('', 404)]);
    }

    private function fund(User $client, float $amount): void
    {
        app(WalletService::class)->topUp($client, User::factory()->create(['role' => 'billing']), $amount, 'INR', 'upi', 'UTR'.random_int(1000, 999999));
    }

    private function planLine(): string
    {
        return (string) collect(session('cart.items'))->search(fn ($item) => ($item['type'] ?? null) === 'plan');
    }

    public function test_account_passwords_need_twelve_characters_letters_and_numbers_everywhere(): void
    {
        $this->get(route('register'))->assertOk()->assertSee('data-password-checklist="f-password"', false)
            ->assertSee('data-rule="letter"', false)->assertSee('data-rule="number"', false)->assertSee('12 characters or more');

        $user = User::factory()->billedIn('27')->create();
        $this->actingAs($user)->get(route('dashboard.account'))->assertOk()->assertSee('data-password-checklist="f-new-password"', false);
        foreach (['short2026ab', 'onlylettersherenow', '123456789012345'] as $bad) {
            $this->put(route('dashboard.account.password'), ['current_password' => 'password', 'password' => $bad, 'password_confirmation' => $bad])
                ->assertSessionHasErrorsIn('password', ['password']);
        }
        $this->put(route('dashboard.account.password'), ['current_password' => 'password', 'password' => 'twelvechars1', 'password_confirmation' => 'twelvechars1'])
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

    public function test_tax_inside_a_price_adds_up_for_every_amount(): void
    {
        $tax = app(TaxCalculator::class);
        foreach (['27', '29'] as $state) {
            $regime = $tax->regime('IN', $state);
            for ($paise = 101; $paise < 250000; $paise += 1237) {
                $t = $tax->inclusive($paise / 100, $regime);
                $this->assertEqualsWithDelta($paise / 100, $t['subtotal'] + $t['cgst'] + $t['sgst'] + $t['igst'], 0.001);
                $this->assertEqualsWithDelta($t['subtotal'] * 0.18, $t['tax'], 0.021);
            }
        }
        $this->assertEquals(100.0, $tax->inclusive(100, $tax->regime('US', null))['subtotal']);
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
        $this->assertSame(['675.00', '572.03', '102.97'], [$invoice->total, $invoice->subtotal, $invoice->igst]);
        $this->assertEqualsWithDelta(572.03, (float) $invoice->items()->sum('amount'), 0.001);
        $this->assertEquals(0.0, (float) $user->fresh()->wallet_balance);
        $this->assertEquals(675.0, (float) $invoice->payments()->sole()->amount);
        $this->assertEquals(675.0, (float) $invoice->order->total);
        $this->assertEquals(796.5, (float) $online->fresh()->total); // the other one is untouched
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

            return $m->hasTo($user->email) && str_contains($text, 'Sub total:') && str_contains($text, 'Status: Paid') && str_contains($text, now()->format('d/m/Y'));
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
        $service->forceFill(['server_id' => $server->id, 'status' => 'active'])->save();
        $this->whmAnswers();
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.services.show', $service))->assertOk()->assertSee('Create account')->assertSee('No control panel account exists');
        $this->post(route('admin.services.action', $service), ['action' => 'provision'])->assertSessionHas('status');
        $service->refresh();
        $this->assertSame(['myshop', 'active', $server->id], [$service->username, $service->status, $service->server_id]);

        // Once built, it is never created twice.
        $this->assertTrue(app(Provisioner::class)->create($service));
        Http::assertSentCount(1);
        $this->get(route('admin.services.show', $service))->assertOk()->assertDontSee('No control panel account exists');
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
