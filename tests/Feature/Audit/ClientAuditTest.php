<?php

namespace Tests\Feature\Audit;

use App\Models\{Domain, Invoice, Payment, Quote, Service, Ticket, User};
use App\Services\Client\Notifications;
use App\Support\MailHtml;
use Illuminate\Support\Facades\{Http, Mail};
use Tests\Feature\Billing\BillingTestCase;

/** Client area and email defects found in the night audit of 2026-12-31: each test states the right behaviour. */
class ClientAuditTest extends BillingTestCase
{
    private User $u;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->u = User::factory()->billedIn()->create(['name' => 'Asha Rao']);
        $this->actingAs($this->u);
    }

    private function service(array $a = []): Service
    {
        return Service::create($a + ['user_id' => $this->u->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'monthly', 'domain' => 'example-shop.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 100, 'next_due_at' => now()->addMonth()]);
    }

    private function domain(array $a = []): Domain
    {
        return Domain::create($a + ['user_id' => $this->u->id, 'name' => 'example-shop.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 699, 'expires_at' => now()->addYear()]);
    }

    private function invoice(array $a = [], string $kind = 'custom'): Invoice
    {
        $i = Invoice::create($a + ['user_id' => $this->u->id, 'status' => 'unpaid', 'type' => 'tax', 'currency' => 'INR', 'tax_type' => 'none', 'tax_rate' => 0, 'subtotal' => 1000, 'total' => 1000, 'billing' => ['name' => 'Asha Rao'], 'due_at' => today()]);
        $i->items()->create(['kind' => $kind, 'description' => 'Website work', 'amount' => 1000]);

        return $i->fresh();
    }

    private function text(string $html): string
    {
        return preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('#<(script|style)[^>]*>.*?</\1>#s', '', $html))));
    }

    private function brokenMail(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]]);
        Mail::purge('smtp');
    }

    public function test_login_with_emailed_code_survives_a_mail_failure(): void
    {
        $this->u->forceFill(['email_two_factor_at' => now()])->save();
        auth()->logout();
        $this->brokenMail();
        $this->assertLessThan(500, $this->post(route('login.store'), ['email' => $this->u->email, 'password' => 'password'])->status());
    }

    public function test_resend_of_signup_code_survives_a_mail_failure(): void
    {
        $this->u->forceFill(['email_verified_at' => null])->save();
        $this->brokenMail();
        $this->assertLessThan(500, $this->post(route('verify-email.resend'))->status());
    }

    public function test_dashboard_renew_list_leaves_out_domains_that_cannot_be_renewed(): void
    {
        foreach (range(1, 5) as $n) {
            $this->domain(['name' => "old{$n}.in", 'status' => 'expired', 'expires_at' => now()->subYears(2)->addDays($n)]);
        }
        $this->domain(['name' => 'soon.in', 'expires_at' => now()->addDays(3)]);
        $list = $this->get(route('dashboard'))->viewData('renewable')->pluck('name')->all();
        $this->assertSame(['soon.in'], $list);
    }

    public function test_dashboard_renew_button_of_a_paid_renewal(): void
    {
        $this->domain(['pending_action' => 'renew', 'expires_at' => now()->addDays(3)]);
        $this->assertCount(0, $this->get(route('dashboard'))->viewData('renewable'));
    }

    public function test_bell_does_not_ask_to_renew_a_paid_renewal(): void
    {
        $this->domain(['pending_action' => 'renew', 'expires_at' => now()->subDays(2)]);
        $this->assertStringNotContainsString('Renew it before then', app(Notifications::class)->for($this->u)->pluck('text')->implode(' '));
    }

    public function test_bell_text_of_a_domain_already_past_its_date(): void
    {
        $this->domain(['expires_at' => now()->subHours(3)]);
        $this->assertDoesNotMatchRegularExpression('/ago\. Renew it before then/', app(Notifications::class)->for($this->u)->pluck('text')->implode(' '));
    }

    public function test_emailed_two_step_counts_as_on(): void
    {
        $this->u->forceFill(['email_two_factor_at' => now()])->save();
        $bell = app(Notifications::class)->for($this->u->fresh())->pluck('text')->implode(' ');
        $page = $this->text($this->actingAs($this->u->fresh())->get(route('dashboard.account'))->getContent());
        $this->assertStringNotContainsString('two-factor', $bell);
    }

    public function test_draft_quote_is_not_shown_and_cannot_be_accepted(): void
    {
        $q = Quote::create(['number' => 'Q-1', 'user_id' => $this->u->id, 'subject' => 'Draft work', 'status' => 'draft', 'currency' => 'INR', 'tax_type' => 'intra', 'tax_rate' => 18, 'subtotal' => 100, 'cgst' => 9, 'sgst' => 9, 'igst' => 0, 'total' => 118, 'items' => [['description' => 'Work', 'amount' => 100]], 'valid_until' => today()->addWeek()]);
        $listed = str_contains($this->get(route('dashboard.quotes'))->getContent(), 'Q-1');
        $this->post(route('dashboard.quotes.accept', $q));
        $this->assertSame([false, 'draft'], [$listed, $q->fresh()->status]);
    }

    public function test_declined_quote_stays_declined(): void
    {
        $q = Quote::create(['number' => 'Q-2', 'user_id' => $this->u->id, 'subject' => 'Work', 'status' => 'declined', 'currency' => 'INR', 'tax_type' => 'none', 'tax_rate' => 0, 'subtotal' => 100, 'total' => 100, 'items' => [['description' => 'Work', 'amount' => 100]], 'valid_until' => today()->subWeek()]);
        $this->assertStringContainsString('Declined', $this->text($this->get(route('dashboard.quotes.show', $q))->getContent()));
    }

    public function test_refunded_invoice_does_not_say_due(): void
    {
        $i = $this->invoice(['status' => 'refunded', 'paid_at' => now()->subWeek(), 'number' => '1', 'due_at' => today()->subMonth()]);
        $due = 'Due '.$i->due_at->format('j M Y');
        $this->assertStringNotContainsString($due, $this->text($this->get(route('dashboard.invoices.show', $i))->getContent()));
    }

    public function test_dashboard_refunded_invoice_does_not_say_due(): void
    {
        $i = $this->invoice(['status' => 'refunded', 'paid_at' => now()->subWeek(), 'number' => '1', 'due_at' => today()->subMonth()]);
        $this->assertStringNotContainsString('Due '.$i->due_at->format('j M Y'), $this->text($this->get(route('dashboard'))->getContent()));
    }

    private function partPaid(array $a = []): Invoice
    {
        $i = $this->invoice($a + ['legacy_whmcs_invoice_id' => 77]);
        Payment::create(['invoice_id' => $i->id, 'gateway' => 'whmcs', 'gateway_payment_id' => 'whmcs-1', 'currency' => 'INR', 'amount' => 600, 'status' => 'captured']);

        return $i->fresh();
    }

    public function test_receipt_of_a_part_paid_invoice(): void
    {
        $i = $this->partPaid(['status' => 'paid', 'paid_at' => now()]);
        Payment::create(['invoice_id' => $i->id, 'gateway' => 'razorpay', 'gateway_payment_id' => 'pay_X', 'currency' => 'INR', 'amount' => 400, 'status' => 'captured']);
        $t = (new \App\Mail\PaymentReceipt($i->fresh()))->render();
        $this->assertStringNotContainsString("Transaction ID: pay_X\nAmount paid: ₹1,000.00", html_entity_decode($t));
    }

    public function test_invoice_mail_of_a_part_paid_invoice_says_what_is_left(): void
    {
        $this->assertStringContainsString('400.00', html_entity_decode((new \App\Mail\InvoiceMail($this->partPaid()))->render()));
    }

    public function test_reminder_due_today_reads_right(): void
    {
        Mail::fake();
        $t = (new \App\Mail\InvoiceReminder($this->invoice(['due_at' => today()]), 'reminder', 0))->render();
        $this->assertStringNotContainsString('in 0 days', $t);
    }

    public function test_deleted_plan_is_not_the_largest(): void
    {
        $s = $this->service(['plan_slug' => 'whmcs-old', 'group' => 'other']);
        $this->assertStringNotContainsString('on the largest plan', $this->text($this->get(route('dashboard.services.show', $s))->getContent()));
    }

    public function test_scheduled_downgrade_is_not_the_largest(): void
    {
        $s = $this->service(['pending_plan_slug' => 'shared-starter']);
        $this->assertStringNotContainsString('on the largest plan', $this->text($this->get(route('dashboard.services.show', $s))->getContent()));
    }

    public function test_suspended_without_invoice_is_not_told_to_pay_it(): void
    {
        $s = $this->service(['status' => 'suspended', 'suspension_reason' => 'Spam', 'username' => 'asha', 'server_id' => \App\Models\Server::create(['name' => 'S', 'module' => 'cpanel', 'hostname' => 's.example.test', 'username' => 'root', 'credentials' => 'k', 'is_active' => true])->id]);
        $t = $this->text($this->get(route('dashboard.services.show', $s))->getContent());
        $this->assertStringNotContainsString('Pay the open invoice', $t);
    }

    public function test_personal_signup_with_a_hidden_wrong_tax_id(): void
    {
        auth()->logout();
        Mail::fake();
        $r = $this->post(route('register.store'), ['account_type' => 'personal', 'name' => 'Asha', 'company' => '', 'tax_id' => 'a b*', 'email' => 'asha@gmail.com', 'phone_country' => 'IN', 'phone' => '9876543210', 'password' => 'Str0ng#Pass99x', 'password_confirmation' => 'Str0ng#Pass99x']);
        $r->assertSessionDoesntHaveErrors();
    }

    public function test_string_nameservers_do_not_break_the_next_page(): void
    {
        $d = $this->domain();
        $this->from(route('dashboard.domains.show', $d))->put(route('dashboard.domains.nameservers', $d), ['ns' => 'x']);
        $r = $this->get(route('dashboard.domains.show', $d));
        $this->assertLessThan(500, $r->status());
    }

    public function test_dashes_in_a_staff_reply_do_not_lose_text(): void
    {
        $html = MailHtml::fromText("Dear Ravi,\n\nFirst part.\n\n--\nRestart the mail app after this step.\n\nRegards,\n".config('ambition.brand'), 'x');
        $this->assertStringContainsString('Restart the mail app', $html);
    }

    public function test_gst_totals_are_a_details_table(): void
    {
        $plain = MailHtml::fromText("Dear Ravi,\n\nSub total: 100.00 INR\nTotal: 100.00 INR\n\nBye", "x");
        $this->assertStringContainsString("font-weight:700;color:#0F172A\">Total</td>", $plain);
        $gst = MailHtml::fromText("Dear Ravi,\n\nSub total: 100.00 INR\n18.00% GST: 18.00 INR\nTotal: 118.00 INR\n\nBye", "x");
        $this->assertStringContainsString("font-weight:700;color:#0F172A\">Total</td>", $gst);
    }

    public function test_ticket_of_a_service_that_moved_away_has_no_dead_link(): void
    {
        $s = $this->service(['user_id' => User::factory()->create()->id]);
        $t = Ticket::create(['user_id' => $this->u->id, 'service_id' => $s->id, 'number' => '55', 'department' => 'support', 'subject' => 'Help', 'priority' => 'normal', 'status' => 'open', 'last_reply_at' => now()]);
        $this->get(route('dashboard.services.show', $s))->assertNotFound();
        $this->assertStringNotContainsString(route('dashboard.services.show', $s), $this->get(route('dashboard.tickets.show', $t))->getContent());
    }

    public function test_server_page_does_not_link_the_old_owners_ticket(): void
    {
        $old = User::factory()->create();
        $s = $this->service(['plan_slug' => 'vps-dev-in-launch', 'group' => 'vps', 'ip_address' => '192.0.2.9', 'username' => 'root', 'password' => 'x', 'provider_data' => ['vps' => ['port' => 22]]]);
        $t = Ticket::create(['user_id' => $old->id, 'service_id' => $s->id, 'number' => '56', 'department' => 'support', 'subject' => 'VPS login details for x', 'priority' => 'normal', 'status' => 'open', 'last_reply_at' => now()]);
        $r = $this->get(route('dashboard.servers.show', $s));
        $r->assertOk();
        $this->assertStringNotContainsString(route('dashboard.tickets.show', $t), $r->getContent());
    }

    public function test_dates_shown_in_indian_time(): void
    {
        $d = $this->domain(['registered_at' => '2026-06-30 20:00:00', 'expires_at' => '2027-06-30 20:00:00']); // 1 July 01:30 IST
        $t = (new \App\Mail\DomainPurchased($d, 'register', 1))->render();
        $this->assertStringContainsString('1 July 2026', $t);
    }

    public function test_services_list_words_the_billing_of_a_one_time_service(): void
    {
        $this->service(['cycle' => 'onetime', 'next_due_at' => null]);
        $this->assertStringNotContainsString('billed every', $this->text($this->get(route('dashboard.services'))->getContent()));
    }

    public function test_a_web_address_in_a_ticket_subject_is_not_mailed(): void
    {
        app('mailer')->getSymfonyTransport()->flush();
        Mail::to('a@example.test')->send(new \App\Mail\MassMailMessage('Problem on https://example.com/x today', "Dear Asha,\n\nText"));
        $this->assertStringNotContainsString('https://', app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getSubject());
    }
}
