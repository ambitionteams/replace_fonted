<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Service;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\InvoicePdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

/** Owner 2026-12-30: periods on invoice lines, editing an invoice, and notes. */
class InvoiceEditTest extends BillingTestCase
{
    private User $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        Mail::fake();
        $this->travelTo('2026-12-30 08:00:00');
        $this->client = User::factory()->billedIn()->create();
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    /** An unpaid order: one month of hosting for old-name.com. */
    private function hosting(string $domain = 'old-name.com'): Invoice
    {
        return app(BillingService::class)->placeOrder($this->client, [['id' => 'a', 'type' => 'plan', 'slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'monthly', 'title' => app(\App\Services\Pricing\PricingService::class)->group('shared')['name'].' — '.app(\App\Services\Pricing\PricingService::class)->plan('shared-plus')['name'],
            'detail' => '1 month', 'amount' => 100, 'price' => 100, 'renewal' => 100, 'setup' => 0, 'qty' => 1]], 'INR', [], ['a' => $domain]);
    }

    private function details(Service $service, array $change = [])
    {
        return $this->actingAs($this->admin)->put(route('admin.services.details', $service), $change + ['plan_slug' => $service->plan_slug, 'domain' => $service->domain, 'status' => $service->status]);
    }

    public function test_every_line_shows_its_period_like_whmcs(): void
    {
        $invoice = $this->hosting();
        $name = Service::sole()->name();
        $this->assertSame("{$name} - old-name.com (30/12/2026 - 29/01/2027)", $invoice->billedItems()->first()->publicDescription());
        $this->actingAs($this->client)->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertSee('old-name.com (30/12/2026 - 29/01/2027)');
        $this->assertStringContainsString('30/12/2026 - 29/01/2027', app(InvoicePdf::class)->render($invoice));

        // Paid two days later: the term starts with the payment.
        $this->travel(2)->days();
        app(BillingService::class)->markPaid($invoice, 'manual', 'UTR-1', (float) $invoice->total, 'INR');
        $this->assertStringEndsWith('(01/01/2027 - 31/01/2027)', $invoice->fresh()->billedItems()->first()->publicDescription());

        Order::sole()->forceFill(['status' => 'active'])->save();
        $service = Service::sole();
        $service->forceFill(['status' => 'active', 'next_due_at' => '2027-02-01 06:00:00'])->save();
        $domain = Domain::create(['user_id' => $this->client->id, 'name' => 'carnew.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 650, 'expires_at' => '2026-12-20']);
        $renewal = app(BillingService::class)->staffInvoice($this->client, 'INR', [$service], [[$domain, 1]], [['description' => 'Late Fee (Added 21/12/2026)', 'amount' => 218.18]], now()->addDays(3));
        $this->assertSame(["{$name} - old-name.com (01/02/2027 - 28/02/2027)", 'Domain Renewal - carnew.in - 1 Year/s (20/12/2026 - 19/12/2027)', 'Late Fee (Added 21/12/2026)'],
            $renewal->billedItems()->map->publicDescription()->all());
    }

    public function test_a_new_domain_on_the_product_opens_a_popup_that_changes_the_bill(): void
    {
        $invoice = $this->hosting();
        $service = Service::sole();
        $item = $invoice->items()->sole();
        $this->details($service, ['domain' => 'new-name.com'])->assertSessionHas('invoice_lines', [$item->id => $service->name().' - new-name.com']);
        $this->get(route('admin.services.show', $service))->assertOk()->assertSee('Change it on the invoice too?')->assertSee($service->name().' - new-name.com');
        $this->assertStringContainsString('old-name.com', $item->fresh()->description); // nothing before staff say yes

        $this->put(route('admin.invoices.lines'), ['text' => [$item->id => $service->name().' - new-name.com']])->assertSessionHas('status', 'The invoices stay as they are.');
        $this->put(route('admin.invoices.lines'), ['pick' => [$item->id], 'text' => [$item->id => $service->name().' - new-name.com']])->assertSessionHas('status', '1 invoice line changed.');
        $this->assertSame($service->name().' - new-name.com (30/12/2026 - 29/01/2027)', $item->fresh()->publicDescription());
        $this->assertEquals([100, 118], [(float) $invoice->fresh()->subtotal, (float) $invoice->fresh()->total]);
        $this->details($service->fresh())->assertSessionMissing('invoice_lines'); // saved again without a change
    }

    public function test_staff_edit_an_unpaid_invoice_and_only_the_words_of_a_paid_one(): void
    {
        $invoice = $this->hosting();
        $item = $invoice->items()->sole();
        $this->actingAs($this->admin)->get(route('admin.invoices.show', $invoice))->assertOk()->assertSee('Edit invoice')->assertSee('lines['.$item->id.'][amount]', false);
        $save = fn (array $line, array $more = []) => $this->put(route('admin.invoices.update', $invoice), ['lines' => [$item->id => $line]] + $more);

        $save(['description' => 'Hosting (01/01/2027 - 30/01/2027)', 'amount' => '200'], ['due_at' => '2027-01-15', 'notes' => "Thank you\nCall us"])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertEquals([200, 236, '2027-01-15'], [(float) $invoice->subtotal, (float) $invoice->total, $invoice->due_at->toDateString()]);
        $this->assertEquals(236, (float) Order::sole()->total);
        $this->assertSame('Hosting (01/01/2027 - 30/01/2027)', $invoice->billedItems()->first()->publicDescription());
        $this->assertTrue(AuditLog::where('action', 'invoice.edited')->exists());
        $save(['description' => 'Free', 'amount' => '0'])->assertSessionHasErrors('lines', null, 'edit');
        $save(['description' => 'See https://x.example', 'amount' => '5'])->assertSessionHasErrors("lines.{$item->id}.description", null, 'edit');
        $save(['description' => 'Minus', 'amount' => '-5'])->assertSessionHasErrors("lines.{$item->id}.amount", null, 'edit');

        $invoice->refresh();
        app(BillingService::class)->markPaid($invoice, 'manual', 'UTR-2', (float) $invoice->total, 'INR');
        $save(['description' => 'Hosting for January', 'amount' => '1'], ['notes' => 'Paid by phone', 'due_at' => '2027-03-01'])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertEquals([236, 'Hosting for January', '2027-01-15'], [(float) $invoice->total, $invoice->billedItems()->first()->publicDescription(), $invoice->due_at->toDateString()]);

        // A normal invoice prints the note, a GST invoice does not.
        $this->actingAs($this->client)->get(route('dashboard.invoices.show', $invoice))->assertSee('Paid by phone');
        $this->assertStringContainsString('Paid by phone', app(InvoicePdf::class)->render($invoice));
        $invoice->forceFill(['billing' => ['gstin' => self::SELLER_GSTIN] + $invoice->billing])->save();
        $this->get(route('dashboard.invoices.show', $invoice))->assertDontSee('Paid by phone');
        $this->assertStringNotContainsString('Paid by phone', app(InvoicePdf::class)->render($invoice->fresh()));
    }

    public function test_who_and_what_cannot_be_edited(): void
    {
        $invoice = $this->hosting();
        $item = $invoice->items()->sole();
        $data = ['lines' => [$item->id => ['description' => 'Changed', 'amount' => '1']], 'pick' => [$item->id], 'text' => [$item->id => 'Changed']];
        foreach (['admin.invoices.update', 'admin.invoices.lines'] as $route) {
            $url = $route === 'admin.invoices.update' ? route($route, $invoice) : route($route);
            $this->actingAs($this->client)->put($url, $data)->assertNotFound();
            $this->actingAs(User::factory()->create(['role' => 'support', 'staff_role_id' => StaffRole::where('slug', 'support')->value('id')]))->put($url, $data)->assertForbidden();
        }
        // A WHMCS invoice, and a line of another invoice.
        $other = $this->hosting('other.com');
        $this->actingAs($this->admin)->put(route('admin.invoices.update', $other), $data)->assertSessionHasNoErrors();
        $invoice->forceFill(['legacy_whmcs_invoice_id' => 77])->save();
        $this->put(route('admin.invoices.update', $invoice), $data)->assertNotFound();
        $this->put(route('admin.invoices.lines'), $data);
        $this->assertStringContainsString('old-name.com', $item->fresh()->description);
    }

    public function test_older_lines_get_the_same_words_and_todays_domain(): void
    {
        $invoice = $this->hosting();
        $service = tap(Service::sole())->update(['domain' => 'today.com']);
        $domain = Domain::create(['user_id' => $this->client->id, 'name' => 'x.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 1, 'expires_at' => '2027-01-05']);
        $set = fn (array $row) => DB::table('invoice_items')->where('id', $invoice->items()->value('id'))->update($row);
        $migration = require database_path('migrations/2026_12_30_000003_invoice_notes_and_line_periods.php');
        foreach ([
            [['kind' => 'new_service', 'description' => 'Hosting — Seed (1 month) for old-name.com'], 'Hosting — Seed - today.com (30/12/2026 - 29/01/2027)'],
            [['kind' => 'renew_service', 'description' => 'Renewal: Hosting — Seed for old-name.com (30 Dec 2026 to 30 Jan 2027)'], 'Hosting — Seed - today.com (30/12/2026 - 29/01/2027)'],
            [['kind' => 'new_domain', 'description' => 'Domain registration: x.in (2 years)', 'meta' => '{"years":2}'], 'Domain Registration - x.in - 2 Year/s (30/12/2026 - 29/12/2028)'],
            [['kind' => 'renew_domain', 'domain_id' => $domain->id, 'description' => 'Domain renewal: x.in (1 year, new expiry 5 Jan 2028)', 'meta' => '{"years":1}'], 'Domain Renewal - x.in - 1 Year/s (05/01/2027 - 04/01/2028)'],
        ] as [$row, $printed]) {
            $set($row);
            $migration->up();
            $migration->up(); // running it twice changes nothing more
            $this->assertSame($printed, $invoice->items()->sole()->publicDescription());
        }
    }
}
