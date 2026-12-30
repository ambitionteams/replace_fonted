<?php

namespace Tests\Feature\Vps;

use App\Mail\TicketReplied;
use App\Mail\VpsLoginReady;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

/**
 * Owner 2026-12-14: a KVM VPS without automation is built by hand. After payment it stays pending; staff enter the IP
 * and root login, which activates it, opens a "VPS login details" ticket for the client (PuTTY / SSH) and emails them
 * that it is there (never the password). The client sees the SSH details on the service page.
 */
class ManualVpsHandoverTest extends BillingTestCase
{
    private const PLAN = 'vps-dev-in-launch';

    private const PASSWORD = 'Rt7#kqP2vLx9';

    public function test_paid_vps_waits_then_staff_hand_over_the_root_login_with_a_ticket(): void
    {
        config(['admin.require_two_factor' => false]);
        Mail::fake();

        // 1. The client orders and pays: no automation on the plan, so it waits for staff.
        $client = $this->withPlanInCart(User::factory()->billedIn('27')->create(['name' => 'Ravi Kumar']), self::PLAN, 'monthly');
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1'])->assertSessionHasNoErrors();
        $this->post(route('invoices.test.complete', Invoice::latest('id')->first()), ['outcome' => 'success']);
        $service = Service::where('user_id', $client->id)->sole();
        $this->assertSame('pending', $service->status);
        $this->assertNull($service->next_due_at);
        $this->get(route('dashboard.vps'))->assertOk()->assertSee('Your login details will arrive in a support ticket');

        // 2. Staff enter the login and activate.
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Deepak']);
        $this->actingAs($admin)->get(route('admin.services.show', $service))->assertOk()
            ->assertSee('VPS login details')->assertSee('Please accept the order first')->assertSee('Save login details');
        foreach ([route('admin.orders.show', $service->order_id), route('admin.services.show', $service)] as $page) { // what to order at the supplier
            $this->get($page)->assertOk()->assertSeeInOrder(['CPU:', '2 vCPU', 'RAM:', '3 GB', 'Storage:', '60 GB SSD', 'Bandwidth:', '900 GB / month', 'Location:', 'India', 'IP:', '2 IPv4 addresses']);
        }
        $login = ['ip_address' => '203.0.113.10', 'ssh_port' => 22, 'username' => 'root', 'password' => self::PASSWORD,
            'os' => 'Ubuntu 24.04', 'activate' => '1', 'ticket' => '1'];
        $this->put(route('admin.services.login-details', $service), $login)->assertSessionHas('error');
        $this->assertSame(['pending', 0], [$service->fresh()->status, Ticket::count()]); // no login before the order is accepted
        $this->post(route('admin.orders.status', $service->order_id), ['action' => 'accept'])->assertSessionHas('status');
        $this->get(route('admin.services.show', $service))->assertDontSee('Please accept the order first')->assertDontSee('Save login details');
        $this->put(route('admin.services.login-details', $service), $login)->assertSessionHasNoErrors()->assertSessionHas('status');

        $service->refresh();
        $this->assertSame(['active', '203.0.113.10', 'root', self::PASSWORD], [$service->status, $service->ip_address, $service->username, $service->password]);
        $this->assertNotSame(self::PASSWORD, $service->getRawOriginal('password'));
        $this->assertTrue($service->next_due_at->isSameDay(now()->addMonthNoOverflow()));

        // 3. The ticket is in the client's name with the details for PuTTY / SSH; the email only points to it.
        $ticket = Ticket::where('user_id', $client->id)->sole();
        $this->assertSame([$service->id, 'VPS login details: 203.0.113.10'], [$ticket->service_id, $ticket->subject]);
        $body = $ticket->messages()->sole()->body;
        foreach (['This is your login details', 'IP address: 203.0.113.10', 'Username: root', 'Password: '.self::PASSWORD, 'PuTTY', 'ssh root@203.0.113.10'] as $text) {
            $this->assertStringContainsString($text, $body);
        }
        Mail::assertSent(VpsLoginReady::class, function (VpsLoginReady $m) use ($client, $ticket) {
            $text = $m->render();

            return $m->hasTo($client->email) && str_contains($text, '#'.$ticket->number) && ! str_contains($text, self::PASSWORD);
        });
        Mail::assertNotSent(TicketReplied::class);
        $this->assertStringNotContainsString(self::PASSWORD, json_encode(AuditLog::where('action', 'service.vps_login_saved')->sole()->toArray()));

        // 4. The client sees the SSH details; the password only after pressing Show password.
        $this->actingAs($client)->get(route('dashboard.vps'))->assertSee('Manage server')->assertSee(route('dashboard.servers.show', $service))->assertSee('203.0.113.10');
        $this->get(route('dashboard.services.show', $service))->assertOk()
            ->assertSee('Server login (SSH)')->assertSee('203.0.113.10')->assertSee('Ticket #'.$ticket->number)
            ->assertSee('Show password')->assertDontSee(self::PASSWORD);
        $this->post(route('dashboard.services.server-password', $service))->assertOk()->assertSee(self::PASSWORD);
        $this->get(route('dashboard.tickets.show', $ticket))->assertOk()->assertSee('PuTTY');

        // Another client gets nothing.
        $this->actingAs(User::factory()->create())->post(route('dashboard.services.server-password', $service))->assertNotFound();

        // Saving again without a password keeps it and opens no second ticket unless asked.
        $this->actingAs($admin)->put(route('admin.services.login-details', $service), ['ip_address' => '203.0.113.11', 'ssh_port' => 2222, 'username' => 'root'])
            ->assertSessionHasNoErrors();
        $this->assertSame([self::PASSWORD, '203.0.113.11', 1], [$service->fresh()->password, $service->fresh()->ip_address, Ticket::count()]);
    }
}
