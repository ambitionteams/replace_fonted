<?php

namespace Tests\Feature\Billing;

use App\Models\Invoice;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Billing\WalletService;
use App\Services\Pricing\PricingService;

/** Wallet: staff add funds with a transaction ID (no GST), clients pay checkout and invoices from it (the price only: GST is inside it). */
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
        $this->actingAs($this->staff('support'))->post(route('admin.clients.wallet', $client), ['action' => 'topup', 'amount' => 500, 'currency' => 'INR', 'method' => 'upi', 'reference' => 'X1'])->assertForbidden();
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

    public function test_client_wallet_page_shows_balance_ledger_and_whatsapp_add_funds(): void
    {
        config(['ambition.contact.sales_whatsapp' => '+91 86909 09188']);
        $client = User::factory()->billedIn('27')->create();
        $this->fund($client, 2500);

        $this->actingAs($client)->get(route('dashboard.wallet'))->assertOk()
            ->assertSee('Available balance')->assertSee('₹2,500.00')->assertSee('UTR123456')
            ->assertSee('https://wa.me/918690909188?text=', false)->assertSee('No GST is added on top');
    }

    public function test_checkout_pays_only_the_price_from_the_wallet_with_the_gst_inside_the_invoice(): void
    {
        $client = User::factory()->billedIn('27')->create();
        $this->fund($client, 10000);
        $this->withPlanInCart($client);
        $price = app(PricingService::class)->quote('shared-plus', 'annually', 'INR')['price'];
        $total = round($price, 2); // no 18% on top (owner 2026-12-25)

        $this->get(route('checkout'))->assertOk()->assertSee('value="wallet"', false)->assertSee('₹10,000.00');
        $this->post(route('checkout.store'), ['gateway' => 'wallet', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertRedirect();

        $invoice = Invoice::sole();
        $this->assertSame('paid', $invoice->status);
        $this->assertEquals($total, (float) $invoice->total);
        $this->assertEqualsWithDelta($price / 1.18 * 0.09, (float) $invoice->cgst, 0.01);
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
        $this->assertSame(0, Invoice::count());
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
        $invoice = Invoice::sole();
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
}
