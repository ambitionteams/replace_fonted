<?php

namespace Tests\Feature\Admin;

use App\Mail\InvoiceMail;
use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

/** Staff make an invoice for a client and email it (owner 2026-12-28). */
class ManualInvoiceTest extends BillingTestCase
{
    private User $client;

    private Service $service;

    private Domain $domain;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        Mail::fake();
        $this->client = User::factory()->billedIn()->create();
        $this->service = Service::create(['user_id' => $this->client->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually', 'domain' => 'myshop.in',
            'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 1200, 'activated_at' => now()->subYear(), 'next_due_at' => now()->addDays(5)]);
        $this->domain = Domain::create(['user_id' => $this->client->id, 'name' => 'myshop.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR',
            'recurring_amount' => 700, 'expires_at' => now()->addDays(7)]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function create(array $data = [])
    {
        return $this->post(route('admin.invoices.store'), $data + ['user_id' => $this->client->id, 'currency' => 'INR', 'due_at' => today()->addDays(7)->toDateString()]);
    }

    public function test_an_invoice_with_renewals_and_a_free_line_is_made_emailed_and_extends_the_service_when_paid(): void
    {
        $this->get(route('admin.invoices'))->assertOk()->assertSee(route('admin.invoices.create'));
        $this->get(route('admin.clients.show', $this->client))->assertOk()->assertSee(route('admin.invoices.create', ['client' => $this->client->id]));
        $this->get(route('admin.renewals'))->assertOk()->assertSee('pick=domain%3A'.$this->domain->id, false);
        $this->get(route('admin.invoices.create', ['find' => $this->client->email]))->assertOk()->assertSee($this->client->name);
        $this->get(route('admin.invoices.create', ['client' => $this->client->id, 'pick' => 'domain:'.$this->domain->id]))->assertOk()->assertSee('myshop.in')->assertSee('checked', false);

        $this->create(['services' => [$this->service->id], 'domains' => [$this->domain->id], 'years' => [$this->domain->id => 2],
            'lines' => [['description' => 'Website changes', 'amount' => '500'], ['description' => '', 'amount' => '']], 'send' => '1'])->assertSessionHasNoErrors()->assertSessionHas('status');

        $invoice = Invoice::sole();
        $this->assertEquals([3100, 558, 3658], [(float) $invoice->subtotal, $invoice->taxTotal(), (float) $invoice->total]);
        $this->assertSame(['renew_service', 'renew_domain', 'custom'], $invoice->items->pluck('kind')->all());
        $this->assertSame(['unpaid', today()->addDays(7)->toDateString()], [$invoice->status, $invoice->due_at->toDateString()]);
        Mail::assertSent(InvoiceMail::class, fn (InvoiceMail $m) => $m->hasTo($this->client->email) && $m->invoice->is($invoice));
        $mail = Mail::sent(InvoiceMail::class)->first();
        $text = $mail->render();
        foreach (["Dear {$this->client->name},", 'Website changes', '3,658.00', 'contact our support team', 'log in to your client area'] as $words) {
            $this->assertStringContainsString($words, $text);
        }
        $this->assertStringNotContainsString('http', $text);
        $this->assertCount(1, $mail->attachments());
        $this->assertTrue(AuditLog::where('action', 'invoice.created_by_staff')->exists() && AuditLog::where('action', 'invoice.emailed')->exists());

        // Paid: the service and the domain follow the renewal, the client sees the invoice.
        $due = $this->service->next_due_at;
        $this->actingAs($this->client)->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);
        $this->assertTrue($this->service->fresh()->next_due_at->isSameDay($due->copy()->addYear()));
        $this->assertSame(['renew', 2], [$this->domain->fresh()->pending_action, $this->domain->fresh()->pending_years]);
        $this->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertSee('Website changes');
    }

    public function test_create_only_sends_nothing_until_email_is_pressed(): void
    {
        $this->create(['lines' => [['description' => 'Setup', 'amount' => '100']], 'send' => '0'])->assertSessionHasNoErrors();
        Mail::assertNothingOutgoing();
        $invoice = Invoice::sole();
        $this->get(route('admin.invoices.show', $invoice))->assertOk()->assertSee('Email to client');
        $this->post(route('admin.invoices.email', $invoice))->assertSessionHas('status');
        Mail::assertSent(InvoiceMail::class, 1);

        $invoice->update(['status' => 'cancelled']);
        $this->post(route('admin.invoices.email', $invoice))->assertNotFound();
        $this->get(route('admin.invoices.show', $invoice))->assertOk()->assertDontSee('Email to client');
    }

    public function test_wrong_input_makes_no_invoice(): void
    {
        $other = Domain::create(['user_id' => User::factory()->billedIn()->create()->id, 'name' => 'other.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 700, 'expires_at' => now()->addDays(7)]);
        $this->create()->assertSessionHasErrors('renew');
        $this->create(['domains' => [$other->id]])->assertSessionHasErrors('renew');
        $this->create(['domains' => [$this->domain->id], 'years' => [$this->domain->id => 10]])->assertSessionHasErrors('renew');
        $this->create(['services' => [$this->service->id], 'currency' => 'USD'])->assertSessionHasErrors('currency');
        $this->create(['lines' => [['description' => 'No amount', 'amount' => '']]])->assertSessionHasErrors('lines.0.amount');
        $this->create(['lines' => [['description' => 'Minus', 'amount' => '-5']]])->assertSessionHasErrors('lines.0.amount');
        $this->create(['lines' => [['description' => 'Late', 'amount' => '5']], 'due_at' => today()->subDay()->toDateString()])->assertSessionHasErrors('due_at');
        $this->create(['user_id' => auth()->id(), 'lines' => [['description' => 'Staff', 'amount' => '5']]])->assertSessionHasErrors('user_id');
        $this->assertSame(0, Invoice::count());

        // One open renewal invoice per item.
        $this->create(['services' => [$this->service->id]])->assertSessionHasNoErrors();
        $this->create(['services' => [$this->service->id]])->assertSessionHasErrors('renew');
        $this->assertSame(1, Invoice::count());
    }

    public function test_only_staff_who_manage_invoices(): void
    {
        $this->create(['lines' => [['description' => 'Setup', 'amount' => '100']]]);
        $invoice = Invoice::sole();
        $this->actingAs(User::factory()->create(['role' => 'support']));
        $this->get(route('admin.invoices.create'))->assertForbidden();
        $this->create(['lines' => [['description' => 'X', 'amount' => '1']]])->assertForbidden();
        $this->post(route('admin.invoices.email', $invoice))->assertForbidden();
        $this->actingAs($this->client);
        $this->get(route('admin.invoices.create'))->assertNotFound();
        $this->create(['lines' => [['description' => 'X', 'amount' => '1']]])->assertNotFound();
        $this->assertSame(1, Invoice::count());
        Mail::assertNothingOutgoing();
    }
}
