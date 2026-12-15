<?php

namespace Tests\Feature\Admin;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\Billing\WalletService;
use Tests\Feature\Billing\BillingTestCase;

/**
 * Owner 2026-12-15: links on WHMCS invoice lines are staff-only (Payment proofs), payments show the real transaction ID,
 * the wallet page lists who holds funds, WHMCS opening balances stay out of Transactions, and prices convert from INR.
 */
class PaymentProofsAndWalletTest extends BillingTestCase
{
    private function whmcsInvoice(User $user): Invoice
    {
        $invoice = Invoice::create([
            'user_id' => $user->id, 'type' => 'tax', 'status' => 'paid', 'currency' => 'INR', 'tax_type' => 'none', 'tax_rate' => 0,
            'subtotal' => 1460, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'total' => 1460, 'billing' => $user->billingSnapshot(),
            'due_at' => now(), 'paid_at' => now(), 'number' => 'AH/2026-27/09001',
        ]);
        $invoice->items()->create(['kind' => 'renew_domain', 'description' => 'Domain Registration - us-zoomhawk.com - 1 Year/s', 'amount' => 1460]);
        $invoice->items()->create(['kind' => 'other', 'description' => 'https://mega.nz/file/LgBmyB5Y#HXezaXMAtA', 'amount' => 0]);
        Payment::create(['invoice_id' => $invoice->id, 'gateway' => 'whmcs', 'gateway_payment_id' => 'whmcs-71755', 'currency' => 'INR',
            'amount' => 1460, 'status' => 'captured', 'payload' => ['whmcs_gateway' => 'razorpay', 'transaction_id' => 'pay_RZP123']]);

        return $invoice;
    }

    public function test_links_on_an_invoice_are_for_staff_only_and_payments_show_the_real_transaction_id(): void
    {
        config(['admin.require_two_factor' => false]);
        $client = User::factory()->billedIn()->create(['email' => 'proof@client.in']);
        $invoice = $this->whmcsInvoice($client);

        $this->actingAs($client)->get(route('dashboard.invoices.show', $invoice))->assertOk()
            ->assertSee('us-zoomhawk.com')->assertDontSee('mega.nz')->assertSee('Razorpay')->assertSee('pay_RZP123')->assertDontSee('whmcs-71755');
        $pdf = $this->get(route('dashboard.invoices.pdf', $invoice))->assertOk()->getContent();
        $this->assertStringNotContainsString('mega.nz', $pdf);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.invoices.show', $invoice))->assertOk()
            ->assertSee('Links on this invoice (staff only)')->assertSee('https://mega.nz/file/LgBmyB5Y#HXezaXMAtA', false);
        $this->get(route('admin.transactions.proofs'))->assertOk()
            ->assertSee('AH/2026-27/09001')->assertSee('mega.nz')->assertSee('pay_RZP123')->assertSee('proof@client.in');
        $this->get(route('admin.transactions.proofs', ['q' => 'mega.nz']))->assertOk()->assertSee('AH/2026-27/09001');
        $this->get(route('admin.transactions'))->assertOk()->assertSee('mega.nz')->assertSee('pay_RZP123');
    }

    public function test_wallet_lists_clients_with_funds_and_whmcs_opening_balances_stay_out_of_transactions(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $carried = User::factory()->billedIn()->create(['email' => 'carried@client.in']);
        $topped = User::factory()->billedIn()->create(['email' => 'topped@client.in']);
        $wallet = app(WalletService::class);
        $wallet->importCredit($carried, 425, 'INR', 'WHMCS-CREDIT-9');
        $wallet->topUp($topped, $admin, 500, 'INR', 'upi', 'UTR-WALLET-1');

        $this->actingAs($admin)->get(route('admin.wallet'))->assertOk()
            ->assertSee('Clients with funds (2)')->assertSee('carried@client.in')->assertSee('topped@client.in')
            ->assertSee('WHMCS credit')->assertSee('Added here')->assertDontSee('Added or used here');
        $this->get(route('admin.wallet', ['who' => 'topped']))->assertOk()->assertSee('topped@client.in')->assertDontSee('carried@client.in');
        $this->get(route('admin.wallet', ['tab' => 'history']))->assertOk()->assertSee('UTR-WALLET-1')->assertDontSee('WHMCS-CREDIT-9');
        $this->get(route('admin.wallet', ['source' => 'imported']))->assertOk()->assertSee('carried@client.in');

        $this->get(route('admin.transactions'))->assertOk()->assertSee('UTR-WALLET-1')->assertDontSee('carried@client.in');
        $this->get(route('admin.transactions', ['kind' => 'opening']))->assertOk()->assertSee('carried@client.in')->assertDontSee('UTR-WALLET-1');
    }

    public function test_prices_are_typed_in_inr_and_the_other_currencies_fill_in_from_the_exchange_rate(): void
    {
        config(['admin.require_two_factor' => false]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('admin.pricing.domains'))->assertOk()
            ->assertSee('data-auto-from="tld-', false)->assertSee('data-auto-clear', false)->assertSee('Type only the INR prices');
        $plan = \App\Models\HostingPlan::where('slug', 'shared-plus')->firstOrFail();
        $this->get(route('admin.pricing.plan', $plan))->assertOk()->assertSee('data-auto-from="price-INR-', false);
    }
}
