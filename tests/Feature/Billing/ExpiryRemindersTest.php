<?php

namespace Tests\Feature\Billing;

use App\Mail\ExpiryReminderMail;
use App\Mail\PaymentReceipt;
use App\Models\Domain;
use App\Models\ExpiryReminder;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\ExpiryReminders;
use App\Services\Mail\EmailTemplateManager;
use App\Services\Provisioning\Provisioner;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/** Owner 2026-12-28: expiry emails on fixed days, never an automatic renewal invoice, contact support after payment. */
class ExpiryRemindersTest extends BillingTestCase
{
    private const DUE = '2027-03-20';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        Http::fake();
        Mail::fake();
    }

    private function domain(User $user, array $attrs = []): Domain
    {
        return Domain::create($attrs + ['user_id' => $user->id, 'name' => 'myshop.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR',
            'recurring_amount' => 699, 'auto_renew' => true, 'expires_at' => Carbon::parse(self::DUE.' 18:00')]);
    }

    private function service(User $user, array $attrs = []): Service
    {
        return Service::create($attrs + ['user_id' => $user->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually',
            'domain' => 'myshop.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 1200,
            'activated_at' => Carbon::parse(self::DUE)->subYear(), 'next_due_at' => Carbon::parse(self::DUE.' 09:30')]);
    }

    /** Runs the daily job twice on every day from $from to $to days around the date. @return array<int, list<string>> day => subjects */
    private function everyDay(int $from, int $to): array
    {
        $log = [];
        for ($d = $from; $d <= $to; $d++) {
            $this->travelTo(Carbon::parse(self::DUE.' 04:30')->addDays($d));
            $before = Mail::queued(ExpiryReminderMail::class)->count();
            $this->artisan('renewals:send-reminders')->assertSuccessful();
            $this->artisan('renewals:send-reminders')->assertSuccessful();
            $new = Mail::queued(ExpiryReminderMail::class)->slice($before);
            if ($new->isNotEmpty()) {
                $log[$d] = $new->map(fn ($m) => $m->mailSubject)->values()->all();
            }
        }

        return $log;
    }

    public function test_a_domain_gets_one_mail_on_each_day_of_the_schedule_and_no_invoice(): void
    {
        $user = User::factory()->billedIn()->create();
        $this->domain($user);
        $brand = config('ambition.brand');

        $this->assertSame([
            -15 => ["Your Domain Name is expiring - Please renew at {$brand}"],
            -7 => ["Your Domain Name is expiring - Please renew at {$brand}"],
            -1 => ["Your Domain Name is expiring - Please renew at {$brand}"],
            1 => ["Your Domain Name is Expired - Please Renew at {$brand}"],
            5 => ["Your Domain Name will be Deleted Soon - Please contact {$brand} support"],
        ], $this->everyDay(-20, 20));

        $this->assertSame(0, Invoice::count());
        $this->assertSame([15, 7, 1, -1, -5], ExpiryReminder::orderBy('id')->pluck('stage')->all());
        $mails = Mail::queued(ExpiryReminderMail::class)->values();
        foreach ([[0, 'in 15 days'], [1, 'in 7 days'], [2, 'tomorrow'], [3, 'has expired and will be deleted soon'], [4, 'will be deleted soon']] as [$i, $words]) {
            $this->assertTrue($mails[$i]->hasTo($user->email));
            $text = $mails[$i]->render();
            $this->assertStringContainsString('Dear '.e($user->name).',', $text);
            $this->assertStringContainsString($words, $text);
            $this->assertStringContainsString('myshop.in', $text);
            $this->assertStringContainsString('20 Mar 2027', $text);
            $this->assertStringContainsString('contact our support team or our sales team', $text);
            $this->assertStringContainsString('It is mandatory', $text);
            $this->assertStringNotContainsString('{{', $text);
            $this->assertStringNotContainsString('http', $text);
        }
    }

    public function test_other_services_get_mails_5_and_1_day_before_and_1_day_after(): void
    {
        $user = User::factory()->billedIn()->create();
        $service = $this->service($user);
        $vps = $this->service($user, ['plan_slug' => 'no-such-vps', 'group' => 'vps', 'domain' => null, 'cycle' => 'monthly']);

        $log = $this->everyDay(-20, 20);
        $this->assertSame([-5, -1, 1], array_keys($log));
        $this->assertSame([2, 2, 2], array_values(array_map('count', $log)));
        $this->assertSame(0, Invoice::count());
        $this->assertSame(['active', 'active'], [$service->fresh()->status, $vps->fresh()->status]);

        $first = Mail::queued(ExpiryReminderMail::class)->first()->render();
        $this->assertStringContainsString('going to be terminated', $first);
        $this->assertStringContainsString($service->name(), $first);
        $this->assertStringContainsString('has expired. It is going to be terminated and will be deleted soon', Mail::queued(ExpiryReminderMail::class)->last()->render());
    }

    public function test_a_renewed_item_starts_again_and_a_missed_day_sends_only_the_latest_mail(): void
    {
        $domain = $this->domain(User::factory()->billedIn()->create());
        $this->assertSame([-15, -7], array_keys($this->everyDay(-15, -6)));

        // Renewed: nothing more for the old date, the new date starts at 15 days.
        $domain->forceFill(['expires_at' => $domain->expires_at->copy()->addYear()])->save();
        $this->assertSame([], $this->everyDay(-5, 10));
        $this->travelTo(Carbon::parse(self::DUE.' 04:30')->addYear()->subDays(15));
        $this->artisan('renewals:send-reminders');
        $this->assertSame(3, ExpiryReminder::count());

        // Server down until 4 days before: only the 7-day mail, once.
        $this->travelTo(Carbon::parse(self::DUE.' 04:30')->addYear()->subDays(4));
        $this->artisan('renewals:send-reminders');
        // The registrar moves the date by a day: still the same expiry.
        $domain->forceFill(['expires_at' => $domain->expires_at->copy()->addDay()])->save();
        $this->artisan('renewals:send-reminders');
        $this->assertSame([15, 7, 15, 7], ExpiryReminder::orderBy('id')->pluck('stage')->all());
    }

    public function test_who_never_gets_a_mail(): void
    {
        $this->travelTo(Carbon::parse(self::DUE.' 04:30')->subDays(5));
        $user = User::factory()->billedIn()->create();
        $closed = User::factory()->billedIn()->create();
        $closed->forceFill(['status' => 'closed'])->save();
        $this->domain($closed, ['name' => 'closed.in']);
        $this->domain($user, ['name' => 'cancelled.in', 'status' => 'cancelled']);
        $this->domain($user, ['name' => 'paid.in', 'pending_action' => 'renew']);
        $this->domain($user, ['name' => 'old.in', 'status' => 'expired', 'expires_at' => now()->subDays(60)]);
        $this->service($user, ['status' => 'cancelled']);
        $this->service($user, ['status' => 'suspended', 'suspension_reason' => 'Abuse']);
        $this->artisan('renewals:send-reminders')->assertSuccessful();
        Mail::assertNothingOutgoing();

        // Suspended for non-payment still hears from us; a switched-off template sends and records nothing.
        $this->service($user, ['status' => 'suspended', 'suspension_reason' => Provisioner::OVERDUE_REASON]);
        $templates = app(EmailTemplateManager::class);
        $templates->save('service_expiring', 'x', 'y', false);
        $this->artisan('renewals:send-reminders')->assertSuccessful();
        $this->assertSame(0, ExpiryReminder::count());
        $templates->reset('service_expiring');
        $this->artisan('renewals:send-reminders', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, ExpiryReminder::count());
        $this->artisan('renewals:send-reminders')->assertSuccessful();
        $this->assertSame(1, ExpiryReminder::count());
    }

    public function test_admin_page_switches_and_whmcs_clients(): void
    {
        $this->travelTo(Carbon::parse(self::DUE.' 04:30')->subDays(7));
        $user = User::factory()->billedIn()->create();
        $this->domain($user);
        $this->domain($user, ['name' => 'imported.in', 'legacy_whmcs_domain_id' => 77]);
        $this->domain($user, ['name' => 'gone.in', 'expires_at' => now()->subDays(9)]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->artisan('renewals:send-reminders');
        $this->assertSame(['myshop.in'], ExpiryReminder::pluck('item_name')->all());

        $this->actingAs($user)->get(route('admin.renewals'))->assertNotFound();
        $this->actingAs($user)->put(route('admin.renewals.update'), ['enabled' => '1', 'whmcs' => '1'])->assertNotFound();
        $support = User::factory()->create(['role' => 'support']);
        $this->actingAs($support)->put(route('admin.renewals.update'), ['enabled' => '0'])->assertForbidden();

        $this->actingAs($admin)->get(route('admin.renewals'))->assertOk()
            ->assertSee('myshop.in')->assertSee('7 days before')->assertSee('imported.in')->assertSee('Not sent (WHMCS client)')->assertDontSee('gone.in');
        $this->get(route('admin.renewals', ['view' => 'expired']))->assertOk()->assertSee('gone.in')->assertDontSee('imported.in');
        $this->get(route('admin.renewals', ['view' => 'sent', 'q' => 'myshop']))->assertOk()->assertSee($user->email);
        $this->get(route('admin.renewals', ['q' => 'imported']))->assertOk()->assertSee('imported.in')->assertDontSee('myshop.in');

        $this->put(route('admin.renewals.update'), ['whmcs' => '1'])->assertRedirect(route('admin.renewals'));
        $this->assertFalse(app(ExpiryReminders::class)->enabled());
        $this->artisan('renewals:send-reminders');
        $this->assertSame(1, ExpiryReminder::count());

        $this->put(route('admin.renewals.update'), ['enabled' => '1', 'whmcs' => '1']);
        $this->artisan('renewals:send-reminders');
        $this->assertSame(['imported.in', 'myshop.in'], ExpiryReminder::orderBy('item_name')->pluck('item_name')->all());
    }

    public function test_renew_makes_the_invoice_and_tells_the_client_to_contact_support_after_payment(): void
    {
        $this->travelTo(Carbon::parse(self::DUE.' 04:30')->subDays(7));
        $user = User::factory()->billedIn()->create();
        $domain = $this->domain($user);
        $service = $this->service($user);
        $this->actingAs($user);
        $ask = 'After payment, please contact our support team.';
        $done = 'Now please contact our support team.';

        $this->get(route('dashboard.domains.renew.form', $domain))->assertOk()->assertSee($ask);
        $this->get(route('dashboard.services'))->assertOk()->assertSee($ask);
        $this->get(route('dashboard.services.show', $service))->assertOk()->assertSee($ask);
        $this->assertSame(0, Invoice::count());

        $this->post(route('dashboard.domains.renew', $domain), ['years' => 1])->assertRedirect();
        $this->post(route('dashboard.services.renew', $service))->assertRedirect();
        $this->assertSame(2, Invoice::count());
        foreach (Invoice::all() as $invoice) {
            $this->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertSee($ask)->assertDontSee($done);
            $this->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);
            $this->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertSee($done)->assertSee('Support WhatsApp')->assertSee('It is mandatory');
            $this->assertStringContainsString('Please contact our support team now. It is mandatory', (new PaymentReceipt($invoice->fresh()))->render());
        }

        // A combined payment with a renewal in it says it too; a new order does not.
        $other = $this->service($user, ['domain' => 'two.in']);
        $third = $this->service($user, ['domain' => 'three.in']);
        app(BillingService::class)->renewService($other);
        app(BillingService::class)->renewService($third);
        $this->post(route('dashboard.invoices.pay-all'));
        $this->assertTrue(Invoice::where('type', 'mass_pay')->sole()->paysRenewal());
    }
}
