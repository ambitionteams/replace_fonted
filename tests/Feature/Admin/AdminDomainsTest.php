<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\Registrar;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\BillingTestCase;

class AdminDomainsTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function makeDomain(User $user, array $attrs = []): Domain
    {
        return Domain::create($attrs + [
            'user_id' => $user->id,
            'name' => 'demo-shop.in',
            'tld' => 'in',
            'status' => 'active',
            'currency' => 'INR',
            'recurring_amount' => 799,
            'auto_renew' => true,
            'registrar_lock' => true,
            'registered_at' => now()->subMonths(6),
            'expires_at' => now()->addMonths(6)->startOfDay(),
        ]);
    }

    public function test_scalable_table_filters_and_per_page_pagination(): void
    {
        $admin = $this->admin();
        $clientA = User::factory()->billedIn()->create(['email' => 'alpha@example.in', 'client_number' => 5001]);
        $clientB = User::factory()->billedIn()->create(['email' => 'beta@example.in', 'client_number' => 5002]);
        $reg = Registrar::create(['module' => 'bigrock', 'name' => 'BigRock', 'is_active' => true, 'credentials' => []]);

        $this->makeDomain($clientA, ['name' => 'alpha-store.in', 'registrar_id' => $reg->id, 'expires_at' => now()->addDays(15)]);
        $this->makeDomain($clientB, ['name' => 'beta-cloud.com', 'tld' => 'com', 'auto_renew' => false, 'status' => 'expired', 'expires_at' => now()->subDays(5)]);

        $this->actingAs($admin)->get(route('admin.domains', ['per_page' => 100]))
            ->assertOk()
            ->assertSee('alpha-store.in')
            ->assertSee('beta-cloud.com')
            ->assertSee('Export CSV');

        // Filter by client number, registrar, mapping, and expiry window
        $this->get(route('admin.domains', ['q' => '5001']))->assertOk()->assertSee('alpha-store.in')->assertDontSee('beta-cloud.com');
        $this->get(route('admin.domains', ['registrar' => $reg->id]))->assertOk()->assertSee('alpha-store.in')->assertDontSee('beta-cloud.com');
        $this->get(route('admin.domains', ['mapped' => '0']))->assertOk()->assertSee('beta-cloud.com')->assertSee('alpha-store.in')->assertDontSee('Auto-renew');
        $this->get(route('admin.domains', ['expiring' => '30']))->assertOk()->assertSee('alpha-store.in')->assertDontSee('beta-cloud.com');
        $this->get(route('admin.domains', ['expiring' => 'expired']))->assertOk()->assertSee('beta-cloud.com')->assertDontSee('alpha-store.in');
    }

    public function test_csv_export_streams_filtered_domains_with_excel_bom_and_formula_guard(): void
    {
        $admin = $this->admin();
        $client = User::factory()->billedIn()->create(['name' => '=CMD()', 'email' => 'csv@example.in', 'client_number' => 9001]);
        $this->makeDomain($client, ['name' => 'export-me.in']);
        $this->makeDomain($client, ['name' => 'skip-me.com', 'tld' => 'com', 'status' => 'cancelled']);

        $this->actingAs($client)->get(route('admin.domains.export'))->assertNotFound();

        $res = $this->actingAs($admin)->get(route('admin.domains.export', ['status' => 'active']))->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('Content-Type'));
        $body = $res->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $this->assertStringContainsString('export-me.in', $body);
        $this->assertStringNotContainsString('skip-me.com', $body);
        $this->assertStringContainsString("'=CMD()", $body);
        $this->assertTrue(AuditLog::where('action', 'domain.exported')->exists());
    }

    public function test_renewal_list_by_expiry_dates_and_months_exports_for_excel(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-01 10:00'));
        $admin = $this->admin();
        $client = User::factory()->billedIn()->create(['phone' => '+91 99887 76655']);
        $this->makeDomain($client, ['name' => 'dec-renew.in', 'expires_at' => '2026-12-20']);
        $this->makeDomain($client, ['name' => 'jan-renew.in', 'expires_at' => '2027-01-15']);
        $this->makeDomain($client, ['name' => 'feb-renew.in', 'expires_at' => '2027-02-25']);
        $this->makeDomain($client, ['name' => 'later.in', 'expires_at' => '2027-06-01']);

        $this->actingAs($admin)->get(route('admin.domains', ['from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk()
            ->assertSee('dec-renew.in')->assertDontSee('jan-renew.in')->assertSee('Expires from');
        $this->get(route('admin.domains', ['expiring' => '60']))->assertOk()->assertSee('jan-renew.in')->assertDontSee('feb-renew.in');
        $this->get(route('admin.domains', ['expiring' => '90']))->assertOk()->assertSee('feb-renew.in')->assertDontSee('later.in');
        $this->get(route('admin.domains', ['from' => 'not-a-date']))->assertOk()->assertSee('later.in');

        $res = $this->get(route('admin.domains.export', ['from' => '2026-12-01', 'to' => '2027-01-31']))->assertOk();
        $this->assertStringContainsString('domain-renewals-2026-12-01-to-2027-01-31.csv', (string) $res->headers->get('content-disposition'));
        $csv = $res->streamedContent();
        $this->assertStringContainsString('dec-renew.in', $csv);
        $this->assertStringContainsString('jan-renew.in', $csv);
        $this->assertStringContainsString('99887', $csv);
        $this->assertStringNotContainsString('feb-renew.in', $csv);
    }

    public function test_bulk_actions_and_row_toggles_update_domains(): void
    {
        $admin = $this->admin();
        $client = User::factory()->billedIn()->create();
        $d1 = $this->makeDomain($client, ['name' => 'bulk-one.in', 'auto_renew' => true, 'registrar_lock' => true]);
        $d2 = $this->makeDomain($client, ['name' => 'bulk-two.in', 'auto_renew' => true, 'registrar_lock' => true]);

        // Auto-renew is gone from the admin (owner 2026-12-15: renewals are done by hand).
        $this->actingAs($admin)->post(route('admin.domains.bulk'), ['bulk_action' => 'auto_renew_off', 'ids' => [$d1->id, $d2->id]])->assertSessionHasErrors('bulk_action');
        $this->post(route('admin.domains.bulk'), ['bulk_action' => 'lock_off', 'ids' => [$d2->id]])->assertSessionHas('status');
        $this->assertFalse($d2->fresh()->registrar_lock);
        $this->assertTrue($d1->fresh()->auto_renew);

        $this->post(route('admin.domains.action', $d1), ['action' => 'toggle_lock'])->assertSessionHas('status');
        $this->assertFalse($d1->fresh()->registrar_lock);
    }

    public function test_ticked_domains_on_an_order_are_marked_active_cancelled_or_deleted_together(): void
    {
        $admin = $this->admin();
        $client = User::factory()->billedIn()->create();
        $order = \App\Models\Order::create(['user_id' => $client->id, 'number' => 'ORD-BULK-1', 'currency' => 'INR', 'status' => 'active', 'total' => 0]);
        $pending = fn (string $name) => $this->makeDomain($client, [
            'name' => $name, 'order_id' => $order->id, 'status' => 'pending', 'pending_action' => 'register', 'pending_years' => 2,
            'pending_since' => now(), 'registered_at' => null, 'expires_at' => null,
        ]);
        $a = $pending('bulk-a.in');
        $b = $pending('bulk-b.in');
        $c = $pending('bulk-c.in');
        $live = $this->makeDomain($client, ['name' => 'bulk-live.in', 'order_id' => $order->id]);

        // The order page lists its domains with a tick box and the shared "With selected" bar.
        $this->actingAs($admin)->get(route('admin.orders.show', $order))->assertOk()
            ->assertSee('order-domains-bulk', false)->assertSee('value="'.$a->id.'"', false)->assertSee('Cancel domains');

        $this->from(route('admin.orders.show', $order))
            ->post(route('admin.domains.bulk'), ['bulk_action' => 'mark_active', 'ids' => [$a->id, $live->id]])
            ->assertRedirect(route('admin.orders.show', $order))->assertSessionHas('status', fn ($m) => str_contains($m, 'Marked 1 domain active') && str_contains($m, 'bulk-live.in'));
        $a->refresh();
        $this->assertSame('active', $a->status);
        $this->assertNull($a->pending_action);
        $this->assertSame(now()->addYears(2)->toDateString(), $a->expires_at->toDateString());

        $this->post(route('admin.domains.bulk'), ['bulk_action' => 'cancel', 'ids' => [$b->id, $c->id]])->assertSessionHas('status');
        $this->assertSame('cancelled', $b->fresh()->status);
        $this->assertNull($c->fresh()->pending_action);
        $this->assertSame(2, AuditLog::where('action', 'domain.cancelled')->count());

        // Delete never removes an active domain.
        $this->post(route('admin.domains.bulk'), ['bulk_action' => 'delete', 'ids' => [$b->id, $live->id]])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Deleted 1 domain') && str_contains($m, 'cannot be deleted'));
        $this->assertNull(Domain::find($b->id));
        $this->assertNotNull(Domain::find($live->id));
        $this->assertTrue(AuditLog::where('action', 'domain.deleted')->exists());

        // The domain list carries the same actions.
        $this->get(route('admin.domains'))->assertOk()->assertSee('Mark active (registered by hand)')->assertSee('data-select-all="domain-row-check"', false);
    }

    public function test_domain_detail_page_updates_registrar_billing_lock_and_nameservers(): void
    {
        $admin = $this->admin();
        $registrar = Registrar::create([
            'module' => 'cosmotown',
            'name' => 'Cosmotown',
            'is_active' => true,
            'credentials' => ['api_key' => 'CT-KEY', 'base_url' => 'https://api.cosmotown.example/v1'],
        ]);
        Http::fake(['*' => Http::response(['success' => true, 'data' => []])]);

        $client = User::factory()->billedIn()->create();
        $domain = $this->makeDomain($client, ['name' => 'manage-me.in']);

        $this->actingAs($admin)->get(route('admin.domains.show', $domain))
            ->assertOk()
            ->assertSee('Registration, registrar &amp; billing', false)
            ->assertSee('Nameservers');

        $this->put(route('admin.domains.update', $domain), [
            'registrar_id' => $registrar->id,
            'status' => 'active',
            'registered_at' => '2026-01-10',
            'expires_at' => '2028-01-10',
            'first_payment_amount' => '699.00',
            'recurring_amount' => '899.00',
            'auto_renew' => '0',
            'registrar_lock' => '1',
        ])->assertSessionHas('status');

        $domain->refresh();
        $this->assertSame($registrar->id, $domain->registrar_id);
        $this->assertSame('2028-01-10', $domain->expires_at->toDateString());
        $this->assertSame('899.00', (string) $domain->recurring_amount);
        $this->assertFalse($domain->auto_renew);

        $this->post(route('admin.domains.action', $domain), [
            'action' => 'nameservers',
            'ns_list' => ['ns1.customdns.in', 'ns2.customdns.in', '', ''],
        ])->assertSessionHas('status');

        $this->assertSame(['ns1.customdns.in', 'ns2.customdns.in'], $domain->fresh()->nameservers);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/domains/manage-me.in/nameservers')
            && $r['nameservers'] === ['ns1.customdns.in', 'ns2.customdns.in']);
    }
    public function test_live_nameserver_check_labels_every_domain_and_staff_filter_by_it(): void
    {
        config(['billing.nameservers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']]);
        \App\Models\Server::create(['name' => 'WHM 1', 'module' => 'cpanel', 'hostname' => 'whm1.example.in', 'username' => 'root', 'credentials' => 'x', 'nameservers' => ['ns1.whm1.example.in', 'ns2.whm1.example.in']]);
        $answers = [
            'ours-shop.in' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in'],
            'server-ns.in' => ['ns1.whm1.example.in', 'ns2.whm1.example.in'],
            'elsewhere.in' => ['dana.ns.cloudflare.com', 'ivan.ns.cloudflare.com'],
            'moving.in' => ['ns1.oldhost.net', 'ns2.oldhost.net'],
            'lapsed.in' => [],
        ];
        $this->app->instance(\App\Services\Dns\NsLookup::class, new class($answers) extends \App\Services\Dns\NsLookup
        {
            public function __construct(private array $answers) {}

            public function nameservers(string $domain): array
            {
                return $this->answers[$domain] ?? [];
            }

            public function forget(string $domain): void {}
        });

        $client = User::factory()->billedIn()->create();
        foreach (array_keys($answers) as $name) {
            $this->makeDomain($client, ['name' => $name] + ($name === 'moving.in' ? ['nameservers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']] : []));
        }
        $this->makeDomain($client, ['name' => 'gone.in', 'status' => 'cancelled']);

        $this->artisan('domains:check-ns')->assertSuccessful();

        $status = Domain::pluck('ns_status', 'name')->all();
        $this->assertSame(['ours-shop.in' => 'ours', 'server-ns.in' => 'ours', 'elsewhere.in' => 'other', 'moving.in' => 'waiting', 'lapsed.in' => 'none', 'gone.in' => null], $status);
        $this->assertSame(['dana.ns.cloudflare.com', 'ivan.ns.cloudflare.com'], Domain::where('name', 'elsewhere.in')->first()->ns_live);
        $this->assertDatabaseHas('cron_runs', ['command' => 'domains:check-ns', 'status' => 'ok']);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.domains'))->assertOk()
            ->assertSee('Live nameservers')->assertSeeText('Our nameservers: 2')->assertSeeText('Saved, not live yet: 1')->assertSee('dana.ns.cloudflare.com');
        $this->get(route('admin.domains', ['ns' => 'other']))->assertOk()->assertSee('elsewhere.in')->assertDontSee('ours-shop.in');
        $this->get(route('admin.domains', ['ns' => 'unchecked']))->assertOk()->assertSee('gone.in')->assertDontSee('elsewhere.in');

        // Check one now from its page; a client nameserver change queues it for the next run.
        $elsewhere = Domain::where('name', 'elsewhere.in')->first();
        $this->post(route('admin.domains.action', $elsewhere), ['action' => 'check_ns'])->assertSessionHas('status');
        $this->get(route('admin.domains.show', $elsewhere))->assertOk()->assertSee('Live on public DNS')->assertSee('Other nameservers');

        $this->makeDomain($client, ['name' => 'whmcs-waiting.in', 'status' => 'pending', 'legacy_whmcs_domain_id' => 77]);
        $this->get(route('admin.domains'))->assertSeeText('Pending in WHMCS: 1');
        $this->get(route('admin.domains', ['whmcs_pending' => 1]))->assertOk()->assertSee('whmcs-waiting.in')->assertDontSee('ours-shop.in');

        $csv = $this->get(route('admin.domains.export', ['ns' => 'ours']))->streamedContent();
        $this->assertStringContainsString('Nameserver Check', $csv);
        $this->assertStringContainsString('ours-shop.in', $csv);
        $this->assertStringNotContainsString('elsewhere.in', $csv);
    }
}
