<?php

namespace Tests\Feature\Billing;

use App\Models\Domain;
use App\Models\User;

/** Live 500 (2026-12-17): a client with active domains but no active service could not open Transfers. */
class TransferPageDomainsOnlyTest extends BillingTestCase
{
    public function test_a_client_with_only_domains_can_open_transfers(): void
    {
        $user = User::factory()->billedIn('29')->create();
        $domain = Domain::create(['user_id' => $user->id, 'name' => 'onlydomain.com', 'tld' => 'com', 'status' => 'active',
            'currency' => 'INR', 'recurring_amount' => 899, 'expires_at' => now()->addYear()]);

        $this->actingAs($user)->get(route('dashboard.transfers'))->assertOk()
            ->assertSee('onlydomain.com')->assertSee('domain:'.$domain->id, false);
    }
}
