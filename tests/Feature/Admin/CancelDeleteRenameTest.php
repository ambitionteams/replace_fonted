<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\BillingTestCase;

/** Owner 2026-12-18: Cancel service, delete only what is not live, rename a domain like WHMCS. */
class CancelDeleteRenameTest extends BillingTestCase
{
    private function service(User $client, string $status): Service
    {
        return Service::create(['user_id' => $client->id, 'plan_slug' => 'shared-starter', 'group' => 'shared', 'cycle' => 'annually',
            'domain' => 'site.example', 'status' => $status, 'currency' => 'INR', 'recurring_amount' => 999, 'next_due_at' => now()->addYear()]);
    }

    private function domain(User $client, string $status, string $name = 'oldname.com'): Domain
    {
        return Domain::create(['user_id' => $client->id, 'name' => $name, 'tld' => 'com', 'status' => $status, 'currency' => 'INR',
            'recurring_amount' => 899, 'expires_at' => now()->addYear()]);
    }

    public function test_cancel_changes_only_the_record_and_active_services_are_never_deleted(): void
    {
        config(['admin.require_two_factor' => false]);
        Http::fake();
        $client = User::factory()->create(['role' => 'client']);
        $admin = User::factory()->create(['role' => 'admin']);
        $active = $this->service($client, 'active');

        $this->actingAs($admin)->get(route('admin.services.show', $active))->assertOk()
            ->assertSee('Cancel service')->assertDontSee('svc-delete');

        $this->delete(route('admin.services.destroy', $active))->assertSessionHas('error');
        $this->assertModelExists($active);
        $this->delete(route('admin.services.destroy', $this->service($client, 'suspended')))->assertSessionHas('error');

        $this->post(route('admin.services.cancel', $active), ['reason' => 'Ticket #12'])->assertSessionHas('status');
        Http::assertNothingSent();
        $this->assertSame('cancelled', $active->fresh()->status);
        $this->assertSame('Ticket #12', AuditLog::where('action', 'service.cancelled')->latest('id')->first()->meta['reason']);

        $this->get(route('admin.services.show', $active))->assertSee('svc-delete');
        $this->delete(route('admin.services.destroy', $active))->assertRedirect(route('admin.clients.show', $client));
        $this->assertModelMissing($active);
        $this->assertTrue(AuditLog::where('action', 'service.deleted')->exists());
    }

    public function test_only_inactive_domains_can_be_deleted(): void
    {
        config(['admin.require_two_factor' => false]);
        $client = User::factory()->create(['role' => 'client']);
        $admin = User::factory()->create(['role' => 'admin']);
        $active = $this->domain($client, 'active', 'live.com');
        $gone = $this->domain($client, 'cancelled', 'gone.com');

        $this->actingAs($admin)->delete(route('admin.domains.destroy', $active))->assertSessionHas('error');
        $this->assertModelExists($active);
        $this->get(route('admin.domains.show', $gone))->assertOk()->assertSee('domain-delete');
        $this->delete(route('admin.domains.destroy', $gone))->assertRedirect(route('admin.clients.show', $client));
        $this->assertModelMissing($gone);
    }

    public function test_staff_can_rename_a_domain(): void
    {
        config(['admin.require_two_factor' => false]);
        $client = User::factory()->create(['role' => 'client']);
        $admin = User::factory()->create(['role' => 'admin']);
        $domain = $this->domain($client, 'active');
        $domain->forceFill(['mapped_at' => now()])->save();
        $this->domain($client, 'cancelled', 'taken.com');

        $form = ['registrar_id' => '', 'status' => 'active', 'recurring_amount' => 899, 'registrar_lock' => $domain->registrar_lock ? 1 : null];
        $this->actingAs($admin)->put(route('admin.domains.update', $domain), $form + ['name' => 'taken.com'])->assertSessionHasErrors('name');
        $this->put(route('admin.domains.update', $domain), $form + ['name' => 'Not a domain'])->assertSessionHasErrors('name');

        $this->put(route('admin.domains.update', $domain), $form + ['name' => 'NewBrand.co.in'])->assertSessionHas('status');
        $domain->refresh();
        $this->assertSame(['newbrand.co.in', 'co.in'], [$domain->name, $domain->tld]);
        $this->assertNull($domain->mapped_at);
        $log = AuditLog::where('action', 'domain.renamed')->latest('id')->first();
        $this->assertSame(['oldname.com', 'newbrand.co.in'], [$log->meta['from'], $log->meta['to']]);
    }

    public function test_a_renamed_domain_updates_its_invoice_and_the_hosting_in_the_same_order(): void
    {
        config(['admin.require_two_factor' => false]);
        $client = User::factory()->create(['role' => 'client']);
        $admin = User::factory()->create(['role' => 'admin']);
        $order = \App\Models\Order::forceCreate(['user_id' => $client->id, 'number' => 'ORD-T1', 'currency' => 'INR', 'status' => 'paid', 'total' => 1898]);
        $domain = $this->domain($client, 'pending', 'takenname.com');
        $domain->forceFill(['order_id' => $order->id])->save();
        $hosting = $this->service($client, 'pending');
        $hosting->forceFill(['order_id' => $order->id, 'domain' => 'takenname.com'])->save();
        $other = $this->service($client, 'active'); // another order: untouched
        $other->forceFill(['domain' => 'takenname.com'])->save();
        $invoice = \App\Models\Invoice::forceCreate(['user_id' => $client->id, 'order_id' => $order->id, 'status' => 'paid', 'currency' => 'INR',
            'tax_type' => 'none', 'subtotal' => 1898, 'total' => 1898, 'billing' => [], 'due_at' => now()]);
        $line = $invoice->items()->create(['kind' => 'new_domain', 'domain_id' => $domain->id, 'description' => 'Domain registration: takenname.com (1 year)', 'amount' => 899]);
        $hostLine = $invoice->items()->create(['kind' => 'new_service', 'service_id' => $hosting->id, 'description' => 'Starter (Annually) for takenname.com', 'amount' => 999]);

        $this->actingAs($admin)->get(route('admin.orders.show', $order))->assertOk()->assertSee('Change name');
        $this->put(route('admin.domains.update', $domain), ['name' => 'takenname.in', 'registrar_id' => '', 'status' => 'pending', 'recurring_amount' => 899])
            ->assertSessionHas('status');

        $this->assertSame('Domain registration: takenname.in (1 year)', $line->fresh()->description);
        $this->assertSame('Starter (Annually) for takenname.in', $hostLine->fresh()->description);
        $this->assertSame('899.00', (string) $line->fresh()->amount);
        $this->assertSame('takenname.in', $hosting->fresh()->domain);
        $this->assertSame('takenname.com', $other->fresh()->domain);
        $this->assertSame(2, AuditLog::where('action', 'domain.renamed')->latest('id')->first()->meta['invoice_items']);
    }
}
