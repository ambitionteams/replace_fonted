<?php

namespace Tests\Feature\Admin;

use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\Reports\SalesReport;
use Tests\Feature\Billing\BillingTestCase;

/** Blueprint §6: plan-wise sales per period and currency, status report, filtered service lists, CSV export. */
class SalesReportTest extends BillingTestCase
{
    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        $this->client = User::factory()->billedIn()->create();
    }

    private function staff(string $slug): User
    {
        $role = StaffRole::where('slug', $slug)->firstOrFail();

        return User::factory()->create(['role' => $role->legacyRole(), 'staff_role_id' => $role->id]);
    }

    private function service(string $plan, string $group, string $currency = 'INR', array $attrs = []): Service
    {
        return Service::create($attrs + [
            'user_id' => $this->client->id, 'plan_slug' => $plan, 'group' => $group, 'cycle' => 'annually', 'domain' => 'shop.in',
            'status' => 'active', 'currency' => $currency, 'recurring_amount' => 1000, 'activated_at' => now()->subMonth(),
            'next_due_at' => now()->addYear(),
        ]);
    }

    /** A paid tax invoice (or another status / type) with the given lines. */
    private function invoice(string $currency, array $items, $paidAt = null, string $status = 'paid', string $type = 'tax'): Invoice
    {
        $total = array_sum(array_column($items, 'amount'));
        $invoice = Invoice::create([
            'user_id' => $this->client->id, 'status' => $status, 'type' => $type, 'currency' => $currency, 'tax_type' => 'none',
            'tax_rate' => 0, 'subtotal' => $total, 'billing' => $this->client->billingSnapshot(), 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'total' => $total,
            'due_at' => now(), 'paid_at' => $status === 'paid' ? ($paidAt ?? now()->subDay()) : null,
        ]);
        foreach ($items as $item) {
            $invoice->items()->create($item + ['description' => $item['kind']]);
        }

        return $invoice;
    }

    public function test_plan_wise_sales_per_period_and_currency(): void
    {
        $a = $this->service('shared-plus', 'shared');
        $b = $this->service('shared-plus', 'shared');
        $usd = $this->service('shared-plus', 'shared', 'USD');
        $domain = Domain::create(['user_id' => $this->client->id, 'name' => 'shop.co.in', 'tld' => 'co.in', 'status' => 'active',
            'currency' => 'INR', 'recurring_amount' => 649, 'expires_at' => now()->addDays(20)]);

        // Two new Business plans (one with a setup fee line), a domain, a promo discount: 3 days ago.
        $this->invoice('INR', [
            ['kind' => 'new_service', 'service_id' => $a->id, 'amount' => 1200],
            ['kind' => 'new_service', 'service_id' => $a->id, 'amount' => 300, 'meta' => ['setup' => true]],
            ['kind' => 'new_service', 'service_id' => $b->id, 'amount' => 1200],
            ['kind' => 'new_domain', 'domain_id' => $domain->id, 'amount' => 649],
            ['kind' => 'discount', 'amount' => -100],
        ], now()->subDays(3));
        // A renewal 20 days ago (inside 30 days, outside 7) and one 200 days ago (inside 12 months only).
        $this->invoice('INR', [['kind' => 'renew_service', 'service_id' => $a->id, 'amount' => 1000]], now()->subDays(20));
        $this->invoice('INR', [['kind' => 'renew_service', 'service_id' => $a->id, 'amount' => 1000]], now()->subDays(200));
        // USD stays separate; unpaid, cancelled and "Pay all" combined invoices never count.
        $this->invoice('USD', [['kind' => 'new_service', 'service_id' => $usd->id, 'amount' => 30]], now()->subDays(2));
        $this->invoice('INR', [['kind' => 'renew_service', 'service_id' => $b->id, 'amount' => 999]], status: 'unpaid');
        $this->invoice('INR', [['kind' => 'renew_service', 'service_id' => $b->id, 'amount' => 999]], status: 'cancelled');
        $this->invoice('INR', [['kind' => 'invoice_payment', 'amount' => 5000]], type: 'mass_pay');

        $report = app(SalesReport::class);
        $week = $report->sales('7d');
        $inr = collect($week['INR']['rows'])->keyBy('key');
        $this->assertSame(2, $inr['shared-plus']['new_units']);
        $this->assertEquals(2700, $inr['shared-plus']['new_revenue']);
        $this->assertSame(0, $inr['shared-plus']['renewals']);
        $this->assertSame(1, $inr['co.in']['new_units']);
        $this->assertSame('.co.in', $inr['co.in']['label']);
        $this->assertEquals(-100, $week['INR']['totals']['discounts']);
        $this->assertEquals(3249, $week['INR']['totals']['total']);
        $this->assertEquals(30, $week['USD']['totals']['total']);
        $this->assertSame(1, $week['USD']['totals']['new_units']);
        $this->assertSame([], $week['EUR']['rows']);

        $month = collect($report->sales('30d')['INR']['rows'])->keyBy('key');
        $this->assertSame(1, $month['shared-plus']['renewals']);
        $this->assertEquals(1000, $month['shared-plus']['renewal_revenue']);
        $year = collect($report->sales('1y')['INR']['rows'])->keyBy('key');
        $this->assertSame(2, $year['shared-plus']['renewals']);
        $this->assertSame('30d', SalesReport::period('nonsense'));

        // Dashboard card + full page + CSV.
        $this->actingAs($this->staff('administrator'));
        $this->get(route('admin.dashboard', ['period' => '7d']))->assertOk()->assertSee('Plan-wise sales')->assertSee('Last 7 days')
            ->assertSee(route('admin.reports.sales', ['period' => '7d']), false);
        $this->get(route('admin.reports.sales', ['period' => '1y']))->assertOk()->assertSee('INR · Last 12 months')->assertSee('USD · Last 12 months')
            ->assertSee('.co.in')->assertSee('Promo code discounts');
        $csv = $this->get(route('admin.reports.sales.export', ['period' => '7d']))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();
        $this->assertStringContainsString('Currency,Type,Group,Item,"New units"', $csv);
        $this->assertStringContainsString('INR,Total,,,3,3349.00,0,0.00,0,0.00,3249.00', str_replace("\r", '', $csv));
        $this->assertStringContainsString('USD,Plan', $csv);
    }

    /** Owner 2026-12-31: a refund never takes a sale out of the report; it is shown as its own total. */
    public function test_refunds_are_shown_beside_the_sales_and_never_taken_off(): void
    {
        $s = $this->service('shared-plus', 'shared');
        $line = [['kind' => 'new_service', 'service_id' => $s->id, 'amount' => 1000]];
        $part = $this->invoice('INR', $line, now()->subMinutes(5));
        $full = $this->invoice('INR', $line, now()->subMinutes(5));
        $old = $this->invoice('INR', $line, now()->subDays(100));
        $whmcs = $this->invoice('INR', $line, now()->subMinutes(5));
        $whmcs->update(['status' => 'refunded', 'legacy_whmcs_invoice_id' => 77]); // refunded in WHMCS: no credit note
        $admin = $this->staff('administrator');
        foreach ([[$part, 1], [$part, 9], [$full, 1000], [$old, 50]] as [$invoice, $amount]) {
            app(\App\Services\Billing\RefundService::class)->issue($invoice, $admin, $amount, 'upi', 'Test');
        }

        $week = app(SalesReport::class)->sales('7d')['INR'];
        $this->assertEquals([3000, 2060], [$week['totals']['total'], $week['totals']['refunds']]); // the old sale is not of this week, its refund is
        $this->assertEquals(0, app(SalesReport::class)->sales('7d')['USD']['totals']['refunds']);

        $this->actingAs($admin)->get(route('admin.reports.sales', ['period' => '7d']))->assertOk()
            ->assertSeeInOrder(['Total sales', '3,000.00', 'Total refund', '2,060.00']);
        $dashboard = $this->get(route('admin.dashboard'))->assertOk()->assertSee('Total refund this month');
        $this->assertEquals(2060, $dashboard->viewData('combined')['INR']['refunds']);
        $csv = $this->get(route('admin.reports.sales.export', ['period' => '7d']))->streamedContent();
        $this->assertStringContainsString('Total refund (not taken off the total)', $csv);
        $this->assertStringContainsString('2060.00', $csv);
    }

    public function test_status_report_and_filtered_service_lists(): void
    {
        $soon = $this->service('shared-plus', 'shared', attrs: ['domain' => 'soon.in', 'next_due_at' => now()->addDays(5)]);
        $this->service('shared-plus', 'shared', attrs: ['domain' => 'later.in', 'next_due_at' => now()->addDays(25)]);
        $this->service('shared-plus', 'shared', attrs: ['domain' => 'far.in', 'next_due_at' => now()->addDays(90)]);
        $this->service('shared-plus', 'shared', attrs: ['domain' => 'unpaid.in', 'status' => 'suspended', 'suspended_at' => now()->subDays(4),
            'suspension_reason' => 'Overdue invoice', 'next_due_at' => now()->subDays(10)]);

        $status = app(SalesReport::class)->status();
        $this->assertSame([1, 3, 1, 2, 1], [$status['active_clients'], $status['active_services'], $status['renewing_10'], $status['renewing_30'], $status['suspended_count']]);
        $this->assertSame($soon->id, $status['renewing']->first()->id);

        $this->actingAs($this->staff('sales'));
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Status report')->assertSee('Overdue invoice')
            ->assertSee(route('admin.services', ['renewing' => 30]), false)->assertSee(route('admin.services', ['status' => 'suspended']), false);
        $this->get(route('admin.services', ['renewing' => 10]))->assertOk()->assertSee('soon.in')->assertDontSee('later.in')->assertDontSee('far.in');
        $this->get(route('admin.services', ['renewing' => 30]))->assertOk()->assertSee('soon.in')->assertSee('later.in')->assertDontSee('unpaid.in');
        $this->get(route('admin.services', ['status' => 'suspended']))->assertOk()->assertSee('unpaid.in')->assertDontSee('soon.in');
    }

    public function test_only_roles_with_reports_view_see_sales(): void
    {
        $this->actingAs($this->staff('support'));
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('Plan-wise sales')->assertDontSee('Status report');
        $this->get(route('admin.reports.sales'))->assertForbidden();
        $this->get(route('admin.reports.sales.export'))->assertForbidden();

        $this->actingAs(User::factory()->create());
        $this->get(route('admin.reports.sales'))->assertNotFound();
    }
    public function test_revenue_cards_show_all_sales_converted_into_each_currency(): void
    {
        // Owner 2026-12-19: the USD / EUR cards are not empty when sales are in INR: every card converts all sales.
        $this->invoice('INR', [['kind' => 'new_service', 'amount' => 100000]], now()->startOfMonth()->addHour());
        $this->invoice('USD', [['kind' => 'new_service', 'amount' => 10]], now()->startOfMonth()->addHour());
        $rates = collect(app(\App\Services\Pricing\PricingService::class)->currencies())->map(fn ($m) => (float) $m['exchange_rate']);
        $inUsd = round(100000 / $rates['INR'] * $rates['USD'] + 10, 2);
        $inInr = round(100000 + 10 / $rates['USD'] * $rates['INR'], 2);

        $page = $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Revenue this month · in USD')->assertSee('All currencies converted at today', false);
        $html = $page->getContent();
        $this->assertStringContainsString(app(\App\Services\Pricing\PricingService::class)->format($inUsd, 'USD', 2), $html);
        $this->assertStringContainsString('Billed in USD this month', $html);
        $this->assertStringContainsString(app(\App\Services\Pricing\PricingService::class)->format($inInr, 'INR', 2), $html);
    }
}
