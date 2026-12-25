<?php

namespace Tests\Feature\Admin;

use App\Models\Domain;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner 2026-12-21: a client with hundreds of domains or services gets pages + a search, in the admin and the client area. */
class LongListsTest extends TestCase
{
    use RefreshDatabase;

    private function domains(User $client, int $n): void
    {
        for ($i = 1; $i <= $n; $i++) {
            Domain::create(['user_id' => $client->id, 'name' => sprintf('site%03d.com', $i), 'tld' => 'com', 'status' => 'active', 'currency' => 'INR',
                'recurring_amount' => 799, 'expires_at' => now()->addMonths(6)->addDays($i), 'legacy_whmcs_domain_id' => 70000 + $i]);
        }
    }

    public function test_admin_client_page_pages_and_searches_domains(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create();
        $this->domains($client, 30);

        $this->actingAs($admin)->get(route('admin.clients.show', $client))->assertOk()
            ->assertSee('data-list-search', false)->assertSee('domains_page=2', false)
            ->assertSee('site030.com')->assertDontSee('site001.com');
        $this->get(route('admin.clients.show', [$client, 'domains_page' => 2]))->assertOk()->assertSee('site001.com');

        $this->get(route('admin.clients.show', [$client, 'dq' => 'site007']))->assertOk()->assertSee('site007.com')->assertDontSee('site008.com');
        $this->get(route('admin.clients.show', [$client, 'dq' => '70012']))->assertOk()->assertSee('site012.com')->assertDontSee('site013.com');
        $this->get(route('admin.clients.show', [$client, 'dq' => 'nothing-here']))->assertOk()->assertSee('No domain matches');
    }

    public function test_client_area_pages_and_searches_domains_and_services(): void
    {
        $client = User::factory()->create();
        $this->domains($client, 30);
        $other = User::factory()->create();
        Domain::create(['user_id' => $other->id, 'name' => 'site999.com', 'tld' => 'com', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 799]);

        $this->actingAs($client)->get(route('dashboard.domains'))->assertOk()
            ->assertSee('site001.com')->assertDontSee('site030.com')->assertSee('page=2', false);
        $this->get(route('dashboard.domains', ['page' => 2]))->assertOk()->assertSee('site030.com');
        $this->get(route('dashboard.domains', ['q' => 'site02']))->assertOk()->assertSee('site025.com')->assertDontSee('site001.com');
        $this->get(route('dashboard.domains', ['q' => 'site999']))->assertOk()->assertSee('No domain matches')->assertDontSee('site999.com</a>', false);

        $this->get(route('dashboard.services'))->assertOk()->assertDontSee('data-list-search', false);
        $this->get(route('dashboard.services', ['q' => 'nope.in']))->assertOk()->assertSee('No service matches');
    }

    public function test_every_client_list_searches_only_the_clients_own_records(): void
    {
        $client = User::factory()->billedIn('27')->create();
        $other = User::factory()->billedIn('27')->create();
        $make = function (User $u, string $tag, float $total) {
            $invoice = $u->invoices()->create(['status' => 'unpaid', 'currency' => 'INR', 'subtotal' => $total, 'total' => $total, 'tax_type' => 'none', 'due_at' => now()->addWeek(), 'billing' => $u->billingSnapshot()]);
            $invoice->items()->create(['kind' => 'new_service', 'description' => "Hosting for {$tag}.in", 'amount' => $total]);
            $u->tickets()->create(['number' => $tag === 'mine' ? '663980' : '663981', 'subject' => "Help with {$tag}", 'department' => 'support', 'status' => 'open', 'last_reply_at' => now()]);
            $u->services()->create(['plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'monthly', 'domain' => "{$tag}.in", 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => $total, 'ip_address' => '192.0.2.7']);
            app(\App\Services\Billing\WalletService::class)->topUp($u, User::factory()->create(['role' => 'billing']), $total, 'INR', 'upi', "UTR{$tag}123");

            return $invoice;
        };
        $invoice = $make($client, 'mine', 1416.50);
        $make($other, 'theirs', 1416.50);
        $this->actingAs($client);

        foreach (['dashboard.tickets', 'dashboard.invoices', 'dashboard.wallet', 'dashboard.services'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('data-list-search', false);
        }
        foreach (['663980', '#663980', 'help with', 'technical'] as $q) {
            $this->get(route('dashboard.tickets', ['q' => $q]))->assertOk()->assertSee('Help with mine')->assertDontSee('Help with theirs');
        }
        $this->get(route('dashboard.tickets', ['q' => '663981']))->assertOk()->assertSee('No ticket matches');

        foreach ([$invoice->displayNumber(), 'P-'.$invoice->id, '1416', '₹1,416.50', 'mine.in', 'unpaid'] as $q) {
            $this->get(route('dashboard.invoices', ['q' => $q]))->assertOk()->assertSee(route('dashboard.invoices.show', $invoice), false)->assertSee('</span> found', false);
        }
        foreach (['1416.40', 'theirs.in', '%'] as $q) {
            $this->get(route('dashboard.invoices', ['q' => $q]))->assertOk()->assertSee('No invoice matches');
        }
        foreach (['UTRmine', '1,416.50', 'funds', 'upi'] as $q) {
            $this->get(route('dashboard.wallet', ['q' => $q]))->assertOk()->assertSee('UTRmine123')->assertDontSee('UTRtheirs123');
        }
        $this->get(route('dashboard.wallet', ['q' => 'UTRtheirs']))->assertOk()->assertSee('No transaction matches');
        foreach (['mine.in', 'plus', '192.0.2.7'] as $q) {
            $this->get(route('dashboard.services', ['q' => $q]))->assertOk()->assertSee('mine.in')->assertDontSee('theirs.in');
        }
        foreach (['dashboard.quotes', 'dashboard.transfers', 'dashboard.vps'] as $route) {
            $this->get(route($route, ['q' => 'nothing']))->assertOk()->assertSee('matches');
        }
        $this->get(route('dashboard.search', ['q' => '1416']))->assertOk()->assertSee($invoice->displayNumber());
        $this->get(route('dashboard.invoices').'?q[]=x')->assertOk();
    }

    public function test_admin_domain_list_shows_active_domains_before_expired_ones(): void
    {
        config(['admin.require_two_factor' => false]);
        $client = User::factory()->create();
        $make = fn (string $name, string $status, $expires) => Domain::create(['user_id' => $client->id, 'name' => $name, 'tld' => 'com', 'status' => $status,
            'currency' => 'INR', 'recurring_amount' => 699, 'expires_at' => $expires]);
        $make('oldgone.com', 'expired', now()->subYears(3));
        $make('waiting.com', 'pending', now()->subYears(2));
        $make('livesite.com', 'active', now()->addMonth());

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.domains'))->assertOk()
            ->assertSeeInOrder(['livesite.com', 'waiting.com', 'oldgone.com']);
        $this->get(route('admin.domains', ['status' => 'expired']))->assertOk()->assertSee('oldgone.com')->assertDontSee('livesite.com');
    }
}