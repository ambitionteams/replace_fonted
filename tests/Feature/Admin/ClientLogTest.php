<?php

namespace Tests\Feature\Admin;

use App\Mail\ExpiryReminderMail;
use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use App\Observers\ClientChangeObserver;
use App\Services\Support\TicketService;
use App\Support\Audit;
use Tests\Feature\Billing\BillingTestCase;

/** The log of a client and of all clients (owner 2026-12-28): emails, reminders, tickets, invoices, renewals, changes. */
class ClientLogTest extends BillingTestCase
{
    private User $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false, 'mail.default' => 'array']);
        $this->client = User::factory()->billedIn()->create(['name' => 'Asha Rao', 'phone' => '+919800000001']);
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Ravi Staff']);
    }

    private function log(array $query = [])
    {
        return $this->actingAs($this->admin)->get(route('admin.clients.log', ['user' => $this->client] + $query))->assertOk();
    }

    public function test_the_log_shows_changes_invoices_mails_tickets_and_the_renewal(): void
    {
        $service = Service::create(['user_id' => $this->client->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually', 'domain' => 'asha.in',
            'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 1200, 'activated_at' => now()->subYear(), 'next_due_at' => now()->addDays(5)]);
        $due = $service->next_due_at;

        // Staff make and email an invoice; the client changes their phone, opens a ticket, staff answer; the invoice is paid.
        $this->actingAs($this->admin)->post(route('admin.invoices.store'), ['user_id' => $this->client->id, 'currency' => 'INR', 'due_at' => today()->addDays(7)->toDateString(),
            'services' => [$service->id], 'send' => '1'])->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $this->actingAs($this->client);
        $this->client->update(['phone' => '+919800000002']);
        $ticket = app(TicketService::class)->open($this->client, 'support', 'Site is slow', 'Please check');
        $this->actingAs($this->admin)->post(route('admin.tickets.reply', $ticket), ['body' => 'Fixed now', 'status' => 'answered']);
        $this->actingAs($this->client)->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);

        $page = $this->log();
        foreach (['Invoice '.$invoice->fresh()->displayNumber().' created', 'Ravi Staff', 'Email sent: Invoice', 'Phone: +919800000001 → +919800000002', 'Asha Rao (client)',
            "Ticket #{$ticket->number} opened", "Ticket #{$ticket->number}: staff replied", 'Invoice '.$invoice->fresh()->displayNumber().' paid',
            'Next due date: '.$due->format('j M Y').' → '.$due->copy()->addYear()->format('j M Y')] as $words) {
            $page->assertSee($words);
        }
        $this->assertSame($this->admin->id, EmailLog::where('mailable', 'InvoiceMail')->sole()->sent_by_id);
        $page->assertViewHas('to', null)->assertDontSee('>Reset<', false);
        $this->log(['type' => 'tickets'])->assertSee('Site is slow')->assertDontSee('Phone:');
        $this->log(['type' => 'changes'])->assertSee('Phone:')->assertDontSee('Site is slow');
        $this->log(['from' => today()->addDays(2)->toDateString()])->assertSee('Nothing recorded here');
        foreach (array_keys(\App\Services\Audit\ActivityLog::TYPES) as $type) {
            $this->log(['type' => $type]);
        }

        // Everybody in one place, found by client.
        $other = User::factory()->create(['role' => 'client', 'name' => 'Other Person']);
        $other->update(['city' => 'Pune city']);
        $this->get(route('admin.activity'))->assertOk()->assertSee('City:')->assertSee('Site is slow');
        $this->get(route('admin.activity', ['q' => $this->client->email]))->assertOk()->assertSee('Site is slow')->assertDontSee('Other Person');
    }

    public function test_reminders_are_counted_with_their_dates(): void
    {
        foreach ([15, 7] as $i => $days) {
            EmailLog::create(['user_id' => $this->client->id, 'to_email' => $this->client->email, 'subject' => "Your domain expires in {$days} days", 'body' => 'Dear Asha Rao,',
                'mailable' => class_basename(ExpiryReminderMail::class), 'status' => 'sent', 'created_at' => now()->subDays($days)]);
        }
        $this->log(['type' => 'reminders'])->assertSee('Reminder emailed: Your domain expires in 15 days')->assertSee(now()->subDays(15)->timezone('Asia/Kolkata')->format('j M Y'))
            ->assertViewHas('summary', fn ($s) => $s['reminders'] === 2 && $s['last_reminder']->copy()->timezone('Asia/Kolkata')->isSameDay(now('Asia/Kolkata')->subDays(7)));
    }

    public function test_the_log_goes_on_to_older_pages_without_gaps(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            EmailLog::create(['user_id' => $this->client->id, 'to_email' => $this->client->email, 'subject' => "Mail no. {$i}.", 'body' => 'x', 'status' => 'sent', 'created_at' => now()->subHours($i)]);
        }
        $this->log(['type' => 'emails'])->assertSee('Mail no. 50.')->assertDontSee('Mail no. 51.');
        $this->log(['type' => 'emails', 'page' => 2])->assertSee('Mail no. 51.')->assertSee('Mail no. 60.')->assertDontSee('Mail no. 50.');
    }

    public function test_every_line_belongs_to_the_right_client_and_no_secret_is_written(): void
    {
        $domain = Domain::create(['user_id' => $this->client->id, 'name' => 'asha.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 700, 'expires_at' => now()->addDays(7)]);
        $this->actingAs($this->admin);
        Audit::log('domain.mapped', $domain);
        Audit::log('settings.updated');
        $this->assertSame([$this->client->id, null], [AuditLog::where('action', 'domain.mapped')->sole()->client_id, AuditLog::where('action', 'settings.updated')->sole()->client_id]);

        $before = AuditLog::count();
        $this->client->forceFill(['password' => bcrypt('x')])->save();
        $domain->update(['epp_code' => 'SECRET-EPP']);
        $this->admin->update(['name' => 'Ravi K']); // staff are not clients
        $this->assertSame($before, AuditLog::count());

        // The WHMCS sync and the registrar disagree about a date: the same line is not written every minute.
        auth()->logout();
        ClientChangeObserver::$via = 'WHMCS';
        foreach ([30, 7, 30, 7, 30] as $days) {
            $domain->update(['expires_at' => today()->addDays($days)]);
        }
        ClientChangeObserver::$via = null;
        $this->assertSame(2, AuditLog::where('action', 'domain.changed')->count());
        $this->log(['type' => 'domains'])->assertSee('WHMCS')->assertSee('Expiry date:');
    }

    public function test_who_may_open_it(): void
    {
        $this->actingAs($this->client)->get(route('admin.clients.log', $this->client))->assertNotFound();
        $this->get(route('admin.activity'))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'support']));
        $this->get(route('admin.clients.log', $this->client))->assertOk();
        $this->get(route('admin.activity'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.clients.show', $this->client))->assertOk()->assertSee(route('admin.clients.log', $this->client));
    }
}
