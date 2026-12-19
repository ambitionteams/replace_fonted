<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\Registrar;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\BillingTestCase;

/** Domain mapping (owner 2026-12-15): client + registrar account, confirmed by the registrar API, then NS through the API. */
class DomainMappingTest extends BillingTestCase
{
    private function namecheap(): Registrar
    {
        return Registrar::create([
            'module' => 'namecheap', 'name' => 'Namecheap', 'sandbox' => true, 'is_active' => true,
            'credentials' => ['api_user' => 'ahuser', 'api_key' => 'NCKEY', 'username' => 'ahuser', 'client_ip' => '203.0.113.5'],
        ]);
    }

    /** Namecheap sandbox: knows only $known; getInfo answers with an expiry and two nameservers. */
    private function fakeNamecheap(array $known): void
    {
        Http::fake(function (HttpRequest $r) use ($known) {
            $command = $r['Command'] ?? '';
            if (($r['ApiKey'] ?? '') === 'BADKEY999') {
                return Http::response('<?xml version="1.0"?><ApiResponse Status="ERROR"><Errors><Error Number="1011102">API Key is invalid or API access has not been enabled</Error></Errors></ApiResponse>');
            }
            if ($command === 'namecheap.users.getBalances') {
                return Http::response('<?xml version="1.0"?><ApiResponse Status="OK"><Errors/><CommandResponse><UserGetBalancesResult AvailableBalance="12.50"/></CommandResponse></ApiResponse>');
            }
            $name = $r['DomainName'] ?? (($r['SLD'] ?? '').'.'.($r['TLD'] ?? ''));
            if (! in_array($name, $known, true)) {
                return Http::response('<?xml version="1.0"?><ApiResponse Status="ERROR"><Errors><Error Number="2019166">Domain not found</Error></Errors></ApiResponse>');
            }
            $body = match ($command) {
                'namecheap.domains.getInfo' => '<DomainGetInfoResult Status="Ok"><DomainDetails><ExpiredDate>03/15/2028</ExpiredDate></DomainDetails><DnsDetails><Nameserver>dns1.registrar-servers.com</Nameserver><Nameserver>dns2.registrar-servers.com</Nameserver></DnsDetails></DomainGetInfoResult>',
                'namecheap.domains.getRegistrarLock' => '<DomainGetRegistrarLockResult RegistrarLockStatus="true"/>',
                default => '',
            };

            return Http::response('<?xml version="1.0"?><ApiResponse Status="OK"><Errors/><CommandResponse>'.$body.'</CommandResponse></ApiResponse>');
        });
    }

    private function domain(User $owner, string $name, array $attrs = []): Domain
    {
        return Domain::create($attrs + [
            'user_id' => $owner->id, 'name' => $name, 'tld' => substr($name, strpos($name, '.') + 1), 'status' => 'active',
            'currency' => 'INR', 'recurring_amount' => 899, 'auto_renew' => true, 'expires_at' => now()->addMonths(5),
            'nameservers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in'],
        ]);
    }

    public function test_staff_map_a_domain_to_its_client_and_registrar_then_nameservers_go_through_the_api_also_for_the_client(): void
    {
        config(['admin.require_two_factor' => false, 'registrars.clients_can_change_nameservers' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $old = User::factory()->billedIn()->create(['email' => 'old@client.in']);
        $owner = User::factory()->billedIn()->create(['email' => 'owner@client.in', 'client_number' => 7788]);
        $registrar = $this->namecheap();
        $domain = $this->domain($old, 'brandnew.com');
        $other = $this->domain($old, 'notmine.com');
        $this->fakeNamecheap(['brandnew.com']);

        $this->actingAs($admin)->get(route('admin.domains.mapping'))->assertOk()
            ->assertSee('brandnew.com')->assertSee('Not mapped')->assertSee('Add and map a domain');
        $this->get(route('admin.domains.mapping.show', [$domain, 'find' => 'owner@client']))->assertOk()->assertSee('owner@client.in');
        $this->get(route('admin.domains.mapping.show', [$domain, 'client' => $owner->id]))->assertOk()
            ->assertSee('Changes the owner from old@client.in');

        // Not in this registrar account: not mapped.
        $this->post(route('admin.domains.mapping.map', $other), ['user_id' => $owner->id, 'registrar_id' => $registrar->id])
            ->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'did not confirm notmine.com'));
        $this->assertNull($other->fresh()->mapped_at);

        // In the account: mapped to the new owner, expiry and nameservers read from the registrar.
        $this->post(route('admin.domains.mapping.map', $domain), ['user_id' => $owner->id, 'registrar_id' => $registrar->id])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'is mapped to owner@client.in'));
        $domain->refresh();
        $this->assertNotNull($domain->mapped_at);
        $this->assertSame($owner->id, $domain->user_id);
        $this->assertSame($admin->id, $domain->mapped_by);
        $this->assertSame('2028-03-15', $domain->expires_at->toDateString());
        $this->assertSame(['dns1.registrar-servers.com', 'dns2.registrar-servers.com'], $domain->nameservers);
        $this->assertTrue(AuditLog::where('action', 'domain.mapped')->where('subject_id', $domain->id)->exists());
        $this->get(route('admin.domains.mapping', ['mapped' => '1']))->assertOk()->assertSee('brandnew.com')->assertDontSee('notmine.com');
        $this->get(route('admin.domains', ['mapped' => '1']))->assertOk()->assertSee('brandnew.com')->assertDontSee('notmine.com');

        // Staff set nameservers from the mapping page: straight to Namecheap.
        $this->put(route('admin.domains.mapping.nameservers', $domain), ['ns' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in', '', '']])
            ->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => ($r['Command'] ?? null) === 'namecheap.domains.dns.setCustom' && $r['SLD'] === 'brandnew' && $r['Nameservers'] === 'ns1.ambitionhost.in,ns2.ambitionhost.in');
        $this->assertSame(['ns1.ambitionhost.in', 'ns2.ambitionhost.in'], $domain->fresh()->nameservers);
        // An unmapped domain refuses.
        $this->put(route('admin.domains.mapping.nameservers', $other), ['ns' => ['ns1.x.com', 'ns2.x.com']])->assertSessionHas('error');

        // The client changes nameservers of the mapped domain themselves (the global switch is off).
        $this->actingAs($owner)->get(route('dashboard.domains.show', $domain))->assertOk()->assertDontSee('Auto-renew')->assertSee('Change nameservers');
        $this->put(route('dashboard.domains.nameservers', $domain), ['ns' => ['ns1.cloudflare.com', 'ns2.cloudflare.com']])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'updated at the registry'));
        Http::assertSent(fn (HttpRequest $r) => ($r['Command'] ?? null) === 'namecheap.domains.dns.setCustom' && $r['Nameservers'] === 'ns1.cloudflare.com,ns2.cloudflare.com');

        // Unmapped again: the change waits as a Pending request for the domain team (owner 2026-12-19).
        $this->actingAs($admin)->delete(route('admin.domains.mapping.unmap', $domain))->assertSessionHas('status');
        $this->actingAs($owner)->put(route('dashboard.domains.nameservers', $domain), ['ns' => ['ns1.other.com', 'ns2.other.com']])->assertSessionHas('status', fn ($m) => str_contains($m, 'Pending'));
        $this->assertSame(['ns1.other.com', 'ns2.other.com'], $domain->fresh()->ns_requested);
    }

    public function test_staff_add_a_domain_bought_at_the_registrar_and_map_it_to_a_client(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->billedIn()->create(['email' => 'shop@client.in']);
        $registrar = $this->namecheap();
        $this->fakeNamecheap(['outside.co.in']);

        $this->actingAs($admin)->post(route('admin.domains.mapping.store'), ['name' => 'https://www.Outside.co.in/', 'email' => 'nobody@x.in', 'registrar_id' => $registrar->id])
            ->assertSessionHasErrors('email', null, 'add');
        $this->post(route('admin.domains.mapping.store'), ['name' => 'https://www.Outside.co.in/', 'email' => 'shop@client.in', 'registrar_id' => $registrar->id])
            ->assertSessionHas('status');

        $domain = Domain::where('name', 'outside.co.in')->firstOrFail();
        $this->assertSame([$client->id, 'co.in', 'active'], [$domain->user_id, $domain->tld, $domain->status]);
        $this->assertNotNull($domain->mapped_at);
        $this->assertSame('2028-03-15', $domain->expires_at->toDateString());

        // Already here: sent to its mapping page instead of a second copy.
        $this->post(route('admin.domains.mapping.store'), ['name' => 'outside.co.in', 'email' => 'shop@client.in', 'registrar_id' => $registrar->id])
            ->assertRedirect(route('admin.domains.mapping.show', $domain));
        $this->assertSame(1, Domain::where('name', 'outside.co.in')->count());

        // A support-only staff member can look but not map.
        $support = User::factory()->create(['role' => 'support']);
        $this->actingAs($support)->get(route('admin.domains.mapping'))->assertOk();
        $this->post(route('admin.domains.mapping.map', $domain), ['user_id' => $client->id, 'registrar_id' => $registrar->id])->assertForbidden();
    }
    public function test_staff_add_more_accounts_of_one_registrar_from_the_map_page_and_check_live_nameservers(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->billedIn()->create(['email' => 'many@client.in']);
        $first = $this->namecheap();
        $domain = $this->domain($client, 'second-acct.com');

        // Wrong key: Namecheap refuses, nothing is saved and the key is never echoed back.
        $this->fakeNamecheap(['second-acct.com']);
        $this->actingAs($admin)->get(route('admin.domains.mapping.show', [$domain, 'new_account' => 'namecheap']))->assertOk()
            ->assertSee('Add a registrar account')->assertSee('Account name (your label)')->assertSee('Whitelisted server IP');
        $this->post(route('admin.domains.mapping.account', $domain), ['module' => 'namecheap', 'account_name' => 'Reseller 2',
            'credentials' => ['api_user' => 'second', 'api_key' => 'BADKEY999', 'username' => 'second', 'client_ip' => '203.0.113.5']])
            ->assertSessionHasErrors('module', null, 'account');
        $this->assertSame(1, Registrar::where('module', 'namecheap')->count());
        $this->followingRedirects()->get(route('admin.domains.mapping.show', [$domain, 'new_account' => 'namecheap']))->assertDontSee('BADKEY999');

        // Right key: a second Namecheap account is saved, tested, chosen, and the domain maps to it.
        $res = $this->post(route('admin.domains.mapping.account', $domain), ['module' => 'namecheap', 'account_name' => 'Reseller 2',
            'credentials' => ['api_user' => 'second', 'api_key' => 'GOODKEY', 'username' => 'second', 'client_ip' => '203.0.113.5']]);
        $second = Registrar::where('module', 'namecheap')->where('name', 'Reseller 2')->firstOrFail();
        $res->assertRedirect(route('admin.domains.mapping.show', [$domain, 'registrar' => $second->id]))->assertSessionHas('status', fn ($m) => str_contains($m, 'Namecheap · Reseller 2 saved'));
        $this->assertSame('GOODKEY', $second->credential('api_key'));
        $this->assertTrue($second->is_active);
        $this->assertFalse(AuditLog::where('action', 'registrar.account_added')->get()->contains(fn ($l) => str_contains(json_encode($l->meta), 'GOODKEY')));
        $this->get(route('admin.domains.mapping.show', [$domain, 'registrar' => $second->id]))->assertOk()
            ->assertSee('Namecheap · Reseller 2')->assertSee('<option value="'.$second->id.'" selected', false)->assertDontSee('GOODKEY');
        $this->post(route('admin.domains.mapping.map', $domain), ['user_id' => $client->id, 'registrar_id' => $second->id])->assertSessionHas('status');
        $this->assertSame($second->id, $domain->fresh()->registrar_id);
        $this->assertNotNull($domain->fresh()->mapped_at);
        // The same name twice is refused; the Registrars page lists the extra account and still edits the first one.
        $this->post(route('admin.domains.mapping.account', $domain), ['module' => 'namecheap', 'account_name' => 'Reseller 2',
            'credentials' => ['api_key' => 'X']])->assertSessionHasErrors('account_name', null, 'account');
        $this->get(route('admin.registrars'))->assertOk()->assertSee('More registrar accounts')->assertSee('Namecheap · Reseller 2');
        $this->assertSame($first->id, Registrar::primaryFor('namecheap')->id);

        // Check live nameservers (public DNS) from the map page.
        app(\App\Services\Dns\NsLookup::class)->answer = ['dns1.registrar-servers.com', 'dns2.registrar-servers.com'];
        $this->post(route('admin.domains.mapping.check', $domain))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Live nameservers of second-acct.com: dns1.registrar-servers.com, dns2.registrar-servers.com'));
        $this->assertNotNull($domain->fresh()->ns_checked_at);

        // Adding API accounts needs registrars.manage: a support member may look and check, not add.
        $support = User::factory()->create(['role' => 'support']);
        $this->actingAs($support)->post(route('admin.domains.mapping.account', $domain), ['module' => 'namecheap', 'account_name' => 'x'])->assertForbidden();
    }

    public function test_the_chosen_account_shows_its_api_details_on_the_map_page_with_test_and_save(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->billedIn()->create();
        $nc = $this->namecheap();
        $domain = $this->domain($client, 'panel-edit.com', ['registrar_id' => $nc->id]);
        $this->fakeNamecheap(['panel-edit.com']);

        // The panel of the chosen account: user name and IP filled in, the key never printed.
        $this->actingAs($admin)->get(route('admin.domains.mapping.show', $domain))->assertOk()
            ->assertSee('API details: Namecheap')->assertSee('data-reg-panel="'.$nc->id.'"', false)
            ->assertSee('value="203.0.113.5"', false)->assertSee('Saved: leave blank to keep')
            ->assertSee('Test connection')->assertSee('Save details')->assertDontSee('NCKEY');
        $url = route('admin.domains.mapping.account-update', [$domain, $nc]);

        // Test: a wrong key fails and nothing is saved; a blank key tests the saved one.
        $this->put($url, ['intent' => 'test', 'credentials' => ['api_user' => 'ahuser', 'api_key' => 'BADKEY999', 'username' => 'ahuser', 'client_ip' => '203.0.113.9']])
            ->assertSessionHas('error');
        $this->assertSame('NCKEY', $nc->fresh()->credential('api_key'));
        $this->assertSame('203.0.113.5', $nc->fresh()->credential('client_ip'));
        $this->put($url, ['intent' => 'test', 'credentials' => ['api_user' => 'ahuser', 'api_key' => '', 'username' => 'ahuser', 'client_ip' => '203.0.113.5']])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Not saved yet'));

        // Save: new IP and key are stored (encrypted), audited without the key.
        $this->put($url, ['intent' => 'save', 'account_name' => 'Main', 'credentials' => ['api_user' => 'ahuser', 'api_key' => 'NEWKEY', 'username' => 'ahuser', 'client_ip' => '203.0.113.7']])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Connection works'));
        $nc->refresh();
        $this->assertSame(['NEWKEY', '203.0.113.7', 'Main'], [$nc->credential('api_key'), $nc->credential('client_ip'), $nc->name]);
        $this->assertFalse(AuditLog::where('action', 'registrar.updated')->get()->contains(fn ($l) => str_contains(json_encode($l->meta), 'NEWKEY')));

        // Support may map, but not edit API details.
        $this->actingAs(User::factory()->create(['role' => 'support']))->put($url, ['intent' => 'save'])->assertForbidden();
    }
}
