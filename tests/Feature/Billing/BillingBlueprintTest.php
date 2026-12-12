<?php

namespace Tests\Feature\Billing;

use App\Mail\InvoiceReminder;
use App\Mail\OverdueRenewalsAlert;
use App\Models\AuditLog;
use App\Models\CronRun;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Admin\StaffNotifications;
use App\Services\Billing\BillingService;
use App\Services\Billing\WalletService;
use App\Services\Pricing\PricingService;
use App\Services\Provisioning\Provisioner;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Owner's billing rules (blueprint 5.1 / 5.2): proforma renewal invoice 10 days before the due date with reminder 1,
 * reminders at 5 and 3 days, suspension + staff alert on the due date, tax invoice number only on payment, wallet
 * top-ups only with a unique transaction ID and an audit row.
 */
class BillingBlueprintTest extends BillingTestCase
{
    private const DUE = '2027-01-20';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'billing.renewal_invoice_days' => 10,
            'billing.reminder_days' => [10, 5, 3],
            'billing.automation.suspend_after_days' => 0,
            'admin.require_two_factor' => false,
            'notify.telegram.token' => '123456:TESTTOKEN',
            'notify.telegram.chat_ids' => '-1001234567890',
            'notify.telegram.domain_chat_ids' => '',
            'notify.sales_emails' => 'sales@example.test',
            'ambition.contact.billing_email' => 'billing@example.test',
        ]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        Mail::fake();
    }

    private function at(string $date, string $time = '03:00'): void
    {
        $this->travelTo(Carbon::parse("{$date} {$time}"));
    }

    private function service(User $user, array $attrs = []): Service
    {
        return Service::create($attrs + [
            'user_id' => $user->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually',
            'domain' => 'myshop.in', 'status' => 'active', 'currency' => 'INR',
            'recurring_amount' => app(PricingService::class)->quote('shared-plus', 'annually', 'INR')['renewal'],
            'activated_at' => Carbon::parse(self::DUE)->subYear(), 'next_due_at' => Carbon::parse(self::DUE.' 09:30'),
        ]);
    }

    private function cron(string ...$commands): void
    {
        foreach ($commands as $command) {
            $this->artisan($command)->assertSuccessful();
        }
    }

    /** @return list<string> kinds of the reminder emails queued so far, in order */
    private function kinds(): array
    {
        return Mail::queued(InvoiceReminder::class)->map(fn (InvoiceReminder $m) => $m->kind)->values()->all();
    }

    private function billingStaff(): User
    {
        return User::factory()->create(['role' => 'billing']);
    }

    public function test_proforma_renewal_invoice_ten_days_before_then_reminders_at_five_and_three_days(): void
    {
        $user = User::factory()->billedIn()->create();
        $service = $this->service($user);

        // 11 days before: nothing yet.
        $this->at('2027-01-09');
        $this->cron('billing:generate-renewals', 'billing:send-reminders');
        $this->assertSame(0, Invoice::count());
        Mail::assertNothingQueued();

        // Exactly 10 days before: proforma invoice, due on the service's due date, with reminder 1.
        $this->at('2027-01-10');
        $this->cron('billing:generate-renewals', 'billing:send-reminders', 'billing:generate-renewals', 'billing:send-reminders');
        $invoice = Invoice::sole();
        $this->assertNull($invoice->number);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame(self::DUE, $invoice->due_at->toDateString());
        $this->assertSame(10, $invoice->reminder_stage);
        $this->assertSame(['raised'], $this->kinds());
        Mail::assertQueued(InvoiceReminder::class, fn (InvoiceReminder $m) => $m->hasTo($user->email) && $m->invoice->is($invoice) && $m->daysLeft === 10);
        $this->assertStringStartsWith('Proforma P-', $invoice->displayNumber());

        $this->actingAs($user)->get(route('dashboard.invoices.show', $invoice))->assertOk()
            ->assertSee('Proforma invoice')->assertDontSee('Tax invoice');

        // The mail itself: amount, due date, pay link, brand.
        $mail = Mail::queued(InvoiceReminder::class)->first();
        $text = $mail->render();
        $this->assertStringContainsString(app(PricingService::class)->format((float) $invoice->total, 'INR', 2), $text);
        $this->assertStringContainsString('20 Jan 2027', $text);
        $this->assertStringNotContainsString('http', $text); // no links in emails (owner, 2026-12-12)
        $this->assertStringContainsString('open Invoices', $text);
        $this->assertStringContainsString('suspended on the due date', $text);

        // 6 days before: nothing.
        $this->at('2027-01-14');
        $this->cron('billing:send-reminders');
        $this->assertSame(['raised'], $this->kinds());

        // 5 days before, the cron run twice: one reminder.
        $this->at('2027-01-15');
        $this->cron('billing:send-reminders');
        $this->at('2027-01-15', '15:00');
        $this->cron('billing:send-reminders');
        $this->assertSame(['raised', 'reminder'], $this->kinds());

        $this->at('2027-01-16');
        $this->cron('billing:send-reminders');
        $this->assertSame(['raised', 'reminder'], $this->kinds());

        // 3 days before: the final "pay now" reminder, once.
        $this->at('2027-01-17');
        $this->cron('billing:send-reminders', 'billing:send-reminders');
        $this->assertSame(['raised', 'reminder', 'final'], $this->kinds());
        $this->assertSame(3, $invoice->fresh()->reminder_stage);
        $this->assertSame([10, 5, 3], array_column($invoice->fresh()->reminders_sent, 'stage'));
        $this->assertStringStartsWith('Final reminder', Mail::queued(InvoiceReminder::class)->last()->envelope()->subject);

        // The day before the due date: no more reminders, and nothing suspended yet.
        $this->at('2027-01-19');
        $this->cron('billing:send-reminders', 'billing:process-overdue');
        $this->assertSame(['raised', 'reminder', 'final'], $this->kinds());
        $this->assertSame('active', $service->fresh()->status);
        $this->assertSame(['ok'], CronRun::where('command', 'billing:send-reminders')->pluck('status')->unique()->values()->all());
    }

    public function test_a_missed_day_catches_up_with_the_latest_reminder_only(): void
    {
        $user = User::factory()->billedIn()->create();
        $this->service($user);

        $this->at('2027-01-10');
        $this->cron('billing:generate-renewals');
        $this->assertSame(['raised'], $this->kinds());

        // The cron did not run on the 15th or 17th: on the 18th only the final reminder goes out.
        $this->at('2027-01-18');
        $this->cron('billing:send-reminders', 'billing:send-reminders');
        $this->assertSame(['raised', 'final'], $this->kinds());
        $this->assertSame(3, Invoice::sole()->reminder_stage);
    }

    public function test_an_invoice_raised_early_by_the_client_gets_one_reminder_when_the_window_opens(): void
    {
        $user = User::factory()->billedIn()->create();
        $service = $this->service($user);

        // "Renew now" a month ahead: due on the service's due date, no reminder yet.
        $this->at('2026-12-20');
        $invoice = app(BillingService::class)->renewService($service);
        $this->assertSame(self::DUE, $invoice->due_at->toDateString());
        $this->cron('billing:send-reminders', 'billing:generate-renewals');
        Mail::assertNothingQueued();
        $this->assertSame(1, Invoice::count());

        // First cron run inside the window is 4 days before: one reminder (the 5-day one), not 10 + 5.
        $this->at('2027-01-16');
        $this->cron('billing:generate-renewals', 'billing:send-reminders');
        $this->assertSame(['reminder'], $this->kinds());
        $this->assertSame(5, $invoice->fresh()->reminder_stage);
    }

    public function test_unpaid_on_the_due_date_suspends_the_service_and_alerts_staff_once(): void
    {
        $user = User::factory()->billedIn()->create();
        $service = $this->service($user);
        $domain = Domain::create([
            'user_id' => $user->id, 'name' => 'myshop.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR',
            'recurring_amount' => 699, 'auto_renew' => true, 'expires_at' => Carbon::parse(self::DUE.' 18:00'),
        ]);

        $this->at('2027-01-10');
        $this->cron('billing:generate-renewals');
        $this->assertSame(2, Invoice::count());
        $domainInvoice = $domain->openInvoice();
        $this->assertSame(self::DUE, $domainInvoice->due_at->toDateString());
        $this->assertNull($domainInvoice->number);

        // On the due date, run twice.
        $this->at(self::DUE, '02:40');
        $this->cron('billing:send-reminders', 'billing:process-overdue', 'billing:process-overdue');

        $service->refresh();
        $this->assertSame('suspended', $service->status);
        $this->assertSame(Provisioner::OVERDUE_REASON, $service->suspension_reason);
        $this->assertSame('active', $domain->fresh()->status); // domains are never suspended

        // Staff: one Telegram message naming both, one email to sales + billing, the bell for billing staff.
        $telegram = Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), 'api.telegram.org'));
        $this->assertCount(1, $telegram);
        $text = $telegram->first()[0]['text'];
        $this->assertStringContainsString('2 unpaid renewals reached the due date', $text);
        $this->assertStringContainsString('Suspended:', $text);
        $this->assertStringContainsString('Domain renewal unpaid: myshop.in', $text);
        Mail::assertQueued(OverdueRenewalsAlert::class, 1);
        Mail::assertQueued(OverdueRenewalsAlert::class, fn ($m) => $m->hasTo('sales@example.test') && $m->hasTo('billing@example.test') && count($m->rows) === 2);
        $this->assertSame(2, AuditLog::where('action', 'invoice.overdue_alerted')->count());

        $bell = app(StaffNotifications::class)->for($this->billingStaff())->pluck('text')->implode(' | ');
        $this->assertStringContainsString('2 unpaid renewals reached the due date', $bell);

        // Client: one overdue notice per invoice; the service one says it is suspended.
        $overdue = Mail::queued(InvoiceReminder::class)->filter(fn (InvoiceReminder $m) => $m->kind === 'overdue');
        $this->assertCount(2, $overdue);
        $this->assertTrue($overdue->contains(fn (InvoiceReminder $m) => $m->suspended && $m->invoice->is($service->openInvoice('renew_service'))));
        $this->assertTrue($overdue->contains(fn (InvoiceReminder $m) => ! $m->suspended && $m->invoice->is($domainInvoice)));

        // The next day: nothing repeated.
        $this->at('2027-01-21');
        $this->cron('billing:process-overdue');
        $this->assertCount(1, Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), 'api.telegram.org')));
        Mail::assertQueued(OverdueRenewalsAlert::class, 1);
        $this->assertCount(2, Mail::queued(InvoiceReminder::class)->filter(fn (InvoiceReminder $m) => $m->kind === 'overdue'));
    }

    public function test_paid_before_the_due_date_is_never_suspended_and_becomes_a_tax_invoice(): void
    {
        $user = User::factory()->billedIn()->create();
        $service = $this->service($user);

        $this->at('2027-01-10');
        $this->cron('billing:generate-renewals');
        $invoice = Invoice::sole();

        $this->at('2027-01-17', '01:00');
        $this->actingAs($user)->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);
        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertMatchesRegularExpression('#^AH/2026-27/\d{5}$#', (string) $invoice->number);
        $this->actingAs($user)->get(route('dashboard.invoices.show', $invoice))->assertOk()
            ->assertSee('Tax invoice')->assertSee($invoice->number)->assertDontSee('Proforma invoice');

        // No reminder for a paid invoice, no suspension on the old due date, no staff alert.
        $this->cron('billing:send-reminders');
        $this->at(self::DUE, '02:40');
        $this->cron('billing:generate-renewals', 'billing:send-reminders', 'billing:process-overdue');
        $this->assertSame(['raised'], $this->kinds());
        $this->assertSame('active', $service->fresh()->status);
        $this->assertTrue($service->fresh()->next_due_at->isSameDay(Carbon::parse(self::DUE)->addYear()));
        Http::assertNothingSent();
        Mail::assertNotQueued(OverdueRenewalsAlert::class);
        $this->assertSame(1, Invoice::count());
    }

    public function test_manual_renewal_of_a_lapsed_service_is_due_today(): void
    {
        $user = User::factory()->billedIn()->create();
        $service = $this->service($user, ['status' => 'suspended', 'next_due_at' => Carbon::parse('2027-01-05')]);

        $this->at('2027-01-08');
        $invoice = app(BillingService::class)->renewService($service);
        $this->assertSame('2027-01-08', $invoice->due_at->toDateString());

        // A new order keeps the usual payment window.
        $this->assertSame(7, config('billing.due_days'));
    }

    public function test_wallet_top_up_needs_a_unique_transaction_id_and_is_audited(): void
    {
        $client = User::factory()->billedIn()->create();
        $staff = $this->billingStaff();
        $this->actingAs($staff);
        $post = fn (array $data) => $this->post(route('admin.clients.wallet', $client), $data + ['amount' => 1500, 'currency' => 'INR', 'method' => 'upi']);

        $post(['action' => 'topup'])->assertSessionHasErrors('reference');
        $post(['action' => 'topup', 'reference' => '   '])->assertSessionHasErrors('reference');
        $this->assertSame(0, WalletTransaction::count());

        $post(['action' => 'topup', 'reference' => 'UTR-778899'])->assertSessionHasNoErrors();
        // Same payment again, in other case / with spaces: refused.
        $post(['action' => 'topup', 'reference' => ' utr-778899 '])->assertSessionHasErrors('reference');
        $this->assertEquals(1500.0, (float) $client->fresh()->wallet_balance);

        // The unique key holds even if the pre-check is bypassed (two staff at the same moment).
        try {
            app(WalletService::class)->topUp(User::factory()->billedIn()->create(), $staff, 100, 'INR', 'bank', 'Utr-778899');
            $this->fail('Duplicate transaction ID was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reference', $e->errors());
        }

        // A credit adjustment puts money in the wallet too: it needs a reference.
        $post(['action' => 'credit', 'note' => 'Goodwill'])->assertSessionHasErrors('reference');
        $post(['action' => 'credit', 'note' => 'Goodwill', 'reference' => 'TICKET-42'])->assertSessionHasNoErrors();

        $line = WalletTransaction::where('source', 'topup')->sole();
        $this->assertSame(['UTR-778899', 'UTR-778899', $staff->id], [$line->reference, $line->topup_key, $line->staff_id]);
        $audit = AuditLog::where('action', 'wallet.topup')->sole();
        $this->assertSame($staff->id, $audit->user_id);
        $this->assertSame('UTR-778899', $audit->meta['reference']);
        $this->assertSame('upi', $audit->meta['method']);
        $this->assertEquals(1500, $audit->meta['amount']);
        $this->assertSame('TICKET-42', AuditLog::where('action', 'wallet.adjustment')->sole()->meta['reference']);
    }
}
