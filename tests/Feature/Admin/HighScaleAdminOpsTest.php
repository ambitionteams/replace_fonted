<?php

namespace Tests\Feature\Admin;

use App\Mail\InvoiceReminder;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Service;
use App\Models\StaffRole;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Billing\WalletService;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

class HighScaleAdminOpsTest extends BillingTestCase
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

    public function test_per_page_selector_paginates_and_validates_on_all_five_admin_tables(): void
    {
        $admin = $this->admin();
        $clients = User::factory()->count(30)->billedIn()->create();
        $owner = $clients->first();

        for ($i = 1; $i <= 28; $i++) {
            $order = Order::create([
                'user_id' => $owner->id, 'number' => 'ORD-HS-'.$i, 'currency' => 'INR',
                'status' => 'pending', 'total' => 500,
            ]);
            Service::create([
                'user_id' => $owner->id, 'order_id' => $order->id, 'plan_slug' => 'starter',
                'group' => 'shared', 'cycle' => 'monthly', 'domain' => "hs{$i}.example.com",
                'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 500,
            ]);
            Invoice::create([
                'user_id' => $owner->id, 'order_id' => $order->id, 'type' => 'tax',
                'status' => 'unpaid', 'currency' => 'INR', 'tax_type' => 'intra', 'tax_rate' => 18,
                'subtotal' => 423.73, 'cgst' => 38.14, 'sgst' => 38.14, 'igst' => 0, 'total' => 500,
                'billing' => ['name' => $owner->name], 'due_at' => now()->addDays(5),
            ]);
            app(WalletService::class)->topUp($owner, $admin, 100, 'INR', 'upi', 'UTR-HS-'.$i);
        }

        $this->actingAs($admin);

        foreach (['admin.clients', 'admin.services', 'admin.invoices', 'admin.orders', 'admin.wallet'] as $route) {
            $resp25 = $this->get(route($route, ['per_page' => 25]))->assertOk();
            $key = match ($route) {
                'admin.clients' => 'clients',
                'admin.services' => 'services',
                'admin.invoices' => 'invoices',
                'admin.orders' => 'orders',
                'admin.wallet' => 'transactions',
            };
            $this->assertSame(25, $resp25->viewData($key)->perPage(), "Failed per_page=25 for {$route}");

            // Invalid per_page falls back cleanly to 50
            $respInvalid = $this->get(route($route, ['per_page' => 999]))->assertOk();
            $this->assertSame(50, $respInvalid->viewData($key)->perPage(), "Failed fallback for {$route}");
        }
    }

    public function test_csv_exports_include_bom_apply_filters_guard_formulas_and_omit_client_secrets(): void
    {
        $admin = $this->admin();
        $client = User::factory()->billedIn()->create([
            'name' => '=SUM(A1:A2)',
            'email' => 'formula@example.com',
            'support_pin' => '654321',
        ]);
        $other = User::factory()->billedIn()->create([
            'name' => 'Other User',
            'email' => 'other@example.com',
        ]);

        $order = Order::create([
            'user_id' => $client->id, 'number' => 'ORD-EXP-1', 'currency' => 'INR',
            'status' => 'pending', 'total' => 1180,
        ]);
        Service::create([
            'user_id' => $client->id, 'order_id' => $order->id, 'plan_slug' => 'starter',
            'group' => 'shared', 'cycle' => 'monthly', 'domain' => '+evil.example.com',
            'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 1000,
        ]);
        Invoice::create([
            'user_id' => $client->id, 'order_id' => $order->id, 'type' => 'tax',
            'status' => 'unpaid', 'currency' => 'INR', 'tax_type' => 'intra', 'tax_rate' => 18,
            'subtotal' => 1000, 'cgst' => 90, 'sgst' => 90, 'igst' => 0, 'total' => 1180,
            'billing' => ['name' => $client->name], 'due_at' => now()->addDays(5),
        ]);
        app(WalletService::class)->topUp($client, $admin, 250, 'INR', 'upi', '@SUM(1+1)');

        // Sales (read-only view permissions) can export all 5 CSVs too
        $this->actingAs($this->sales());

        $clientsCsv = $this->get(route('admin.clients.export', ['q' => 'formula@example.com']))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $clientsCsv);
        $this->assertStringContainsString("'=SUM(A1:A2)", $clientsCsv);
        $this->assertStringNotContainsString('other@example.com', $clientsCsv);
        $this->assertStringNotContainsString('654321', $clientsCsv); // support_pin never leaked

        $servicesCsv = $this->get(route('admin.services.export', ['q' => 'formula@example.com']))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $servicesCsv);
        $this->assertStringContainsString("'+evil.example.com", $servicesCsv);

        $invoicesCsv = $this->get(route('admin.invoices.export', ['status' => 'unpaid']))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $invoicesCsv);
        $this->assertStringContainsString('1180.00', $invoicesCsv);

        $ordersCsv = $this->get(route('admin.orders.export', ['q' => 'ORD-EXP-1']))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $ordersCsv);
        $this->assertStringContainsString('ORD-EXP-1', $ordersCsv);

        $walletCsv = $this->get(route('admin.wallet.export'))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $walletCsv);
        $this->assertStringContainsString("'@SUM(1+1)", $walletCsv);

        $this->assertSame(5, AuditLog::whereIn('action', [
            'client.exported', 'service.exported', 'invoice.exported', 'order.exported', 'wallet.exported',
        ])->count());
    }

    public function test_clients_with_no_active_service_or_domain_can_be_listed_and_exported(): void
    {
        $hosting = User::factory()->billedIn()->create(['email' => 'hosting@example.com']);
        $domainOnly = User::factory()->billedIn()->create(['email' => 'domain@example.com']);
        $idle = User::factory()->billedIn()->create(['email' => 'idle@example.com', 'phone' => '+91 98765 43210']);
        $lapsed = User::factory()->billedIn()->create(['email' => 'lapsed@example.com']);
        User::factory()->billedIn()->create(['email' => 'closed@example.com', 'status' => 'closed']);
        $order = Order::create(['user_id' => $hosting->id, 'number' => 'ORD-USE-1', 'currency' => 'INR', 'status' => 'active', 'total' => 0]);
        Service::create(['user_id' => $hosting->id, 'order_id' => $order->id, 'plan_slug' => 'starter', 'group' => 'shared', 'cycle' => 'monthly',
            'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 500]);
        Service::create(['user_id' => $lapsed->id, 'order_id' => $order->id, 'plan_slug' => 'starter', 'group' => 'shared', 'cycle' => 'monthly',
            'status' => 'terminated', 'currency' => 'INR', 'recurring_amount' => 500]);
        \App\Models\Domain::create(['user_id' => $domainOnly->id, 'name' => 'usingus.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 699]);
        \App\Models\Domain::create(['user_id' => $lapsed->id, 'name' => 'gone.in', 'tld' => 'in', 'status' => 'expired', 'currency' => 'INR', 'recurring_amount' => 699]);

        $this->actingAs($this->sales());
        $this->get(route('admin.clients', ['usage' => 'none']))->assertOk()->assertSee('idle@example.com')->assertSee('lapsed@example.com')
            ->assertDontSee('hosting@example.com')->assertDontSee('domain@example.com')->assertDontSee('closed@example.com')->assertSee('people to follow up');

        $response = $this->get(route('admin.clients.export', ['usage' => 'none']))->assertOk();
        $this->assertStringContainsString('clients-no-active-service-', (string) $response->headers->get('content-disposition'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('idle@example.com', $csv);
        $this->assertStringContainsString('98765', $csv);
        $this->assertStringContainsString('lapsed@example.com', $csv);
        $this->assertStringNotContainsString('hosting@example.com', $csv);
        $this->assertStringNotContainsString('domain@example.com', $csv);

        $this->get(route('admin.clients', ['status' => 'closed']))->assertOk()->assertSee('closed@example.com')->assertDontSee('idle@example.com');
        $this->get(route('admin.clients', ['status' => 'closed', 'usage' => 'none']))->assertOk()->assertSee('closed@example.com');
        $this->get(route('admin.clients', ['usage' => 'using']))->assertOk()->assertSee('hosting@example.com')->assertSee('domain@example.com')->assertDontSee('idle@example.com');
    }

    public function test_bulk_actions_work_and_enforce_permissions_and_safeguards(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $sales = $this->sales();
        $c1 = User::factory()->billedIn()->create();
        $c2 = User::factory()->billedIn()->create();

        $svc1 = Service::create([
            'user_id' => $c1->id, 'plan_slug' => 'manual', 'group' => 'shared', 'cycle' => 'monthly',
            'domain' => 'bulk1.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 299,
        ]);
        $svc2 = Service::create([
            'user_id' => $c2->id, 'plan_slug' => 'manual', 'group' => 'shared', 'cycle' => 'monthly',
            'domain' => 'bulk2.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 299,
        ]);

        $invUnpaid = Invoice::create([
            'user_id' => $c1->id, 'type' => 'tax', 'status' => 'unpaid', 'currency' => 'INR',
            'tax_type' => 'intra', 'tax_rate' => 18, 'subtotal' => 299, 'cgst' => 26.91, 'sgst' => 26.91, 'igst' => 0,
            'total' => 352.82, 'billing' => ['name' => $c1->name], 'due_at' => now()->addDays(4),
        ]);
        $invPaid = Invoice::create([
            'user_id' => $c2->id, 'type' => 'tax', 'status' => 'paid', 'currency' => 'INR',
            'tax_type' => 'intra', 'tax_rate' => 18, 'subtotal' => 299, 'cgst' => 26.91, 'sgst' => 26.91, 'igst' => 0,
            'total' => 352.82, 'billing' => ['name' => $c2->name], 'due_at' => now()->addDays(4), 'paid_at' => now(),
        ]);

        $ordPending = Order::create([
            'user_id' => $c1->id, 'number' => 'ORD-BLK-1', 'currency' => 'INR', 'status' => 'pending', 'total' => 352.82,
        ]);

        // Sales cannot execute any mutating bulk action
        $this->actingAs($sales);
        $this->post(route('admin.services.bulk'), ['bulk_action' => 'suspend', 'ids' => [$svc1->id]])->assertForbidden();
        $this->post(route('admin.clients.bulk'), ['bulk_action' => 'deactivate', 'ids' => [$c1->id]])->assertForbidden();
        $this->post(route('admin.invoices.bulk'), ['bulk_action' => 'cancel', 'ids' => [$invUnpaid->id]])->assertForbidden();
        $this->post(route('admin.orders.bulk'), ['bulk_action' => 'cancel', 'ids' => [$ordPending->id]])->assertForbidden();

        // Admin runs bulk operations cleanly
        $this->actingAs($admin);

        // Services: suspend then unsuspend
        $this->post(route('admin.services.bulk'), ['bulk_action' => 'suspend', 'ids' => [$svc1->id, $svc2->id]])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertSame('suspended', $svc1->fresh()->status);
        $this->assertSame('suspended', $svc2->fresh()->status);

        $this->post(route('admin.services.bulk'), ['bulk_action' => 'unsuspend', 'ids' => [$svc1->id]])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertSame('active', $svc1->fresh()->status);

        // Clients: deactivate c1 & c2 while protecting self ($admin)
        $this->post(route('admin.clients.bulk'), ['bulk_action' => 'deactivate', 'ids' => [$c1->id, $admin->id]])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertSame('inactive', $c1->fresh()->status);
        $this->assertSame('active', $admin->fresh()->status);

        // Invoices: remind unpaid, cancel unpaid (leaves paid untouched)
        $this->post(route('admin.invoices.bulk'), ['bulk_action' => 'remind', 'ids' => [$invUnpaid->id, $invPaid->id]])
            ->assertRedirect()->assertSessionHas('status');
        Mail::assertQueued(InvoiceReminder::class, 1);

        $this->post(route('admin.invoices.bulk'), ['bulk_action' => 'cancel', 'ids' => [$invUnpaid->id, $invPaid->id]])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertSame('cancelled', $invUnpaid->fresh()->status);
        $this->assertSame('paid', $invPaid->fresh()->status);

        // Orders: bulk cancel
        $this->post(route('admin.orders.bulk'), ['bulk_action' => 'cancel', 'ids' => [$ordPending->id]])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertSame('cancelled', $ordPending->fresh()->status);
    }
}
