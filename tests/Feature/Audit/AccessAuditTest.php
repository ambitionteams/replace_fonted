<?php

namespace Tests\Feature\Audit;

use App\Models\{Domain, DomainTld, EmailLog, HostingPlan, StaffRole, User};
use App\Support\Permissions;
use Illuminate\Support\Facades\{DB, Http, Mail, Queue, Route};
use Tests\Feature\Billing\BillingTestCase;

class AccessAuditTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        Mail::fake();
        Queue::fake();
        Http::fake();
    }

    /** One raw row; every NOT NULL column without a default gets a harmless value. */
    private function row(string $table, array $set = []): int
    {
        foreach (\Illuminate\Support\Facades\Schema::getColumns($table) as $c) {
            $c = (object) $c;
            if ($c->auto_increment || array_key_exists($c->name, $set) || $c->nullable || $c->default !== null) {
                continue;
            }
            $set[$c->name] = match (true) {
                str_contains($c->type, 'date') || str_contains($c->type, 'time') => now()->addDay()->toDateTimeString(),
                str_contains($c->type, 'int') || str_contains($c->type, 'num') || str_contains($c->type, 'dec') => 1,
                str_contains($c->type, 'text') => '[]',
                default => substr(uniqid('x'), -8),
            };
        }

        return DB::table($table)->insertGetId($set);
    }

    /** @return array<string, int|string> route parameter => value, all owned by $u */
    private function records(User $u): array
    {
        $r = ['user' => $u->id];
        $r['service'] = $this->row('services', ['user_id' => $u->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'monthly', 'status' => 'active', 'currency' => 'INR', 'domain' => uniqid().'.in']);
        $r['domain'] = $this->row('domains', ['user_id' => $u->id, 'name' => uniqid().'.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR']);
        $r['record'] = $this->row('dns_records', ['domain_id' => $r['domain'], 'type' => 'A', 'name' => 'www', 'content' => '192.0.2.1']);
        $r['invoice'] = $this->row('invoices', ['user_id' => $u->id, 'status' => 'unpaid', 'type' => 'tax', 'currency' => 'INR', 'tax_type' => 'none', 'billing' => '{}', 'total' => 100, 'subtotal' => 100]);
        $r['creditNote'] = $this->row('credit_notes', ['user_id' => $u->id, 'invoice_id' => $r['invoice'], 'currency' => 'INR', 'tax_type' => 'none']);
        $r['quote'] = $this->row('quotes', ['user_id' => $u->id, 'status' => 'sent', 'currency' => 'INR', 'tax_type' => 'none']);
        $r['ticket'] = $this->row('tickets', ['user_id' => $u->id, 'status' => 'open', 'department' => 'support', 'priority' => 'normal']);
        $msg = $this->row('ticket_messages', ['ticket_id' => $r['ticket'], 'user_id' => $u->id, 'body' => 'x']);
        $r['attachment'] = $this->row('ticket_attachments', ['ticket_message_id' => $msg]);
        $r['key'] = $this->row('ssh_keys', ['user_id' => $u->id]);
        $r['token'] = $this->row('mcp_tokens', ['user_id' => $u->id]);
        $r['transfer'] = $this->row('service_transfers', ['item_type' => 'domain', 'item_id' => $r['domain'], 'from_user_id' => $u->id, 'to_user_id' => User::factory()->create()->id]);
        $r['usdt'] = $this->row('usdt_payments', ['user_id' => $u->id, 'network' => 'bep20', 'credit_currency' => 'USD']);

        return $r;
    }

    private function adminParams(): array
    {
        $r = $this->records(User::factory()->billedIn()->create());
        $r['emailLog'] = $this->row('email_logs', ['user_id' => $r['user']]);
        $r['coupon'] = $this->row('promo_codes');
        $r['provider'] = $this->row('dns_providers', ['driver' => 'cloudflare', 'credentials' => null]);
        $r['registrar'] = $this->row('registrars', ['module' => 'namecheap']);
        $r['payment'] = $this->row('payments', ['invoice_id' => $r['invoice'], 'gateway' => 'manual', 'status' => 'captured', 'currency' => 'INR']);
        $r['run'] = $this->row('import_runs');
        $r['order'] = $this->row('orders', ['user_id' => $r['user'], 'status' => 'pending', 'currency' => 'INR']);
        $r['plan'] = HostingPlan::first()->id;
        $r['server'] = $this->row('servers', ['module' => 'cpanel', 'credentials' => encrypt('x', false)]);
        $r['role'] = $this->row('staff_roles');
        $r['node'] = $this->row('vps_nodes', ['driver' => 'simulator', 'credentials' => encrypt('[]', false)]);

        return $r + ['slug' => 'default', 'gateway' => 'razorpay', 'group' => 'shared', 'module' => 'namecheap'];
    }

    private function urlFor($route, array $params): string
    {
        $use = [];
        foreach ($route->parameterNames() as $n) {
            $this->assertArrayHasKey($n, $params, $route->getName().' needs {'.$n.'}');
            $use[$n] = $params[$n];
        }

        return route($route->getName(), $use);
    }

    public function test_every_admin_route_refuses_guest_client_and_staff_without_permissions(): void
    {
        $params = $this->adminParams();
        $role = $this->row('staff_roles', ['permissions' => '[]']);
        $people = [
            'client' => User::factory()->billedIn()->create(),
            'staff' => User::factory()->create(['role' => 'staff', 'staff_role_id' => $role]),
        ];
        $wrong = [];
        $n = 0;
        $open = 0;
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'admin.')) {
                if (str_starts_with($route->uri(), config('admin.path').'/') || $route->uri() === config('admin.path')) {
                    $wrong[] = 'no admin. name: '.$route->uri();
                }
                continue;
            }
            if (in_array($name, ['admin.login', 'admin.login.store'], true)) {
                continue;
            }
            $n++;
            $needs = Permissions::forRoute($name);
            if ($needs === null) {
                $wrong[] = "{$name}: no permissions.routes entry";
            }
            $url = $this->urlFor($route, $params);
            $method = $route->methods()[0];

            $this->app['auth']->forgetGuards();
            $this->flushSession();
            $res = $this->call($method, $url);
            if ($res->status() !== 302 || ! str_contains((string) $res->headers->get('Location'), '/login')) {
                $wrong[] = "guest {$method} {$name}: ".$res->status().' '.$res->headers->get('Location');
            }
            foreach ($people as $who => $user) {
                $this->actingAs($user);
                $res = $this->call($method, $url);
                if ($who === 'staff' && $needs === []) {
                    $open++;
                    continue;
                }
                if ($res->status() !== ($who === 'client' ? 404 : 403)) {
                    $wrong[] = "{$who} {$method} {$name}: ".$res->status();
                }
            }
        }
        $this->assertSame([], $wrong);
        $this->assertGreaterThan(200, $n);
    }

    public function test_another_clients_records_answer_404_on_every_client_route(): void
    {
        $victim = User::factory()->billedIn()->create();
        $attacker = User::factory()->billedIn()->create();
        $theirs = $this->records($victim);
        $mine = $this->records($attacker);
        $vps = ['ip_address' => '192.0.2.9', 'username' => 'root', 'password' => encrypt('Vps-Secret-99!', false), 'group' => 'vps'];
        $theirs['vps'] = $this->row('services', $vps + ['user_id' => $victim->id, 'plan_slug' => HostingPlan::where('group', 'vps')->first()?->slug ?? 'vps', 'cycle' => 'monthly', 'status' => 'active', 'currency' => 'INR']);
        $before = [];
        $tables = ['services', 'domains', 'dns_records', 'invoices', 'quotes', 'tickets', 'ticket_messages', 'ssh_keys', 'mcp_tokens', 'service_transfers', 'usdt_payments', 'payments'];
        foreach ($tables as $t) {
            $before[$t] = DB::table($t)->get()->toJson();
        }
        $this->actingAs($attacker);
        $wrong = [];
        $n = 0;
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($route->uri(), 'dashboard/') || ! $route->parameterNames() || $name === 'dashboard.services.panel-login.back') { // that one only redirects to the service page {
                continue;
            }
            $p = $theirs;
            if (str_starts_with($name, 'dashboard.usdt.')) {
                $p['payment'] = $theirs['usdt'];
            }
            $sets = str_contains($route->uri(), '{service}') ? [$p, ['service' => $theirs['vps']] + $p] : [$p];
            if (count($route->parameterNames()) === 2) { // my own parent, their child
                [$parent] = $route->parameterNames();
                $sets[] = [$parent => $mine[$parent]] + $p;
            }
            foreach ($sets as $i => $set) {
                $n++;
                $method = $route->methods()[0];
                $res = $this->call($method, $this->urlFor($route, $set));
                if ($res->status() !== 404) {
                    $wrong[] = "{$method} {$name} #{$i}: ".$res->status().' '.$res->headers->get('Location');
                }
            }
        }
        foreach ($tables as $t) {
            if ($before[$t] !== DB::table($t)->get()->toJson()) {
                $wrong[] = "table {$t} changed";
            }
        }
        $this->assertSame([], $wrong);
        // control: the owner does open them, so the 404 is the ownership check
        $this->actingAs($victim);
        foreach (['dashboard.services.show' => 'service', 'dashboard.domains.show' => 'domain', 'dashboard.tickets.show' => 'ticket', 'dashboard.quotes.show' => 'quote', 'dashboard.invoices.show' => 'invoice'] as $name => $key) {
            $this->assertNotSame(404, $this->get(route($name, $theirs[$key]))->status(), $name);
        }
    }
}
