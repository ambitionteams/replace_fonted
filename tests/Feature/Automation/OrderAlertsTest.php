<?php

namespace Tests\Feature\Automation;

use App\Mail\OrderReceived;
use App\Models\AuditLog;
use App\Models\CronRun;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Notify\NotifySettings;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

/** New-order and payment alerts (Telegram + sales / domain-team mail) and the "paid but not active" reminders. */
class OrderAlertsTest extends BillingTestCase
{
    private const TOKEN = '123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsawQ';

    private bool $telegramDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'notify.telegram.token' => self::TOKEN,
            'notify.telegram.chat_ids' => '-1001234567890',
            'notify.telegram.domain_chat_ids' => '',
            'notify.sales_emails' => 'sales-team@example.com',
            'notify.domain_emails' => 'domains@example.com',
            'notify.reminder_minutes' => 30,
        ]);
        Mail::fake();
        Http::fake([
            'api.telegram.org/*' => fn () => $this->telegramDown
                ? Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], 400)
                : Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
            '*/domain/ownsite*' => Http::response(['ldhName' => 'ownsite.in']), // each client owns theirs already
            '*' => Http::response('', 404),
        ]);
    }

    /** Checks out the cart with the test gateway; optionally pays. Returns the order. */
    private function order(bool $withDomain = false, bool $pay = true): Order
    {
        $user = $this->withPlanInCart(User::factory()->billedIn('29')->create(['name' => 'Asha <Rao>']));
        $planDomain = $this->planDomains('ownsite'.(Order::count() ?: '').'.in');
        if ($withDomain) {
            $this->post(route('cart.add'), ['type' => 'domain', 'domain' => 'myshop.in', 'action' => 'register']);
            $planDomain = [collect(session('cart.items'))->search(fn ($item) => ($item['type'] ?? null) === 'plan') => 'myshop.in'];
        }
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $planDomain])->assertSessionHasNoErrors();
        if ($pay) {
            $this->post(route('invoices.test.complete', Invoice::latest('id')->first()), ['outcome' => 'success']);
        }

        return Order::latest('id')->firstOrFail();
    }

    private function telegramMessages(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->filter(fn (HttpRequest $r) => str_contains($r->url(), 'api.telegram.org'))
            ->map(fn (HttpRequest $r) => $r['text'])->values()->all();
    }

    public function test_new_order_alerts_the_team_on_telegram_and_mails_sales_only(): void
    {
        $order = $this->order(pay: false);

        $messages = $this->telegramMessages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('New order: '.$order->number, $messages[0]);
        $this->assertStringContainsString('Unpaid', $messages[0]);
        $this->assertStringContainsString('Asha &lt;Rao&gt;', $messages[0]); // escaped for parse_mode HTML
        $this->assertStringContainsString(route('admin.orders.show', $order), html_entity_decode($messages[0])); // Orders module: the alert opens the order
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'api.telegram.org/bot'.self::TOKEN.'/sendMessage')
            && $r['chat_id'] === '-1001234567890' && $r['parse_mode'] === 'HTML');

        Mail::assertQueued(OrderReceived::class, fn (OrderReceived $m) => $m->hasTo('sales-team@example.com') && $m->audience === 'sales' && $m->kind === 'new');
        Mail::assertNotQueued(OrderReceived::class, fn (OrderReceived $m) => $m->audience === 'domains');
        $this->assertNotNull($order->alerted_at);

        // Paying it sends the payment alert once, even if the payment is reported again.
        $this->post(route('invoices.test.complete', Invoice::first()), ['outcome' => 'success']);
        $this->post(route('invoices.test.complete', Invoice::first()), ['outcome' => 'success']);
        $messages = $this->telegramMessages();
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('Order paid: '.$order->number, $messages[1]);
        Mail::assertQueued(OrderReceived::class, fn (OrderReceived $m) => $m->kind === 'paid' && $m->audience === 'sales');
    }

    public function test_domain_orders_also_mail_the_domain_team_with_the_domain_and_years(): void
    {
        $this->order(withDomain: true, pay: false);

        Mail::assertQueued(OrderReceived::class, function (OrderReceived $m) {
            return $m->hasTo('domains@example.com') && $m->audience === 'domains'
                && $m->summary['domains'][0]['name'] === 'myshop.in' && $m->summary['domains'][0]['action'] === 'register'
                && $m->summary['domains'][0]['years'] === 1;
        });
        $mail = collect(Mail::queued(OrderReceived::class))->first(fn ($m) => $m->audience === 'domains');
        $body = $mail->render();
        $this->assertStringContainsString('myshop.in: register, 1 year', $body);
        $this->assertStringContainsString(config('ambition.brand'), $body);
        $this->assertStringContainsString('myshop.in (register, 1 yr)', $this->telegramMessages()[0]);
    }

    public function test_paid_order_not_active_is_reminded_every_30_minutes_until_active(): void
    {
        $order = $this->order();
        $service = Service::where('order_id', $order->id)->firstOrFail();
        $service->forceFill(['provisioning_error' => '2026-12-09 10:00 create: No active cpanel server with free capacity.'])->save();
        $sent = fn () => count($this->telegramMessages());
        $afterPayment = $sent();

        $this->artisan('orders:remind-pending')->assertSuccessful();
        $this->assertSame($afterPayment, $sent(), 'no reminder right after the payment alert');

        $this->travel(31)->minutes();
        $this->artisan('orders:remind-pending')->assertSuccessful();
        $this->assertSame($afterPayment + 1, $sent());
        $last = $this->telegramMessages()[$afterPayment];
        $this->assertStringContainsString('Reminder: '.$order->number.' is paid but not active', $last);
        $this->assertStringContainsString('setup failed', $last);
        $this->assertSame(1, $order->fresh()->reminder_count);

        $this->travel(10)->minutes();
        $this->artisan('orders:remind-pending')->assertSuccessful();
        $this->assertSame($afterPayment + 1, $sent(), 'not again within 30 minutes');

        $this->travel(25)->minutes();
        $this->artisan('orders:remind-pending')->assertSuccessful();
        $this->assertSame($afterPayment + 2, $sent());

        $order->fresh()->forceFill(['status' => 'active', 'accepted_at' => now()])->save(); // accepted by staff
        $service->forceFill(['provisioning_error' => null, 'status' => 'active'])->save(); // staff fixed it: active
        $this->travel(40)->minutes();
        $this->artisan('orders:remind-pending')->assertSuccessful();
        $this->assertSame($afterPayment + 2, $sent(), 'stops once everything is active');
        $this->assertTrue(CronRun::where('command', 'orders:remind-pending')->where('status', 'ok')->exists());
    }

    public function test_unpaid_orders_are_not_reminded_and_many_due_orders_are_batched(): void
    {
        $this->order(pay: false);
        $this->travel(2)->hours();
        $this->artisan('orders:remind-pending')->assertSuccessful();
        $this->assertCount(1, $this->telegramMessages()); // the new-order alert only

        config(['notify.reminder_batch' => 1]);
        foreach ([$this->order(), $this->order()] as $order) {
            Service::where('order_id', $order->id)->update(['status' => 'pending']);
        }
        $before = count($this->telegramMessages());
        $this->travel(31)->minutes();
        $this->artisan('orders:remind-pending')->assertSuccessful();
        $messages = $this->telegramMessages();
        $this->assertCount($before + 1, $messages);
        $this->assertStringContainsString('2 paid orders are waiting for activation', end($messages));
    }

    public function test_without_a_token_nothing_is_sent_and_nothing_fails(): void
    {
        config(['notify.telegram.token' => null]);

        $order = $this->order();
        Service::where('order_id', $order->id)->update(['status' => 'pending']);
        $this->travel(1)->hours();
        $this->artisan('orders:remind-pending')->assertSuccessful();

        $this->assertSame([], $this->telegramMessages());
        Mail::assertQueued(OrderReceived::class); // email still goes to sales
    }

    public function test_telegram_failure_is_audited_without_the_token(): void
    {
        $this->telegramDown = true;

        $this->order(pay: false);

        $log = AuditLog::where('action', 'notify.telegram_failed')->firstOrFail();
        $this->assertStringContainsString('chat not found', json_encode($log->meta));
        $this->assertStringNotContainsString(self::TOKEN, json_encode($log->meta));
    }

    public function test_settings_save_the_token_encrypted_and_never_show_it(): void
    {
        config(['admin.require_two_factor' => false, 'notify.telegram.token' => null]);
        $admin = User::factory()->create(['role' => 'admin']);
        $token = '987654321:AAFakeTokenForTestsOnly_abcdefghijkl';

        $this->actingAs($admin)->put(route('admin.settings.alerts'), [
            'telegram_bot_token' => $token,
            'telegram_chat_ids' => '-1009876543210, @ahorders',
            'notify_sales_emails' => 'a@example.com, b@example.com',
            'notify_domain_emails' => 'dns@example.com',
            'order_reminder_minutes' => 15,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $stored = SiteSetting::find('telegram_bot_token')->value;
        $this->assertNotSame($token, $stored);
        $this->assertStringNotContainsString($token, SiteSetting::pluck('value')->implode(' '));

        $page = $this->get(route('admin.settings'))->assertOk()->assertSee('Order alerts')->assertSee('@ahorders');
        $page->assertDontSee($token)->assertDontSee($stored)->assertDontSee('AAFakeToken');

        $settings = app(NotifySettings::class);
        $this->assertSame($token, $settings->token());
        $this->assertSame(['a@example.com', 'b@example.com'], $settings->salesEmails());
        $this->assertSame(15, $settings->reminderMinutes());

        // Blank keeps the token; invalid lists are refused.
        $this->put(route('admin.settings.alerts'), ['telegram_bot_token' => '', 'order_reminder_minutes' => 30, 'notify_sales_emails' => 'not-an-email'])
            ->assertSessionHasErrorsIn('alerts', ['notify_sales_emails']);
        $this->put(route('admin.settings.alerts'), ['telegram_bot_token' => '', 'telegram_chat_ids' => '@ahorders', 'order_reminder_minutes' => 30])->assertSessionHasNoErrors();
        $this->assertSame($token, app(NotifySettings::class)->token());

        // Test message goes to the saved chats with the saved token.
        $this->post(route('admin.settings.alerts.test'))->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'bot'.$token.'/sendMessage') && $r['chat_id'] === '@ahorders');
    }

    public function test_domain_waiting_for_the_domain_team_is_reminded_in_its_chat_too(): void
    {
        config(['notify.telegram.domain_chat_ids' => '-1005550001']);
        $order = $this->order(withDomain: true);
        Domain::where('order_id', $order->id)->update(['status' => 'pending']); // manual registration
        $this->travel(31)->minutes();
        $this->artisan('orders:remind-pending')->assertSuccessful();

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'api.telegram.org') && $r['chat_id'] === '-1005550001'
            && str_contains($r['text'], 'Reminder: '.$order->number) && str_contains($r['text'], 'myshop.in: register, 1 year'));
    }

    public function test_dashboard_lists_paid_orders_awaiting_activation(): void
    {
        $order = $this->order();
        Service::where('order_id', $order->id)->update(['status' => 'pending']);
        config(['admin.require_two_factor' => false]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Awaiting activation')->assertSee($order->number);
    }

    public function test_admin_can_send_smtp_test_email(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'boss@example.com']);

        $this->actingAs($admin)->post(route('admin.settings.alerts.test-mail'))
            ->assertRedirect(route('admin.settings').'#order-alerts')
            ->assertSessionHas('status');

        Mail::assertSentCount(1);
        Mail::assertSent(\Illuminate\Mail\Mailable::class, fn ($mail) => $mail->hasTo('sales-team@example.com'));
        $this->assertTrue(AuditLog::where('action', 'settings.smtp_tested')->exists());
    }
}
