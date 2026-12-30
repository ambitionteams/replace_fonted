<?php

namespace Tests\Feature\Billing;

use App\Mail\MassMailMessage;
use App\Models\AuditLog;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\StaffRole;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\Mail;

class RefundsAndQuotesTest extends BillingTestCase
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

    public function test_partial_and_full_refunds_issue_gst_credit_notes_credit_wallet_and_download_pdfs(): void
    {
        $admin = $this->admin();
        $sales = $this->sales();
        $client = User::factory()->billedIn()->create(['wallet_currency' => 'INR', 'wallet_balance' => 0]);
        $other = User::factory()->billedIn()->create();

        $invoice = Invoice::create([
            'user_id' => $client->id,
            'type' => 'tax',
            'number' => 'AH/2026-27/00501',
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
            'billing' => ['gstin' => '27AAPFU0939F1ZV', 'name' => $client->name, 'email' => $client->email, 'client_number' => $client->client_number],
            'due_at' => now(),
            'paid_at' => now(),
        ]);
        config(['ambition.gstin' => '27AAPFU0939F1ZV']);

        // Sales lacks invoices.refund permission
        $this->actingAs($sales)->post(route('admin.invoices.refund', $invoice), [
            'amount' => 590, 'method' => 'wallet', 'reason' => 'Not allowed',
        ])->assertForbidden();

        // Admin issues 50% partial refund to client wallet -> INR 590.00 (500 + 45 + 45)
        $this->actingAs($admin)->post(route('admin.invoices.refund', $invoice), [
            'amount' => 590,
            'method' => 'wallet',
            'reason' => 'Downgrade credit',
        ])->assertRedirect()->assertSessionHas('status');

        $cn1 = CreditNote::sole();
        $this->assertStringStartsWith('CN/', $cn1->number);
        $this->assertSame('500.00', (string) $cn1->subtotal);
        $this->assertSame('45.00', (string) $cn1->cgst);
        $this->assertSame('45.00', (string) $cn1->sgst);
        $this->assertSame('590.00', (string) $cn1->total);

        $this->assertSame('partially_refunded', $invoice->fresh()->status);
        $this->assertSame('590.00', (string) $client->fresh()->wallet_balance);
        $this->assertSame(1, WalletTransaction::where('user_id', $client->id)->where('type', 'credit')->count());

        // Over-refund attempt rejected cleanly
        $this->post(route('admin.invoices.refund', $invoice), [
            'amount' => 600, 'method' => 'bank', 'reference' => 'UTR99', 'reason' => 'Too high',
        ])->assertSessionHasErrors('amount', null, 'refund');

        // Remaining INR 590 refunded via Bank NEFT -> invoice becomes refunded
        $this->post(route('admin.invoices.refund', $invoice), [
            'amount' => 590, 'method' => 'bank', 'reference' => 'NEFT-8877', 'reason' => 'Full cancellation',
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertSame('refunded', $invoice->fresh()->status);
        $this->assertSame(0.0, $invoice->fresh()->refundableRemaining());
        $this->assertSame(2, CreditNote::where('invoice_id', $invoice->id)->count());

        // PDF downloads (client owner + admin allowed, other client 404)
        $this->actingAs($other)->get(route('dashboard.invoices.credit-note.pdf', [$invoice, $cn1]))->assertNotFound();

        $clientPdf = $this->actingAs($client)->get(route('dashboard.invoices.credit-note.pdf', [$invoice, $cn1]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $clientPdf);
        $this->assertStringContainsString('GST CREDIT NOTE', $clientPdf);
        $this->assertStringContainsString($cn1->number, $clientPdf);

        $adminPdf = $this->actingAs($admin)->get(route('admin.invoices.credit-note.pdf', [$invoice, $cn1]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $adminPdf);
        $this->assertTrue(AuditLog::where('action', 'invoice.refunded')->exists());
    }

    public function test_admin_creates_sends_and_client_accepts_quote_into_gst_invoice(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $sales = $this->sales();
        $client = User::factory()->billedIn()->create(['name' => 'Karan Mehta']);
        $other = User::factory()->billedIn()->create();

        // Sales can view quotes index but cannot create quotes
        $this->actingAs($sales)->get(route('admin.quotes'))->assertOk();
        $this->actingAs($sales)->post(route('admin.quotes.store'), [])->assertForbidden();

        // Admin creates a quote and emails it
        $this->actingAs($admin)->post(route('admin.quotes.store'), [
            'user_id' => $client->id,
            'subject' => 'Managed KVM Cluster (Annual)',
            'valid_until' => now()->addDays(14)->toDateString(),
            'items' => [
                ['description' => 'KVM Node 16GB RAM (Annual)', 'sac' => '998315', 'amount' => 10000],
                ['description' => 'Managed Setup & Migration', 'sac' => '998315', 'amount' => 2000],
            ],
            'notes' => 'Priority onboarding included.',
            'send_now' => '1',
        ])->assertRedirect();

        $quote = Quote::sole();
        $this->assertSame('sent', $quote->status);
        $this->assertSame('12000.00', (string) $quote->subtotal);
        $this->assertSame('14160.00', (string) $quote->total); // 18% GST on 12,000
        Mail::assertQueued(MassMailMessage::class, 1);

        // Other client gets 404
        $this->actingAs($other)->get(route('dashboard.quotes.show', $quote))->assertNotFound();

        // Owner reviews quote and accepts -> converts to unpaid Proforma Invoice
        $this->actingAs($client)->get(route('dashboard.quotes.show', $quote))
            ->assertOk()
            ->assertSee('Managed KVM Cluster (Annual)')
            ->assertSee('Priority onboarding included.');

        $resp = $this->post(route('dashboard.quotes.accept', $quote));
        $invoice = Invoice::sole();
        $resp->assertRedirect(route('dashboard.invoices.show', $invoice));

        $this->assertSame('converted', $quote->fresh()->status);
        $this->assertSame($invoice->id, $quote->fresh()->invoice_id);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame('14160.00', (string) $invoice->total);
        $this->assertSame(2, $invoice->items()->count());

        // Repeat accept is idempotent
        $this->post(route('dashboard.quotes.accept', $quote))
            ->assertRedirect(route('dashboard.invoices.show', $invoice));
        $this->assertSame(1, Invoice::count());
    }

    /** QA 2026-12-30: the quote mail greets with Dear and says where to go, with no gap where a link was cut out. */
    public function test_the_quote_mail_reads_properly_without_a_link(): void
    {
        $client = User::factory()->billedIn()->create(['name' => 'Priya']);
        $quote = Quote::create(['number' => 'Q-2026-0099', 'user_id' => $client->id, 'subject' => 'Custom', 'status' => 'draft', 'currency' => 'INR', 'tax_type' => 'intra', 'tax_rate' => 18, 'subtotal' => 100, 'cgst' => 9, 'sgst' => 9, 'igst' => 0,
            'total' => 118, 'items' => [['description' => 'Work', 'sac' => '998315', 'amount' => 100]], 'valid_until' => today()->addDays(9)]);
        $this->actingAs($this->admin())->post(route('admin.quotes.send', $quote))->assertRedirect();
        $text = str_replace("\r", '', app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getTextBody());
        $this->assertStringStartsWith('Dear Priya,', $text);
        $this->assertStringContainsString("log in to your client area and open Quotes.\n\nRegards,", $text);
        $this->assertStringNotContainsString('http', $text);
        $this->assertStringNotContainsString('http', \App\Models\EmailLog::latest('id')->first()->body);
    }
}
