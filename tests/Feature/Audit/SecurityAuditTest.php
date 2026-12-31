<?php

namespace Tests\Feature\Audit;

use App\Models\{Domain, McpToken, Registrar, Service, User};
use App\Services\Registrars\DomainOperations;
use App\Services\Pricing\PricingService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{DB, Http, Mail};
use Tests\Feature\Billing\BillingTestCase;

class SecurityAuditTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        Mail::fake();
    }

    private function server(User $u): Service
    {
        return Service::create(['user_id' => $u->id, 'plan_slug' => collect(app(PricingService::class)->plans('vps'))->keys()->first() ?? 'vps', 'group' => 'vps', 'cycle' => 'monthly',
            'domain' => 'vps.test', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 500, 'activated_at' => now(), 'next_due_at' => now()->addMonth(),
            'ip_address' => '192.0.2.9', 'username' => 'root', 'password' => 'Root-Secret-99!']);
    }

    public function test_reveal_is_locked_while_logged_in_as_client(): void
    {
        $client = User::factory()->billedIn()->create();
        $s = $this->server($client);
        $this->assertTrue($s->hasServerLogin());
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.clients.login-as', $client))->assertRedirect();
        $locked = $this->post(route('dashboard.services.server-password', $s));
        $r = $this->post(route('dashboard.servers.reveal', $s));
        $this->assertStringNotContainsString('Root-Secret-99!', (string) $r->getContent());
    }

    public function test_csv_cell_cannot_be_broken_out_of(): void
    {
        User::factory()->create(['name' => 'x\\",=1+1,"']);
        $csv = $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.clients.export'))->assertOk()->streamedContent();
        $line = collect(explode("\n", $csv))->first(fn ($l) => str_contains($l, '=1+1'));
        // RFC 4180 reading (Excel, Sheets): no escape character
        $cells = str_getcsv($line, ',', '"', '');
        $this->assertNotContains('=1+1', $cells);
    }

    public function test_registrar_key_is_not_stored_when_the_api_times_out(): void
    {
        // the text Guzzle really gives, from a closed loopback port
        try {
            (new \GuzzleHttp\Client)->get('http://127.0.0.1:1/api3.json', ['query' => ['key' => 'SECRETKEY123', 'command' => 'x'], 'connect_timeout' => 3]);
            $text = '';
        } catch (\Throwable $e) {
            $text = $e->getMessage();
        }
        $this->assertStringContainsString('SECRETKEY123', $text);

        $leaks = [];
        foreach (['dynadot' => ['api_key' => 'SECRETKEY123'], 'namesilo' => ['api_key' => 'SECRETKEY123'], 'connectreseller' => ['api_key' => 'SECRETKEY123'], 'vebonix' => ['auth_userid' => '1', 'api_key' => 'SECRETKEY123']] as $module => $cred) {
            if (! config("registrars.modules.{$module}") && ! config("registrars.{$module}")) {
                $leaks[] = "?{$module}";
            }
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake(fn ($req) => throw new ConnectionException('cURL error 28: Operation timed out for '.$req->url()));
            $reg = Registrar::create(['name' => $module, 'module' => $module, 'credentials' => $cred, 'is_active' => true]);
            $d = Domain::create(['user_id' => User::factory()->create()->id, 'name' => "{$module}.in", 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 1, 'registrar_id' => $reg->id, 'mapped_at' => now()]);
            app(DomainOperations::class)->sync($d);
            $audit = DB::table('audit_logs')->where('action', 'domain.registrar_failed')->latest('id')->value('meta');
            if (str_contains((string) $d->fresh()->sync_error, 'SECRETKEY123')) {
                $leaks[] = $module;
            }
        }
        $page = $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.domains.show', $d))->getContent();
        $this->assertSame([], $leaks);
    }
}
