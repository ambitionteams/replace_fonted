<?php

namespace Tests\Feature\Admin;

use App\Mail\TicketReplied;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\StaffRole;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Billing\BillingTestCase;

/** Staff open a ticket for a client (WHMCS Open Ticket): client finder, first staff message, attachments, client email. */
class AdminOpenTicketTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
    }

    private function member(string $slug): User
    {
        $role = StaffRole::where('slug', $slug)->firstOrFail();

        return User::factory()->create(['role' => $role->legacyRole(), 'staff_role_id' => $role->id]);
    }

    public function test_staff_search_tickets_by_number_email_or_subject_in_every_status(): void
    {
        $asha = User::factory()->create(['name' => 'Asha Rao', 'email' => 'asha@shop.test']);
        $ravi = User::factory()->create(['name' => 'Ravi Kumar', 'email' => 'ravi@else.test']);
        Ticket::create(['user_id' => $asha->id, 'number' => '041938', 'department' => 'support', 'subject' => 'Old closed question', 'status' => 'closed']);
        Ticket::create(['user_id' => $asha->id, 'number' => '278403', 'department' => 'support', 'subject' => 'Unlock domain', 'status' => 'open']);
        Ticket::create(['user_id' => $ravi->id, 'number' => '411828', 'department' => 'billing', 'subject' => 'Refund please', 'status' => 'answered']);
        $this->actingAs($this->member('support'));

        // A closed, old ticket is found by its number (with or without "#").
        $this->get(route('admin.tickets', ['q' => '#041938']))->assertOk()->assertSee('Old closed question')->assertDontSee('Unlock domain')->assertDontSee('Refund please');
        // Every ticket of a client by email, whatever the status.
        $this->get(route('admin.tickets', ['q' => 'asha@shop.test']))->assertOk()->assertSee('Old closed question')->assertSee('Unlock domain')->assertDontSee('Refund please');
        $this->get(route('admin.tickets', ['q' => 'refund']))->assertOk()->assertSee('Refund please')->assertDontSee('Unlock domain');
        $this->get(route('admin.tickets', ['q' => '999999']))->assertOk()->assertSee('No ticket matches');
        // Without a search the queue still shows only what waits for us.
        $this->get(route('admin.tickets'))->assertOk()->assertSee('Unlock domain')->assertDontSee('Old closed question');
    }
    public function test_staff_find_a_client_by_email_client_id_domain_or_pin(): void
    {
        $client = User::factory()->create(['name' => 'Asha Rao', 'email' => 'asha@shop.test']);
        Service::create(['user_id' => $client->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually',
            'domain' => 'ashashop.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 100]);
        User::factory()->create(['name' => 'Other Person', 'email' => 'other@else.test']);
        $support = $this->member('support');

        $this->actingAs($support)->get(route('admin.tickets'))->assertOk()->assertSee(route('admin.tickets.create'), false);

        foreach (['asha@shop', '#'.$client->client_number, 'ashashop.in', (string) $client->support_pin] as $term) {
            $this->get(route('admin.tickets.create', ['find' => $term]))->assertOk()
                ->assertSee('asha@shop.test')->assertDontSee('other@else.test');
        }

        $this->get(route('admin.tickets.create', ['client' => $client->id]))->assertOk()
            ->assertSee('Asha Rao')->assertSee('ashashop.in')->assertSee('name="attachments[]"', false);
    }

    public function test_staff_open_a_ticket_with_screenshots_and_the_client_sees_it(): void
    {
        Storage::fake('local');
        Mail::fake();
        $client = User::factory()->create();
        $service = Service::create(['user_id' => $client->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually',
            'domain' => 'myshop.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 100]);
        $support = $this->member('support');

        $this->actingAs($support)->post(route('admin.tickets.store'), [
            'user_id' => $client->id, 'department' => 'support', 'priority' => 'high', 'service_id' => $service->id,
            'subject' => 'Your site shows an error', 'body' => 'We saw this error on your site, see the screenshot.',
            'status' => 'answered', 'send_email' => '1',
            'attachments' => [UploadedFile::fake()->image('error.png'), UploadedFile::fake()->image('log.jpg')],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $ticket = Ticket::firstOrFail();
        $this->assertSame([$client->id, $service->id, 'answered', 'high'], [$ticket->user_id, $ticket->service_id, $ticket->status, $ticket->priority]);
        $message = $ticket->messages()->firstOrFail();
        $this->assertTrue($message->is_staff);
        $this->assertSame($support->id, $message->user_id);
        $this->assertCount(2, $message->attachments);
        Storage::disk('local')->assertExists($message->attachments->first()->path);
        Mail::assertSent(TicketReplied::class, fn ($m) => $m->hasTo($client->email) && $m->opened);
        $this->assertTrue(AuditLog::where('action', 'ticket.staff_opened')->exists());

        $this->actingAs($client)->get(route('dashboard.tickets.show', $ticket))->assertOk()
            ->assertSee('Your site shows an error')->assertSee('error.png');
    }

    public function test_open_ticket_rules(): void
    {
        Mail::fake();
        $client = User::factory()->create();
        $stranger = User::factory()->create();
        $foreign = Service::create(['user_id' => $stranger->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually',
            'domain' => 'notyours.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 100]);
        $admin = User::factory()->create(['role' => 'admin']);
        $base = ['user_id' => $client->id, 'department' => 'support', 'priority' => 'normal', 'subject' => 'Hi', 'body' => 'Hello', 'status' => 'answered'];

        // Another client's service, too many files, a staff account as "client".
        $this->actingAs($admin)->post(route('admin.tickets.store'), $base + ['service_id' => $foreign->id])->assertSessionHasErrors('service_id');
        $files = array_map(fn ($i) => UploadedFile::fake()->image("s$i.png"), range(1, config('billing.attachments.max_files') + 1));
        $this->post(route('admin.tickets.store'), $base + ['attachments' => $files])->assertSessionHasErrors('attachments');
        $this->post(route('admin.tickets.store'), ['user_id' => $admin->id] + $base)->assertSessionHasErrors('user_id');
        $this->assertSame(0, Ticket::count());

        // Without "Email the client" nothing is mailed.
        $this->post(route('admin.tickets.store'), $base)->assertSessionHasNoErrors();
        Mail::assertNothingSent();

        // A client cannot reach the page; a role without tickets.reply gets 403.
        $this->actingAs($client)->get(route('admin.tickets.create'))->assertNotFound();
        $noReply = StaffRole::create(['name' => 'Viewer', 'slug' => 'viewer', 'permissions' => ['tickets.view']]);
        $viewer = User::factory()->create(['role' => 'staff', 'staff_role_id' => $noReply->id]);
        $this->actingAs($viewer)->get(route('admin.tickets.create'))->assertForbidden();
        $this->post(route('admin.tickets.store'), $base)->assertForbidden();
    }
}
