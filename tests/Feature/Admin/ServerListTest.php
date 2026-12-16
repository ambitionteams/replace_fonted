<?php

namespace Tests\Feature\Admin;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\BillingTestCase;

/** Owner 2026-12-16: inactive servers fold away (kept, not deleted) and every server shows its IP. */
class ServerListTest extends BillingTestCase
{
    public function test_active_servers_on_top_inactive_folded_and_ips_shown(): void
    {
        config(['admin.require_two_factor' => false]);
        Http::fake(['*' => Http::response(['metadata' => ['result' => 1], 'data' => []])]);
        $live = Server::create(['name' => 'CentreServer', 'module' => 'cpanel', 'hostname' => 'sgp.centreserver.com', 'ip_address' => '103.1.2.3',
            'username' => 'root', 'credentials' => 'T', 'is_active' => true]);
        Server::create(['name' => 'Old WHMCS box', 'module' => 'cpanel', 'hostname' => '198.51.100.7', 'username' => 'root', 'credentials' => '', 'is_active' => false]);
        $admin = User::factory()->create(['role' => 'admin']);

        $html = $this->actingAs($admin)->get(route('admin.servers'))->assertOk()
            ->assertSee('103.1.2.3')->assertSee('Inactive servers (1)')->getContent();
        // The inactive one sits after the fold, the active one before it.
        $this->assertGreaterThan(strpos($html, 'CentreServer'), strpos($html, 'Old WHMCS box'));
        $this->assertGreaterThan(strpos($html, 'id="inactive-servers"'), strpos($html, 'Old WHMCS box'));
        // A hostname that is an IP becomes the server's IP; nothing was deleted.
        $this->assertSame('198.51.100.7', Server::where('name', 'Old WHMCS box')->value('ip_address'));
        $this->assertSame(2, Server::count());
        $this->postJson(route('admin.servers.live', $live))->assertOk()->assertJsonPath('host', fn ($h) => str_contains($h, '103.1.2.3'));
    }
}
