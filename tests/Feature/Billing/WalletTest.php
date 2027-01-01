<?php

namespace Tests\Feature\Billing;

use App\Models\Invoice;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Billing\WalletService;
use App\Services\Pricing\PricingService;
use App\Support\TransactionIds;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/** Wallet: staff add funds with a transaction ID (no GST), clients pay checkout and invoices from it (the price only, no GST on the invoice). */
class WalletTest extends BillingTestCase
{
    private function staff(string $role = 'billing'): User
    {
        config(['admin.require_two_factor' => false]);

        return User::factory()->create(['role' => $role]);
    }

    private function fund(User $client, float $amount, string $ref = 'UTR123456'): void
    {
        app(WalletService::class)->topUp($client, $this->staff(), $amount, 'INR', 'upi', $ref);
    }

    public function test_billing_staff_add_funds_only_with_a_unique_transaction_id(): void
    {
        $client = User::factory()->billedIn('27')->create();
        $this->actingAs(User::factory()->create(['role' => 'staff', 'staff_role_id' => \App\Models\StaffRole::where('slug', 'managed')->value('id')]))->post(route('admin.clients.wallet', $client), ['action' => 'topup', 'amount' => 500, 'currency' => 'INR', 'method' => 'upi', 'reference' => 'X1'])->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('admin.wallet'))->assertNotFound();

        $staff = $this->staff();
        $this->actingAs($staff)->get(route('admin.clients.show', $client))->assertOk()->assertSee('Save to wallet')->assertSee('Transaction ID');

        $this->post(route('admin.clients.wallet', $client), ['action' => 'topup', 'amount' => 5000, 'currency' => 'INR', 'method' => 'upi', 'reference' => ''])
            ->assertSessionHasErrors('reference');
        $this->post(route('admin.clients.wallet', $client), ['action' => 'topup', 'amount' => 5000, 'currency' => 'INR', 'method' => 'upi', 'reference' => 'UPI-4455'])
            ->assertRedirect(route('admin.clients.show', $client))->assertSessionHas('status');
        $this->post(route('admin.clients.wallet', $client), ['action' => 'topup', 'amount' => 5000, 'currency' => 'INR', 'method' => 'upi', 'reference' => 'UPI-4455'])
            ->assertSessionHasErrors('reference');

        $client->refresh();
        $this->assertEquals(5000.0, (float) $client->wallet_balance);
        $this->assertSame('INR', $client->wallet_currency);
        $line = WalletTransaction::sole();
        $this->assertSame(['credit', 'topup', 'UPI-4455', $staff->id], [$line->type, $line->source, $line->reference, $line->staff_id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'wallet.topup']);

        // Adjustments need a reason; a debit cannot take the wallet below zero.
        $this->post(route('admin.clients.wallet', $client), ['action' => 'debit', 'amount' => 100, 'currency' => 'INR'])->assertSessionHasErrors('note');
        $this->post(route('admin.clients.wallet', $client), ['action' => 'debit', 'amount' => 9000, 'currency' => 'INR', 'note' => 'Charge-back'])->assertSessionHasErrors('amount');
        $this->post(route('admin.clients.wallet', $client), ['action' => 'debit', 'amount' => 1000, 'currency' => 'INR', 'note' => 'Charge-back'])->assertSessionHasNoErrors();
        $this->assertEquals(4000.0, (float) $client->fresh()->wallet_balance);

        $this->get(route('admin.wallet', ['q' => 'UPI-4455']))->assertOk()->assertSee('UPI-4455')->assertSee($client->email);
    }

    public function test_every_top_up_has_an_invoice_with_the_full_transaction_id_and_no_sale(): void
    {
        config(['admin.require_two_factor' => false]);
        $hash = '0x'.str_repeat('66fd65175e35514d', 4);
        $client = User::factory()->billedIn('27')->create();
        app(WalletService::class)->creditUsdt($client, 84.5, 'INR', $hash, '1.0046 USDT (BEP20)');
        $invoice = $client->invoices()->sole();
        $this->assertSame(['topup', 'paid', 'none', null, '84.50'], [$invoice->type, $invoice->status, $invoice->tax_type, $invoice->number, $invoice->total]);
        $this->assertSame(0, $client->invoices()->billable()->count());
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame('84.50', $client->fresh()->wallet_balance);
        $number = sprintf('W-%06d', $invoice->id);

        $this->actingAs($client);
        foreach ([$hash, $number, "Wallet invoice {$number}", '84.50'] as $q) {
            $this->get(route('dashboard.invoices', ['q' => $q]))->assertOk()->assertSee(route('dashboard.invoices.show', $invoice), false);
        }
        $this->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertSee($number)->assertSee($hash)->assertSee('1.0046 USDT (BEP20)')->assertDontSee('Tax invoice');
        preg_match_all('/\((0x[0-9a-f]+|[0-9a-f]+)\) Tj/', $this->get(route('dashboard.invoices.pdf', $invoice))->assertOk()->getContent(), $parts);
        $this->assertStringContainsString($hash, implode('', $parts[1])); // printed in full, over more than one line
        $this->get(route('dashboard.wallet', ['q' => $number]))->assertOk()->assertSee($hash);

        $other = User::factory()->billedIn('27')->create();
        $this->actingAs($other)->get(route('dashboard.invoices.show', $invoice))->assertNotFound();
        $this->get(route('dashboard.invoices', ['q' => $hash]))->assertOk()->assertSee('No invoice matches');

        // Staff: the whole ID in Transactions with its invoice, found from Invoices, not refundable as a sale. A staff note stays internal.
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.transactions', ['q' => $number]))->assertOk()->assertSee($hash.'</span>', false)->assertSee(route('admin.invoices.show', $invoice), false);
        $this->get(route('admin.invoices', ['q' => $hash]))->assertOk()->assertSee($number);
        $this->get(route('admin.invoices.show', $invoice))->assertOk()->assertSee($hash)->assertDontSee('Issue refund');
        $this->post(route('admin.invoices.refund', $invoice), ['amount' => 1, 'method' => 'wallet', 'reason' => 'x'])->assertNotFound();
        app(WalletService::class)->topUp($other, $admin, 100, 'INR', 'upi', 'UTR778899', 'private remark');
        $this->actingAs($other)->get(route('dashboard.invoices.show', $other->invoices()->sole()))->assertOk()->assertSee('UTR778899')->assertDontSee('private remark');

        // An older top-up without an invoice gets one, dated as the top-up, and only once.
        $line = WalletTransaction::where('user_id', $other->id)->sole();
        $other->invoices()->delete();
        $line->forceFill(['invoice_id' => null, 'created_at' => now()->subDays(5)])->save();
        $migration = require database_path('migrations/2026_12_25_000003_invoice_wallet_top_ups.php');
        $migration->up();
        $migration->up();
        $this->assertTrue($other->invoices()->sole()->paid_at->isSameDay(now()->subDays(5)));
        $this->assertSame('100.00', $other->fresh()->wallet_balance);
    }

    public function test_client_wallet_page_shows_balance_ledger_and_whatsapp_add_funds(): void
    {
        config(['ambition.contact.sales_whatsapp' => '+91 86909 09188']);
        $client = User::factory()->billedIn('27')->create();
        $this->fund($client, 2500);

        $this->actingAs($client)->get(route('dashboard.wallet'))->assertOk()
            ->assertSee('Available balance')->assertSee('₹2,500.00')->assertSee('UTR123456')
            ->assertSee('https://wa.me/918690909188?text=', false)->assertSee('No GST is added on top');
    }

    public function test_checkout_pays_only_the_price_from_the_wallet_without_gst(): void
    {
        $client = User::factory()->billedIn('27')->create();
        $this->fund($client, 10000);
        $this->withPlanInCart($client);
        $price = app(PricingService::class)->quote('shared-plus', 'annually', 'INR')['price'];
        $total = round($price, 2); // no 18% on top (owner 2026-12-25)

        $this->get(route('checkout'))->assertOk()->assertSee('value="wallet"', false)->assertSee('₹10,000.00');
        $this->post(route('checkout.store'), ['gateway' => 'wallet', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertRedirect();

        $invoice = Invoice::billable()->sole();
        $this->assertSame('paid', $invoice->status);
        $this->assertEquals($total, (float) $invoice->total);
        $this->assertEquals(0.0, $invoice->taxTotal()); // and no GST on the invoice
        $this->assertEqualsWithDelta($total, (float) $invoice->subtotal + (float) $invoice->cgst + (float) $invoice->sgst, 0.001);
        $this->assertSame('wallet', $invoice->payments()->value('gateway'));
        $this->assertEquals(round(10000 - $total, 2), (float) $client->fresh()->wallet_balance);
        $this->assertSame($invoice->id, WalletTransaction::where('type', 'debit')->sole()->invoice_id);
    }

    public function test_short_wallet_is_refused_before_any_order_is_placed(): void
    {
        $client = User::factory()->billedIn('27')->create();
        $this->fund($client, 100);
        $this->withPlanInCart($client);

        $this->get(route('checkout'))->assertOk()->assertSee('Not enough balance');
        $this->post(route('checkout.store'), ['gateway' => 'wallet', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertSessionHasErrors('gateway');
        $this->assertSame(0, Invoice::billable()->count());
        $this->assertEquals(100.0, (float) $client->fresh()->wallet_balance);
    }

    public function test_an_unpaid_invoice_can_be_paid_from_the_wallet(): void
    {
        $client = User::factory()->billedIn('27')->create();
        $this->withPlanInCart($client);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertOk();
        $invoice = Invoice::sole();

        $this->post(route('invoices.pay', $invoice), ['gateway' => 'wallet'])->assertSessionHasErrors('gateway');
        $this->fund($client, (float) $invoice->subtotal);

        $this->get(route('dashboard.invoices.show', $invoice))->assertSee('value="wallet"', false);
        $this->post(route('invoices.pay', $invoice), ['gateway' => 'wallet'])->assertRedirect(route('dashboard.invoices.show', $invoice));
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertEquals(0.0, (float) $client->fresh()->wallet_balance);

        // Another client's invoice stays out of reach.
        $this->actingAs(User::factory()->billedIn('27')->create())->post(route('invoices.pay', $invoice), ['gateway' => 'wallet'])->assertNotFound();
    }
    public function test_add_funds_from_the_wallet_page_and_every_payment_is_in_transactions(): void
    {
        $client = User::factory()->billedIn('27')->create(['email' => 'shop@client.in', 'name' => 'Shop Owner']);
        $staff = $this->staff();

        // Find the client on the Wallet page, then add funds with a transaction ID.
        $this->actingAs($staff)->get(route('admin.wallet', ['find' => 'shop@client']))->assertOk()
            ->assertSee('Add funds to a client')->assertSee('Shop Owner')->assertSee(route('admin.wallet', ['client' => $client->id]), false);
        $this->get(route('admin.wallet', ['client' => $client->id]))->assertOk()->assertSee('Amount received')->assertSee('shop@client.in');
        $this->from(route('admin.wallet', ['client' => $client->id]))
            ->post(route('admin.clients.wallet', $client), ['action' => 'topup', 'from' => 'wallet', 'amount' => 2000, 'currency' => 'INR', 'method' => 'upi'])
            ->assertSessionHasErrors(['reference']);
        $this->post(route('admin.clients.wallet', $client), ['action' => 'topup', 'from' => 'wallet', 'amount' => 2000, 'currency' => 'INR', 'method' => 'upi', 'reference' => 'UTR778899'])
            ->assertRedirect(route('admin.wallet'))->assertSessionHas('status', fn ($s) => str_contains($s, 'Shop Owner') && str_contains($s, 'UTR778899'));
        $this->assertEquals(2000.0, (float) $client->fresh()->wallet_balance);

        // An invoice paid by bank transfer with its reference.
        $this->withPlanInCart($client);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertOk();
        $invoice = Invoice::billable()->sole();
        $this->actingAs($staff);

        // The same transaction ID cannot pay the invoice too (one payment counted once), in any letter case.
        $this->post(route('admin.invoices.paid', $invoice), ['method' => 'bank', 'reference' => 'utr778899'])->assertSessionHasErrors('reference');
        $this->assertSame('unpaid', $invoice->fresh()->status);
        $this->post(route('admin.invoices.paid', $invoice), ['method' => 'bank', 'reference' => 'NEFT-5521'])->assertSessionHas('status');
        $this->assertSame('paid', $invoice->fresh()->status);
        // ...and a used invoice reference cannot go into a wallet.
        $this->post(route('admin.clients.wallet', $client), ['action' => 'topup', 'amount' => 10, 'currency' => 'INR', 'method' => 'bank', 'reference' => 'NEFT-5521'])
            ->assertSessionHasErrors('reference');

        // Transactions: both, searchable by email, transaction ID and invoice number.
        $this->get(route('admin.transactions'))->assertOk()->assertSee('UTR778899')->assertSee('NEFT-5521')->assertSee('Manual: Bank transfer', false);
        $this->get(route('admin.transactions', ['q' => 'shop@client.in']))->assertSee('UTR778899')->assertSee('NEFT-5521');
        $this->get(route('admin.transactions', ['q' => 'NEFT-5521']))->assertSee('NEFT-5521')->assertDontSee('UTR778899');
        $this->get(route('admin.transactions', ['q' => $invoice->fresh()->number]))->assertSee('NEFT-5521')->assertDontSee('UTR778899');
        $this->get(route('admin.transactions', ['kind' => 'wallet']))->assertSee('UTR778899')->assertDontSee('NEFT-5521');
        $this->get(route('admin.transactions', ['q' => 'nothing-like-this']))->assertSee('Nothing found');
        $csv = $this->get(route('admin.transactions.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('UTR778899', $csv);
        $this->assertStringContainsString('NEFT-5521', $csv);

        // Support staff without invoice access cannot open it; clients get 404.
        $this->actingAs($this->staff('support'))->get(route('admin.transactions'))->assertForbidden();
        $this->actingAs($client)->get(route('admin.transactions'))->assertNotFound();
    }

    /** QA 2026-12-30: one payment typed with other spaces, dashes or case is still the same payment. */
    public function test_spaces_dashes_and_case_do_not_make_a_new_transaction_id(): void
    {
        $client = User::factory()->billedIn('27')->create();
        $this->fund($client, 100, ' 4123 4567 8901 ');
        $this->assertSame('4123 4567 8901', WalletTransaction::sole()->reference); // shown as typed
        foreach (['412345678901', '4123-4567-8901', '41234 5678901'] as $again) {
            $this->assertNotNull(TransactionIds::usedBy($again), $again);
        }
        $this->actingAs($this->staff())->post(route('admin.clients.wallet', $client), ['action' => 'topup', 'amount' => 100, 'currency' => 'INR', 'method' => 'upi', 'reference' => '412345678901'])->assertSessionHasErrors('reference');
        $this->assertEquals(100.0, (float) $client->fresh()->wallet_balance);

        // A row saved before this rule keeps its old key with spaces; the database refuses two forms of one ID by itself.
        WalletTransaction::query()->update(['topup_key' => '4123 4567 8901']);
        $this->assertNotNull(TransactionIds::usedBy('412345678901'));
        $this->assertSame('AB12', (new WalletTransaction(['topup_key' => 'ab-1 2']))->topup_key);

        // Payments recorded on invoices, whatever was typed first; an ID that only ends the same is another one.
        $invoice = fn (string $id) => tap(Invoice::create(['user_id' => $client->id, 'status' => 'paid', 'type' => 'tax', 'currency' => 'INR', 'tax_type' => 'intra', 'tax_rate' => 18, 'subtotal' => 100, 'cgst' => 9, 'sgst' => 9, 'igst' => 0,
            'total' => 118, 'place_of_supply' => '27', 'billing' => [], 'due_at' => today()]), fn ($i) => $i->payments()->create(['gateway' => 'manual', 'gateway_payment_id' => "manual-{$i->id}-{$id}", 'currency' => 'INR', 'amount' => 118, 'status' => 'captured']));
        $invoice('NEFT 99-100');
        $invoice('99-77');
        $this->assertNotNull(TransactionIds::usedBy('neft99100'));
        $this->assertNotNull(TransactionIds::usedBy('9977'));
        $this->assertNull(TransactionIds::usedBy('99100'));
        $this->assertNull(TransactionIds::usedBy('77'));
        $this->assertNotNull(TransactionIds::usedBy('--'));
        $this->assertNull(TransactionIds::usedBy(' '));
    }

    /** Found with two requests at the same moment: both passed the check and one payment was counted twice. */
    public function test_a_transaction_id_that_is_being_saved_cannot_be_used_by_a_second_request(): void
    {
        $client = User::factory()->billedIn()->create();
        $this->withPlanInCart($client);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()]);
        $invoice = Invoice::where('user_id', $client->id)->sole();
        Sleep::fake(syncWithCarbon: true);
        Cache::lock('transaction-id:'.sha1(TransactionIds::key('UTR 99 88 77')), 600)->get(); // the first request

        $this->actingAs($this->staff())->post(route('admin.invoices.paid', $invoice), ['method' => 'upi', 'reference' => 'utr-998877'])->assertSessionHasErrors('reference');
        $this->post(route('admin.clients.wallet', $client), ['action' => 'topup', 'amount' => 100, 'currency' => 'INR', 'method' => 'upi', 'reference' => 'UTR998877'])->assertSessionHasErrors('reference');

        $this->assertSame('unpaid', $invoice->fresh()->status);
        $this->assertEquals(0, $client->fresh()->wallet_balance);
    }
}
