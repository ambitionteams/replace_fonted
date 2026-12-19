<?php

namespace Tests\Feature\Billing;

use App\Mail\OneTimeCodeMail;
use App\Mail\ServiceTransferMail;
use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Email two-step sign-in, staff-only email changes, and service/domain transfers between accounts (owner, 2026-12-12). */
class TransferAndTwoStepTest extends TestCase
{
    use RefreshDatabase;

    private function lastCode(string $purpose): string
    {
        $code = null;
        Mail::assertSent(OneTimeCodeMail::class, function (OneTimeCodeMail $m) use ($purpose, &$code) {
            if ($m->purpose === $purpose) {
                $code = $m->code;
            }

            return true;
        });

        return (string) $code;
    }

    private function service(User $user): Service
    {
        return Service::create([
            'user_id' => $user->id, 'plan_slug' => 'shared-starter', 'group' => 'shared', 'cycle' => 'annually',
            'domain' => 'myshop.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 999,
            'activated_at' => now()->subMonth(), 'next_due_at' => now()->addMonths(11),
        ]);
    }

    public function test_email_two_step_asks_for_a_mailed_code_at_login(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'two@client.in', 'password' => 'Password123']);

        $this->actingAs($user)->put(route('dashboard.security.email'), ['enabled' => '1', 'current_password' => 'nope'])
            ->assertSessionHasErrorsIn('emailCode', 'current_password');
        $this->put(route('dashboard.security.email'), ['enabled' => '1', 'current_password' => 'Password123'])->assertSessionHas('status');
        $this->assertTrue($user->fresh()->hasEmailTwoFactor());
        // Clients get the email code, not the authenticator-app set-up.
        $this->get(route('dashboard.security'))->assertOk()->assertSee('Two-step sign-in with an email code')->assertDontSee('Authenticator app');
        $this->post(route('dashboard.security.start'))->assertNotFound();

        auth()->logout();
        $this->post(route('login.store'), ['email' => 'two@client.in', 'password' => 'Password123'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('t*o@client.in', false);
        $code = $this->lastCode('login');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->post(route('two-factor.verify'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post(route('two-factor.verify'), ['code' => $code])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        // The code is used up and the logged email never holds it.
        $this->assertDatabaseMissing('email_logs', ['body' => $code]);
    }

    public function test_clients_cannot_change_their_email_but_staff_can(): void
    {
        $user = User::factory()->billedIn()->create(['email' => 'keep@client.in']);
        $this->actingAs($user)->put(route('dashboard.account.update'), [
            'email' => 'hijack@evil.test', 'name' => 'Same', 'phone' => '+91 90000 00000', 'address_line1' => '1 Park St',
            'city' => 'Kolkata', 'country' => 'IN', 'state' => '19', 'postcode' => '700016',
        ])->assertSessionHas('status');
        $this->assertSame('keep@client.in', $user->fresh()->email);
        $this->get(route('dashboard.account'))->assertOk()->assertSee('only our team can change it');

        $user->forceFill(['email_two_factor_at' => now()])->save();
        $admin = User::factory()->create(['role' => 'admin']);
        config(['admin.require_two_factor' => false]);
        $this->actingAs($admin)->put(route('admin.clients.email', $user), ['email' => 'new@client.in', 'reason' => ''])
            ->assertSessionHasErrorsIn('clientEmail', 'reason');
        $this->put(route('admin.clients.email', $user), ['email' => 'New@Client.in', 'reason' => 'Lost mailbox, PIN checked'])->assertSessionHas('status');
        $this->assertSame('new@client.in', $user->fresh()->email);
        $log = AuditLog::where('action', 'client.email_changed')->firstOrFail();
        $this->assertSame(['keep@client.in', 'new@client.in'], [$log->meta['old_email'], $log->meta['new_email']]);

        $this->put(route('admin.clients.two-factor', $user), ['enabled' => '0'])->assertSessionHas('status');
        $this->assertFalse($user->fresh()->hasEmailTwoFactor());
        $this->get(route('admin.clients.show', $user))->assertOk()->assertSee('Login email &amp; two-step', false);

        $support = User::factory()->create(['role' => 'support']);
        $this->actingAs($support)->put(route('admin.clients.email', $user), ['email' => 'x@client.in', 'reason' => 'x'])->assertForbidden();
    }

    public function test_a_service_moves_when_the_owner_enters_the_code_emailed_to_the_recipient(): void
    {
        Mail::fake();
        $owner = User::factory()->billedIn()->create();
        $buyer = User::factory()->billedIn()->create(['email' => 'buyer@client.in']);
        $service = $this->service($owner);

        $this->actingAs($owner)->get(route('dashboard.transfers'))->assertOk()->assertSee('Send services or domains')
            ->assertSee('AmbitionHost to AmbitionHost account transfer')->assertSee('It does not move a domain to another company or registrar.');

        // Live check of the email: unknown, own, staff and registered accounts.
        $this->postJson(route('dashboard.transfers.lookup'), ['email' => 'nobody@client.in'])->assertJson(['found' => false])
            ->assertJsonFragment(['message' => 'No AmbitionHost account uses this email. Ask them to create an account first, then try again.']);
        $this->postJson(route('dashboard.transfers.lookup'), ['email' => $owner->email])->assertJson(['found' => false]);
        $staff = User::factory()->create(['role' => 'support']);
        $this->postJson(route('dashboard.transfers.lookup'), ['email' => $staff->email])->assertJson(['found' => false]);
        $this->postJson(route('dashboard.transfers.lookup'), ['email' => 'Buyer@Client.in'])->assertJson(['found' => true]);

        $this->post(route('dashboard.transfers.store'), ['item' => 'service:'.$service->id, 'email' => 'nobody@client.in'])->assertSessionHasErrors('email');
        $this->post(route('dashboard.transfers.store'), ['item' => 'service:'.$service->id, 'email' => $owner->email])->assertSessionHasErrors('email');

        $this->post(route('dashboard.transfers.store'), ['item' => 'service:'.$service->id, 'email' => 'BUYER@client.in', 'note' => 'Sold the shop'])
            ->assertRedirect(route('dashboard.transfers').'#confirm');
        $this->assertSame(0, ServiceTransfer::count());
        // The code goes to the RECIPIENT's registered email, not the owner's.
        Mail::assertSent(OneTimeCodeMail::class, fn ($m) => $m->purpose === 'transfer_in' && $m->hasTo('buyer@client.in') && $m->context['from'] === $owner->email);
        Mail::assertNotSent(OneTimeCodeMail::class, fn ($m) => $m->hasTo($owner->email));
        $text = (new OneTimeCodeMail($buyer, '123456', 'transfer_in', ['from' => $owner->email, 'label' => 'Shared (myshop.in)']))->render();
        $this->assertStringContainsString($owner->email.' wants to move this into your AmbitionHost account', $text);
        $this->assertStringContainsString('123456', $text);
        $this->assertStringContainsString('nothing moves without this code', $text);
        $this->get(route('dashboard.transfers'))->assertSee('Enter the code we emailed to buyer@client.in');

        $this->post(route('dashboard.transfers.confirm'), ['code' => 'abc'])->assertSessionHasErrors('code');
        $this->assertSame($owner->id, $service->fresh()->user_id);
        $this->post(route('dashboard.transfers.confirm'), ['code' => $this->lastCode('transfer_in')])->assertSessionHas('status');

        // Done at once: no accept step.
        $transfer = ServiceTransfer::sole();
        $this->assertSame(['accepted', 'buyer@client.in', $buyer->id], [$transfer->status, $transfer->to_email, $service->fresh()->user_id]);
        $this->assertTrue(AuditLog::where('action', 'transfer.accepted')->exists());
        Mail::assertSent(ServiceTransferMail::class, fn ($m) => $m->event === 'received' && $m->hasTo('buyer@client.in'));
        Mail::assertSent(ServiceTransferMail::class, fn ($m) => $m->event === 'accepted' && $m->hasTo($owner->email));
        Mail::assertNotSent(ServiceTransferMail::class, fn ($m) => $m->event === 'requested');

        // Staff see it in the permanent log and on both client pages.
        config(['admin.require_two_factor' => false]);
        $support = User::factory()->create(['role' => 'support']);
        $this->actingAs($support)->get(route('admin.transfers'))->assertOk()->assertSee('buyer@client.in')->assertSee('Accepted');
        $this->get(route('admin.clients.show', $owner))->assertOk()->assertSee('Transfers')->assertSee('buyer@client.in');
    }
    public function test_unpaid_invoices_block_a_domain_transfer_and_decline_changes_nothing(): void
    {
        Mail::fake();
        $owner = User::factory()->billedIn()->create();
        $buyer = User::factory()->billedIn()->create();
        $domain = Domain::create(['user_id' => $owner->id, 'name' => 'myshop.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 699]);
        $invoice = Invoice::create([
            'user_id' => $owner->id, 'type' => 'tax', 'status' => 'unpaid', 'currency' => 'INR', 'tax_type' => 'intra', 'tax_rate' => 18,
            'subtotal' => 699, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'total' => 699, 'billing' => [], 'due_at' => now(),
        ]);
        InvoiceItem::create(['invoice_id' => $invoice->id, 'kind' => 'domain_renewal', 'domain_id' => $domain->id, 'description' => 'Renew myshop.in', 'amount' => 699]);

        $this->actingAs($owner)->post(route('dashboard.transfers.store'), ['item' => 'domain:'.$domain->id, 'email' => $buyer->email])
            ->assertSessionHasErrors('item');

        $invoice->forceFill(['status' => 'paid'])->save();
        $this->post(route('dashboard.transfers.store'), ['item' => 'domain:'.$domain->id, 'email' => $buyer->email])->assertSessionHasNoErrors();
        $this->post(route('dashboard.transfers.discard'));
        // An older request (sent before the recipient-code rule) is still accepted or declined by the recipient.
        $transfer = app(\App\Services\Transfers\ServiceTransfers::class)->request($owner, 'domain:'.$domain->id, $buyer->email);

        $this->actingAs($buyer)->post(route('dashboard.transfers.decline', $transfer))->assertSessionHas('status');
        $this->assertSame([$owner->id, 'declined'], [$domain->fresh()->user_id, $transfer->fresh()->status]);
        $this->post(route('dashboard.transfers.accept', $transfer))->assertSessionHas('error');
        $this->assertSame($owner->id, $domain->fresh()->user_id);
    }
    public function test_a_transfer_to_another_currency_goes_through_staff_with_a_ticket(): void
    {
        Mail::fake();
        $owner = User::factory()->billedIn()->create();
        $buyer = User::factory()->billedAbroad()->create(['email' => 'usa@client.com']); // billed in USD
        $service = $this->service($owner); // INR

        // The client is told it needs our team, and nothing is sent yet.
        $this->actingAs($owner)->post(route('dashboard.transfers.store'), ['item' => 'service:'.$service->id, 'email' => 'usa@client.com'])
            ->assertRedirect(route('dashboard.transfers'))->assertSessionHas('transfer_needs_admin');
        Mail::assertNotSent(\App\Mail\OneTimeCodeMail::class);
        $this->get(route('dashboard.transfers'))->assertSee('This transfer needs our team')->assertSee('Send request to our team');

        $this->post(route('dashboard.transfers.store'), ['item' => 'service:'.$service->id, 'email' => 'usa@client.com', 'admin_review' => '1'])
            ->assertRedirect(route('dashboard.transfers').'#confirm');
        $this->post(route('dashboard.transfers.confirm'), ['code' => $this->lastCode('transfer_in')])->assertSessionHas('status');

        $transfer = ServiceTransfer::sole();
        $this->assertTrue($transfer->needs_admin);
        // The recipient's code counts as their consent: it waits for staff, nothing moves yet.
        $this->assertSame(['awaiting_admin', $owner->id], [$transfer->status, $service->fresh()->user_id]);
        $this->assertSame(['INR', 'USD'], [$transfer->old_currency, $transfer->new_currency]);
        $this->assertNotNull($transfer->ticket_id);
        $this->assertSame('billing', \App\Models\Ticket::find($transfer->ticket_id)->department);


        config(['admin.require_two_factor' => false]);
        $support = User::factory()->create(['role' => 'support']);
        $this->actingAs($support)->get(route('admin.transfers.show', $transfer))->assertOk()->assertDontSee('Complete transfer');
        $this->post(route('admin.transfers.approve', $transfer), ['currency' => 'USD', 'amount' => 30])->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.transfers', ['status' => 'awaiting_admin']))->assertOk()->assertSee('INR → USD', false);
        $this->get(route('admin.transfers.show', $transfer))->assertOk()->assertSee('Complete transfer');
        $this->post(route('admin.transfers.approve', $transfer), ['currency' => 'USD', 'amount' => '29.99', 'note' => 'USD price list'])->assertSessionHas('status');

        $service->refresh();
        $this->assertSame([$buyer->id, 'USD', '29.99'], [$service->user_id, $service->currency, (string) $service->recurring_amount]);
        $this->assertSame('accepted', $transfer->fresh()->status);
        $this->assertSame('closed', \App\Models\Ticket::find($transfer->ticket_id)->status);
        $log = AuditLog::where('action', 'transfer.approved_by_staff')->firstOrFail();
        $this->assertSame(['INR', 'USD'], [$log->meta['old_currency'], $log->meta['new_currency']]);
    }

    public function test_several_services_and_domains_move_together_with_one_code(): void
    {
        // Owner 2026-12-19: tick many items, one code to the recipient, all move at once; a bad item is named.
        Mail::fake();
        $owner = User::factory()->billedIn()->create();
        User::factory()->billedIn()->create(['email' => 'buyer@client.in']);
        $service = $this->service($owner);
        $domains = collect(['one.in', 'two.in', 'three.in'])->map(fn ($n) => Domain::create(['user_id' => $owner->id, 'name' => $n, 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 699]));
        $keys = array_merge(['service:'.$service->id], $domains->map(fn ($d) => 'domain:'.$d->id)->all());

        $this->actingAs($owner)->get(route('dashboard.transfers'))->assertOk()->assertSee('Select all shown')->assertSee('data-transfer-search', false)->assertSee('data-transfer-group="domain"', false)->assertSee('two.in')->assertSee('name="items[]"', false);
        $this->post(route('dashboard.transfers.store'), ['email' => 'buyer@client.in'])->assertSessionHasErrors('items');

        $this->post(route('dashboard.transfers.store'), ['items' => $keys, 'email' => 'buyer@client.in'])->assertRedirect(route('dashboard.transfers').'#confirm');
        Mail::assertSent(OneTimeCodeMail::class, 1);
        Mail::assertSent(OneTimeCodeMail::class, fn ($m) => str_starts_with($m->context['label'], '4 items: ') && str_contains($m->context['label'], 'three.in'));
        $this->get(route('dashboard.transfers'))->assertSee('4 items: ');
        $this->post(route('dashboard.transfers.confirm'), ['code' => $this->lastCode('transfer_in')])->assertSessionHas('status', fn ($m) => str_contains($m, 'two.in') && str_contains($m, 'are now in buyer@client.in'));

        $buyer = User::where('email', 'buyer@client.in')->sole();
        $this->assertSame(4, ServiceTransfer::where('status', 'accepted')->count());
        $this->assertSame($buyer->id, $service->fresh()->user_id);
        $domains->each(fn ($d) => $this->assertSame($buyer->id, $d->fresh()->user_id));

        // An item that cannot go is named and nothing is sent.
        $mine = Domain::create(['user_id' => $owner->id, 'name' => 'four.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 699]);
        $this->post(route('dashboard.transfers.store'), ['items' => ['domain:'.$mine->id, 'domain:'.$domains[0]->id], 'email' => 'buyer@client.in'])->assertSessionHasErrors('item');
        Mail::assertSent(OneTimeCodeMail::class, 1);
    }
}
