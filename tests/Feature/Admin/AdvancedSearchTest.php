<?php

namespace Tests\Feature\Admin;

use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use Tests\Feature\Billing\BillingTestCase;

/** WHMCS-style advanced search on Invoices, Services and Domains (line item, client, payment method, date and amount ranges). */
class AdvancedSearchTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
    }

    private function invoice(User $user, string $item, string $status, float $total, string $date, ?string $paid = null): Invoice
    {
        $invoice = Invoice::create([
            'user_id' => $user->id, 'type' => 'tax', 'status' => $status, 'currency' => 'INR', 'tax_type' => 'none', 'tax_rate' => 0,
            'subtotal' => $total, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'total' => $total, 'billing' => ['name' => $user->name],
            'due_at' => $date, 'paid_at' => $paid,
        ]);
        $invoice->forceFill(['created_at' => $date])->save();
        $invoice->items()->create(['kind' => 'renew_domain', 'description' => $item, 'amount' => $total]);

        return $invoice;
    }

    public function test_invoices_are_found_by_domain_on_a_line_client_payment_method_dates_and_total(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $chirag = User::factory()->billedIn()->create(['name' => 'Chirag Saini', 'email' => 'chirag@example.in', 'client_number' => 7001]);
        $other = User::factory()->billedIn()->create(['name' => 'Asha Rao', 'email' => 'asha@example.in']);

        $a = $this->invoice($chirag, 'Domain Renewal - mitolynmarkeet.com - 1 Year/s', 'paid', 999, '2026-11-05', '2026-11-06');
        $b = $this->invoice($chirag, 'Domain Registration - boltzretro.us - 1 Year/s', 'unpaid', 4592, '2026-12-14');
        $c = $this->invoice($other, 'Premium Hosting - asharao.in', 'paid', 2400, '2026-12-01', '2026-12-02');
        Payment::create(['invoice_id' => $a->id, 'gateway' => 'whmcs', 'gateway_payment_id' => 'whmcs-1', 'currency' => 'INR', 'amount' => 999,
            'status' => 'captured', 'payload' => ['whmcs_gateway' => 'razorpay', 'transaction_id' => 'pay_1']]);
        Payment::create(['invoice_id' => $c->id, 'gateway' => 'stripe', 'gateway_payment_id' => 'pi_1', 'currency' => 'INR', 'amount' => 2400, 'status' => 'captured']);
        $num = fn (Invoice $i) => $i->displayNumber();

        $this->actingAs($admin);
        // The search box finds a domain written on an invoice line, like WHMCS "Line Item Description".
        $this->get(route('admin.invoices', ['q' => 'mitolynmarkeet.com']))->assertOk()
            ->assertSee($num($a))->assertDontSee('boltzretro')->assertSeeText('1 invoice found');
        $this->get(route('admin.invoices', ['item' => 'boltzretro.us']))->assertOk()->assertSee('Advanced search')->assertSeeText('1 invoice found');
        $this->get(route('admin.invoices', ['client' => '#7001']))->assertOk()->assertSeeText('2 invoices found');
        $this->get(route('admin.invoices', ['gateway' => 'razorpay']))->assertOk()->assertSeeText('1 invoice found');
        $this->get(route('admin.invoices', ['gateway' => 'stripe']))->assertOk()->assertSeeText('1 invoice found');
        // From one date to another: how many invoices, paid and unpaid amounts.
        $this->get(route('admin.invoices', ['date_from' => '2026-12-01', 'date_to' => '2026-12-31']))->assertOk()
            ->assertSeeText('2 invoices found')->assertSee('4,592.00')->assertSee('2,400.00');
        $this->get(route('admin.invoices', ['paid_from' => '2026-11-01', 'paid_to' => '2026-11-30']))->assertOk()->assertSeeText('1 invoice found');
        $this->get(route('admin.invoices', ['total_min' => 1000, 'total_max' => 3000]))->assertOk()->assertSeeText('1 invoice found');
        $this->get(route('admin.invoices', ['date_from' => 'not-a-date']))->assertOk()->assertSeeText('3 invoices found');

        $csv = $this->get(route('admin.invoices.export', ['item' => 'mitolynmarkeet']))->streamedContent();
        $this->assertStringContainsString('chirag@example.in', $csv);
        $this->assertStringNotContainsString('asha@example.in', $csv);
    }

    public function test_services_and_domains_have_advanced_filters(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->billedIn()->create(['name' => 'Chirag Saini', 'email' => 'chirag@example.in']);
        $make = fn (array $a) => Service::create($a + ['user_id' => $client->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually',
            'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 1200]);
        $make(['domain' => 'yearly-site.in', 'next_due_at' => '2027-01-10']);
        $make(['domain' => 'monthly-site.in', 'cycle' => 'monthly', 'recurring_amount' => 199, 'next_due_at' => '2026-12-20']);

        $this->actingAs($admin);
        $this->get(route('admin.services', ['cycle' => 'monthly']))->assertOk()->assertSee('monthly-site.in')->assertDontSee('yearly-site.in')->assertSeeText('1 service found');
        $this->get(route('admin.services', ['due_from' => '2027-01-01', 'due_to' => '2027-01-31']))->assertOk()->assertSee('yearly-site.in')->assertDontSee('monthly-site.in');
        $this->get(route('admin.services', ['amount_min' => 500]))->assertOk()->assertSee('yearly-site.in')->assertDontSee('monthly-site.in');
        $this->get(route('admin.services', ['client' => 'Chirag']))->assertOk()->assertSeeText('2 services found');

        foreach (['old-one.com' => '2020-05-01', 'new-one.in' => '2026-12-01'] as $name => $reg) {
            Domain::create(['user_id' => $client->id, 'name' => $name, 'tld' => substr($name, strpos($name, '.') + 1), 'status' => 'active', 'currency' => 'INR',
                'recurring_amount' => 799, 'registered_at' => $reg, 'expires_at' => now()->addMonths(3)]);
        }
        $this->get(route('admin.domains', ['registered_from' => '2026-12-01', 'registered_to' => '2026-12-31']))->assertOk()->assertSee('new-one.in')->assertDontSee('old-one.com');
        $this->get(route('admin.domains', ['tld' => '.com']))->assertOk()->assertSee('old-one.com')->assertDontSee('new-one.in');
    }
}
