<?php

namespace Tests\Feature\Admin;

use App\Models\Invoice;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Tests\Feature\Billing\BillingTestCase;

/**
 * Owner 2026-12-16: WHMCS unpaid invoices keep their WHMCS number (no "Proforma P-"), tickets show the latest reply first
 * with a button to flip it, and Settings > Other dashboards lists other admin panels (SaluteHost by default) with Open (new tab) and Add dashboard; nothing in the top bar.
 */
class TicketOrderAndSwitchTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
    }

    public function test_an_unpaid_whmcs_invoice_shows_its_whmcs_number_and_ours_stay_proforma(): void
    {
        $client = User::factory()->billedIn()->create();
        $base = ['user_id' => $client->id, 'type' => 'tax', 'status' => 'unpaid', 'currency' => 'INR', 'tax_type' => 'none', 'tax_rate' => 0,
            'subtotal' => 100, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'total' => 100, 'billing' => $client->billingSnapshot(), 'due_at' => now()];
        $whmcs = Invoice::forceCreate($base + ['legacy_whmcs_invoice_id' => 133990]);
        $ours = Invoice::create($base);

        $this->assertSame('133990', $whmcs->displayNumber());
        $this->assertStringStartsWith('Proforma P-', $ours->displayNumber());

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.invoices', ['q' => '133990']))->assertOk()->assertSee('133990')->assertDontSee($ours->displayNumber());
    }

    public function test_tickets_list_and_thread_show_the_latest_reply_first_and_can_flip(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create();
        $old = Ticket::create(['user_id' => $client->id, 'number' => '111111', 'department' => 'technical', 'subject' => 'Old ticket subject', 'priority' => 'normal', 'status' => 'open', 'last_reply_at' => now()->subYear()]);
        Ticket::create(['user_id' => $client->id, 'number' => '222222', 'department' => 'technical', 'subject' => 'New ticket subject', 'priority' => 'normal', 'status' => 'open', 'last_reply_at' => now()->subHour()]);

        $this->actingAs($admin)->get(route('admin.tickets'))->assertOk()->assertSeeInOrder(['New ticket subject', 'Old ticket subject']);
        $this->get(route('admin.tickets', ['sort' => 'oldest']))->assertOk()->assertSeeInOrder(['Old ticket subject', 'New ticket subject']);

        $first = TicketMessage::create(['ticket_id' => $old->id, 'user_id' => $client->id, 'is_staff' => false, 'author_name' => 'Client', 'body' => 'First message here']);
        $first->forceFill(['created_at' => now()->subDays(2)])->save();
        TicketMessage::create(['ticket_id' => $old->id, 'user_id' => $admin->id, 'is_staff' => true, 'author_name' => 'Staff', 'body' => 'Latest answer here']);

        $this->get(route('admin.tickets.show', $old))->assertOk()->assertSeeInOrder(['Send reply', 'Latest answer here', 'First message here'])->assertSee('Show oldest first');
        $this->get(route('admin.tickets.show', [$old, 'order' => 'oldest']))->assertOk()->assertSeeInOrder(['First message here', 'Latest answer here', 'Send reply']);
        $this->get(route('admin.tickets.show', $old))->assertOk()->assertSeeInOrder(['First message here', 'Latest answer here']); // remembered
    }

    public function test_other_dashboards_feed_the_switch_menu_and_can_be_changed(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()
            ->assertSee('Other dashboards')->assertSee('<a href="https://salutehost.com/admin"', false)->assertSee('target="_blank" rel="noopener noreferrer"', false)->assertSee('Add dashboard')->assertSee('data-row-template', false);
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('salutehost.com', false);

        $this->put(route('admin.settings.other-dashboards'), ['dashboards' => [
            ['name' => 'SaluteHost', 'url' => 'https://salutehost.com/panel'],
            ['name' => 'Third', 'url' => 'not a url'],
        ]])->assertSessionHasErrors('dashboards.1.url', null, 'dashboards');

        $this->put(route('admin.settings.other-dashboards'), ['dashboards' => [
            ['name' => 'SaluteHost', 'url' => 'https://salutehost.com/panel'],
            ['name' => '', 'url' => ''],
            ['name' => 'Third site', 'url' => 'https://third.example/admin'],
        ]])->assertRedirect();
        $this->assertSame([['name' => 'SaluteHost', 'url' => 'https://salutehost.com/panel'], ['name' => 'Third site', 'url' => 'https://third.example/admin']], \App\Support\OtherDashboards::all());
        $this->get(route('admin.settings'))->assertOk()->assertSee('<a href="https://third.example/admin"', false)->assertDontSee('https://salutehost.com/admin"', false);

        $this->put(route('admin.settings.other-dashboards'), ['dashboards' => [['name' => '', 'url' => '']]])->assertRedirect();
        $this->assertSame([], \App\Support\OtherDashboards::all());

        $support = User::factory()->create(['role' => 'support']);
        $this->actingAs($support)->put(route('admin.settings.other-dashboards'), ['dashboards' => []])->assertForbidden();
    }
}
