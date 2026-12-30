<?php

namespace Tests\Feature\Admin;

use App\Mail\EmailVerificationCode;
use App\Mail\MassMailMessage;
use App\Models\AuditLog;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Service;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\Mail\EmailTemplateManager;
use App\Support\Audit;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

class Milestone3CommunicationAndPdfTest extends BillingTestCase
{
    private function admin(): User
    {
        $role = StaffRole::where('slug', 'administrator')->first();

        return User::factory()->create(['role' => 'admin', 'staff_role_id' => $role?->id]);
    }

    private function sales(): User
    {
        $role = StaffRole::where('slug', 'sales')->firstOrFail();

        return User::factory()->create(['role' => $role->legacyRole(), 'staff_role_id' => $role->id]);
    }

    public function test_log_sent_email_records_outgoing_mail_and_redacts_otp_codes(): void
    {
        config(['mail.default' => 'array']);
        $client = User::factory()->billedIn()->create(['email' => 'otp.client@example.com']);

        Mail::raw('Hello from billing, your invoice is ready.', function ($msg) use ($client) {
            $msg->to($client->email)->subject('Invoice update');
        });
        Mail::to($client->email)->send(new EmailVerificationCode($client, '987654'));

        $this->assertSame(2, EmailLog::where('user_id', $client->id)->count());

        $otpLog = EmailLog::where('user_id', $client->id)->latest('id')->first();
        $this->assertNotNull($otpLog);
        $this->assertStringNotContainsString('987654', $otpLog->body);
        $this->assertStringContainsString('[redacted]', $otpLog->body);
    }

    public function test_client_show_displays_emails_and_activity_tabs_and_staff_can_resend(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $sales = $this->sales();
        $client = User::factory()->billedIn()->create(['name' => 'Priya Nair']);

        $log = EmailLog::create([
            'user_id' => $client->id,
            'to_email' => strtolower($client->email),
            'subject' => 'Your tax invoice #AH/2026-27/00010',
            'body' => 'Attached is your GST invoice summary.',
            'mailable' => 'OrderConfirmation',
            'status' => 'sent',
            'created_at' => now(),
        ]);
        $this->actingAs($admin);
        Audit::log('client.note_checked', $client, ['ok' => true]);

        $this->get(route('admin.clients.show', $client))
            ->assertOk()
            ->assertSee('Emails')
            ->assertSee(route('admin.clients.log', $client))
            ->assertSee('Your tax invoice #AH/2026-27/00010')
            ->assertDontSee('client.note_checked');
        $this->get(route('admin.clients.log', $client))->assertOk()->assertSee('Client note checked')->assertSee('Your tax invoice #AH/2026-27/00010');

        // Sales lacks clients.edit / tickets.reply
        $this->actingAs($sales)->post(route('admin.clients.emails.resend', [$client, $log]))->assertForbidden();

        // Admin resends logged email
        $this->actingAs($admin)->post(route('admin.clients.emails.resend', [$client, $log]))
            ->assertRedirect(route('admin.clients.show', $client).'#emails')
            ->assertSessionHas('status');

        Mail::assertQueued(MassMailMessage::class, 1);
        $this->assertSame(2, EmailLog::where('user_id', $client->id)->count());
        $this->assertTrue(AuditLog::where('action', 'client.email_resent')->exists());
    }

    public function test_admin_email_template_editor_updates_renders_tests_and_resets(): void
    {
        Mail::fake();
        $admin = $this->admin();

        $this->actingAs(User::factory()->create(['role' => 'client']))
            ->get(route('admin.email-templates'))->assertNotFound();
        $this->actingAs($this->sales())
            ->get(route('admin.email-templates'))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.email-templates'))
            ->assertOk()
            ->assertSee('Order Confirmation')
            ->assertSee('Invoice Upcoming / Reminder');

        $this->put(route('admin.email-templates.update', 'invoice_reminder'), [
            'subject' => 'Custom Due Notice: {{invoice_number}}',
            'body' => "Hello {{client_name}},\nPlease pay {{total}} by {{due_date}}.",
            'is_active' => '1',
        ])->assertRedirect(route('admin.email-templates.edit', 'invoice_reminder'));

        $this->assertDatabaseHas('email_templates', ['slug' => 'invoice_reminder', 'subject' => 'Custom Due Notice: {{invoice_number}}']);

        $rendered = app(EmailTemplateManager::class)->render('invoice_reminder', [
            'invoice_number' => 'AH/2026-27/00077',
            'client_name' => 'Ravi Kumar',
            'total' => 'INR 999.00',
            'due_date' => '25 Dec 2026',
        ]);
        $this->assertSame('Custom Due Notice: AH/2026-27/00077', $rendered['subject']);
        $this->assertStringContainsString('Hello Ravi Kumar', $rendered['body']);

        // Send test preview to current admin
        $this->post(route('admin.email-templates.test', 'invoice_reminder'))
            ->assertRedirect(route('admin.email-templates.edit', 'invoice_reminder'))
            ->assertSessionHas('status');
        Mail::assertQueued(MassMailMessage::class, 1);

        // Reset back to built-in default
        $this->post(route('admin.email-templates.reset', 'invoice_reminder'))
            ->assertRedirect(route('admin.email-templates.edit', 'invoice_reminder'));
        $this->assertNull(EmailTemplate::where('slug', 'invoice_reminder')->first());
    }

    public function test_admin_mass_mail_filters_clients_and_queues_personalized_emails(): void
    {
        Mail::fake();
        $admin = $this->admin();

        $inrVpsClient = User::factory()->billedIn()->create(['name' => 'Rohan Sharma', 'wallet_currency' => 'INR']);
        Service::create([
            'user_id' => $inrVpsClient->id, 'plan_slug' => 'kvm-4', 'group' => 'vps', 'cycle' => 'monthly',
            'domain' => 'vps1.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 999,
        ]);

        $inactiveClient = User::factory()->billedIn()->create(['name' => 'Inactive Client', 'status' => 'inactive']);
        Service::create([
            'user_id' => $inactiveClient->id, 'plan_slug' => 'kvm-4', 'group' => 'vps', 'cycle' => 'monthly',
            'domain' => 'vps2.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 999,
        ]);

        $usdClient = User::factory()->billedAbroad()->create(['name' => 'Global User', 'wallet_currency' => 'USD']);
        Service::create([
            'user_id' => $usdClient->id, 'plan_slug' => 'starter', 'group' => 'shared', 'cycle' => 'monthly',
            'domain' => 'shared.com', 'status' => 'active', 'currency' => 'USD', 'recurring_amount' => 10,
        ]);

        $this->actingAs($admin);

        $this->get(route('admin.mass-mail', ['status' => 'active', 'group' => 'vps', 'currency' => 'INR']))
            ->assertOk()
            ->assertSee('Rohan Sharma')
            ->assertDontSee('Inactive Client')
            ->assertDontSee('Global User');

        $this->post(route('admin.mass-mail.send'), [
            'status' => 'active',
            'group' => 'vps',
            'currency' => 'INR',
            'subject' => 'Scheduled KVM maintenance for {{client_number}}',
            'body' => 'Hello {{client_name}}, node maintenance is scheduled tonight.',
        ])->assertRedirect()->assertSessionHas('status');

        Mail::assertQueued(MassMailMessage::class, 1);
        Mail::assertQueued(MassMailMessage::class, fn (MassMailMessage $m) => str_contains($m->mailBody, 'Hello Rohan Sharma'));

        $this->assertTrue(EmailLog::where('user_id', $inrVpsClient->id)->where('mailable', 'MassMail')->exists());
        $this->assertFalse(EmailLog::where('user_id', $usdClient->id)->where('mailable', 'MassMail')->exists());
        $this->assertTrue(AuditLog::where('action', 'mail.mass_sent')->exists());
    }

    public function test_direct_pdf_gst_invoice_downloads_for_client_and_admin_and_isolates_other_clients(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->billedIn()->create(['company' => 'Acme Hosting LLP']);
        $other = User::factory()->billedIn()->create();

        $invoice = Invoice::create([
            'user_id' => $owner->id,
            'type' => 'tax',
            'number' => 'AH/2026-27/00123',
            'status' => 'paid',
            'currency' => 'INR',
            'tax_type' => 'intra',
            'tax_rate' => 18,
            'subtotal' => 1000,
            'cgst' => 90,
            'sgst' => 90,
            'igst' => 0,
            'total' => 1180,
            'place_of_supply' => 'Maharashtra (27)',
            'billing' => [
                'name' => $owner->name, 'company' => 'Acme Hosting LLP',
                'address' => ['100 MG Road', 'Mumbai, Maharashtra 400001'], 'email' => $owner->email,
                'client_number' => $owner->client_number, 'gstin' => '27AAPFU0939F1ZV',
            ],
            'due_at' => now(),
            'paid_at' => now(),
        ]);
        $invoice->items()->create([
            'kind' => 'new_service', 'description' => 'Cloud Starter Hosting (1 month)', 'sac' => '998315', 'amount' => 1000,
        ]);
        Payment::create([
            'invoice_id' => $invoice->id, 'gateway' => 'razorpay', 'gateway_payment_id' => 'pay_pdf_001',
            'currency' => 'INR', 'amount' => 1180, 'status' => 'captured',
        ]);

        config(['ambition.gstin' => '27AAPFU0939F1ZV']);

        // Other client gets 404
        $this->actingAs($other)->get(route('dashboard.invoices.pdf', $invoice))->assertNotFound();

        // Owner downloads valid %PDF-1.4 document containing invoice & tax breakdown text
        $clientPdf = $this->actingAs($owner)->get(route('dashboard.invoices.pdf', $invoice))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->getContent();

        $this->assertStringStartsWith('%PDF-1.4', $clientPdf);
        $this->assertStringContainsString('AH/2026-27/00123', $clientPdf);
        $this->assertStringContainsString('1,180.00 INR', $clientPdf);
        $this->assertStringContainsString('Acme Hosting LLP', $clientPdf);

        // Admin downloads same PDF via admin.invoices.pdf
        $adminPdf = $this->actingAs($admin)->get(route('admin.invoices.pdf', $invoice))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->getContent();

        $this->assertStringStartsWith('%PDF-1.4', $adminPdf);
        $this->assertStringContainsString('Tax invoice #AH/2026-27/00123', $adminPdf);
    }
}
