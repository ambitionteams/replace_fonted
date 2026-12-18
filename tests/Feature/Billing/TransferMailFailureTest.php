<?php

namespace Tests\Feature\Billing;

use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/** Owner 2026-12-18: POST /dashboard/transfers gave a 500 when the code email could not be sent. */
class TransferMailFailureTest extends BillingTestCase
{
    public function test_a_mail_failure_shows_a_message_not_an_error_page(): void
    {
        $from = User::factory()->billedIn('29')->create(['email_verified_at' => now()]);
        $to = User::factory()->billedIn('29')->create(['email' => 'friend@example.in', 'email_verified_at' => now()]);
        $service = Service::create(['user_id' => $from->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually',
            'domain' => 'myshop.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 999, 'next_due_at' => now()->addYear()]);

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Connection could not be established with host smtp'));
        $this->actingAs($from)->get(route('dashboard.transfers'))->assertOk();
        $this->post(route('dashboard.transfers.store'), ['item' => 'service:'.$service->id, 'email' => 'friend@example.in'])
            ->assertRedirect(route('dashboard.transfers'))->assertSessionHas('error');
        $this->get(route('dashboard.transfers'))->assertOk()->assertSee('could not send the code email')->assertDontSee('Enter the code we emailed');
        $this->assertSame($from->id, $service->fresh()->user_id);
    }
}
