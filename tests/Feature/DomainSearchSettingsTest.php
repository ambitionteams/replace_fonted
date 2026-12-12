<?php

namespace Tests\Feature;

use App\Models\Registrar;
use App\Models\SiteSetting;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\Domains\DomainSearchSettings;
use Database\Seeders\PricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Admin > Settings > Domain search: the source of the public domain search (RDAP, registrar, WhoisXML, custom API). */
class DomainSearchSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PricingSeeder::class);
        config(['admin.require_two_factor' => false]);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function save(array $data): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin)->put(route('admin.settings.domain-search'), $data + ['domain_search_fallback' => '1']);
    }

    public function test_rdap_is_the_default_and_the_settings_page_shows_the_section(): void
    {
        $this->assertSame('rdap', app(DomainSearchSettings::class)->source());
        $this->actingAs($this->admin)->get(route('admin.settings'))->assertOk()
            ->assertSee('Domain search')->assertSee('Free RDAP')->assertSee('WhoisXML API')->assertSee('Custom JSON API');
    }

    public function test_whoisxml_key_is_stored_encrypted_never_shown_and_answers_the_search(): void
    {
        $key = 'at_FAKEwhoisKEYforTESTS123';
        Http::fake([
            'domain-availability.whoisxmlapi.com/*' => fn (HttpRequest $r) => Http::response(['DomainInfo' => [
                'domainAvailability' => $r['domainName'] === 'takenbrand.com' ? 'UNAVAILABLE' : 'AVAILABLE',
                'domainName' => $r['domainName'],
            ]]),
            '*' => Http::response('', 500),
        ]);

        $this->save(['domain_search_source' => 'whoisxml'])->assertSessionHasErrorsIn('domainSearch', ['domain_search_api_key']);
        $this->save(['domain_search_source' => 'whoisxml', 'domain_search_api_key' => $key])->assertSessionHasNoErrors()->assertSessionHas('status');

        $stored = SiteSetting::where('key', DomainSearchSettings::KEY)->value('value');
        $this->assertNotSame($key, $stored);
        $this->assertSame($key, app(DomainSearchSettings::class)->apiKey());
        $this->get(route('admin.settings'))->assertDontSee($key)->assertDontSee($stored)->assertSee('A key is saved');

        $this->getJson(route('domains.check', ['domain' => 'takenbrand.com']))->assertOk()
            ->assertJsonPath('results.0.domain', 'takenbrand.com')->assertJsonPath('results.0.status', 'registered')
            ->assertJsonPath('results.1.status', 'available');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'whoisxmlapi.com') && $r['apiKey'] === $key);

        // Blank keeps the key; the test button reports success.
        $this->save(['domain_search_source' => 'whoisxml', 'domain_search_api_key' => ''])->assertSessionHasNoErrors();
        $this->assertSame($key, app(DomainSearchSettings::class)->apiKey());
        $this->post(route('admin.settings.domain-search.test'))->assertSessionHas('error')->assertSessionHas('domainSearchTest.ok', false); // google.com answered available by the fake
    }

    public function test_custom_api_reads_the_configured_field_and_the_test_button_passes(): void
    {
        Http::fake([
            'api.example.test/*' => fn (HttpRequest $r) => Http::response(['data' => ['status' => str_starts_with((string) $r['d'], 'google.') ? 'registered' : 'free']]),
            '*' => Http::response('', 500),
        ]);

        $this->save(['domain_search_source' => 'custom', 'domain_search_custom_url' => 'https://api.example.test/check'])
            ->assertSessionHasErrorsIn('domainSearch', ['domain_search_custom_url']); // {domain} missing
        $this->save([
            'domain_search_source' => 'custom', 'domain_search_custom_url' => 'https://api.example.test/check?d={domain}&k={key}',
            'domain_search_api_key' => 'secret-key', 'domain_search_custom_field' => 'data.status', 'domain_search_custom_available' => 'free',
        ])->assertSessionHasNoErrors();

        $this->post(route('admin.settings.domain-search.test'))->assertSessionHas('domainSearchTest.ok', true)->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'k=secret-key'));
        $this->getJson(route('domains.check', ['domain' => 'freshname']))->assertJsonPath('results.0.status', 'available');
    }

    public function test_a_registrar_account_can_power_the_search(): void
    {
        $registrar = Registrar::create(['module' => 'namecheap', 'name' => 'NC main', 'is_active' => true, 'sandbox' => false,
            'credentials' => ['api_user' => 'u', 'api_key' => 'k', 'client_ip' => '1.2.3.4']]);
        Http::fake([
            'api.namecheap.com/*' => fn (HttpRequest $r) => Http::response('<?xml version="1.0"?><ApiResponse Status="OK"><CommandResponse>'
                .collect(explode(',', $r['DomainList']))->map(fn ($d) => '<DomainCheckResult Domain="'.$d.'" Available="'.(str_starts_with($d, 'google.') ? 'false' : 'true').'" IsPremiumName="false"/>')->implode('')
                .'</CommandResponse></ApiResponse>'),
            '*' => Http::response('', 500),
        ]);

        $this->save(['domain_search_source' => 'registrar'])->assertSessionHasErrorsIn('domainSearch', ['domain_search_registrar']);
        $this->save(['domain_search_source' => 'registrar', 'domain_search_registrar' => (string) $registrar->id])->assertSessionHasNoErrors();

        $this->assertStringContainsString('NC main', app(DomainSearchSettings::class)->label());
        $this->post(route('admin.settings.domain-search.test'))->assertSessionHas('domainSearchTest.ok', true);
        $this->getJson(route('domains.check', ['domain' => 'google.com']))->assertJsonPath('results.0.status', 'registered');
    }

    public function test_a_registrar_can_be_added_right_in_the_domain_search_section(): void
    {
        Http::fake([
            'api.namecheap.com/*' => fn (HttpRequest $r) => Http::response('<?xml version="1.0"?><ApiResponse Status="OK"><CommandResponse>'
                .collect(explode(',', $r['DomainList']))->map(fn ($d) => '<DomainCheckResult Domain="'.$d.'" Available="'.(str_starts_with($d, 'google.') ? 'false' : 'true').'" IsPremiumName="false"/>')->implode('')
                .'</CommandResponse></ApiResponse>'),
            '*' => Http::response('', 500),
        ]);
        $this->actingAs($this->admin)->get(route('admin.settings'))->assertSee('Add your registrar')->assertSee('Namecheap');

        $creds = ['api_user' => 'ahuser', 'username' => 'ahuser', 'client_ip' => '203.0.113.5'];
        $this->save(['domain_search_source' => 'registrar', 'registrar_module' => 'namecheap', 'registrar_credentials' => $creds])
            ->assertSessionHasErrorsIn('domainSearch', ['registrar_credentials']); // API key missing
        $this->save(['domain_search_source' => 'registrar', 'registrar_module' => 'namecheap', 'registrar_credentials' => $creds + ['api_key' => 'NCKEY1']])
            ->assertSessionHasNoErrors();

        $registrar = Registrar::where('module', 'namecheap')->firstOrFail();
        $this->assertTrue($registrar->is_active);
        $this->assertSame('NCKEY1', $registrar->credentials['api_key']);
        $this->assertSame((string) $registrar->id, app(DomainSearchSettings::class)->value('domain_search_registrar'));
        $this->getJson(route('domains.check', ['domain' => 'google.com']))->assertJsonPath('results.0.status', 'registered');
        $this->get(route('admin.settings'))->assertDontSee('NCKEY1');
    }

    public function test_namecheap_key_error_explains_the_sandbox_switch(): void
    {
        $bad = '<?xml version="1.0"?><ApiResponse Status="ERROR"><Errors><Error Number="1011102">API Key is invalid or API access has not been enabled</Error></Errors></ApiResponse>';
        Http::fake(['api.sandbox.namecheap.com/*' => Http::response($bad), 'api.namecheap.com/*' => Http::response($bad)]);
        $registrar = Registrar::create(['module' => 'namecheap', 'name' => 'NC', 'is_active' => true, 'sandbox' => true,
            'credentials' => ['api_user' => 'u', 'api_key' => 'k', 'username' => 'u', 'client_ip' => '203.0.113.5']]);

        try {
            app(\App\Services\Registrars\DomainOperations::class)->driver($registrar)->checkAvailability(['example.com']);
            $this->fail('Expected an error.');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('Switch Sandbox off', $e->getMessage());
        }

        $registrar->update(['sandbox' => false]);
        try {
            app(\App\Services\Registrars\DomainOperations::class)->driver($registrar->fresh())->checkAvailability(['example.com']);
            $this->fail('Expected an error.');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('login name', $e->getMessage());
            $this->assertStringNotContainsString('Sandbox', $e->getMessage());
        }
    }

    public function test_resellerclub_account_from_email_provider_can_power_the_search(): void
    {
        Http::fake([
            'httpapi.com/api/domains/available.json*' => function (HttpRequest $r) {
                parse_str('', $none);
                preg_match_all('/tlds=([a-z.]+)/', $r->url(), $m);
                preg_match('/domain-name=([a-z0-9-]+)/', $r->url(), $n);

                return Http::response(collect($m[1])->mapWithKeys(fn ($tld) => [$n[1].'.'.$tld => ['status' => $n[1] === 'google' ? 'regthroughothers' : 'available']])->all());
            },
            '*' => Http::response('', 500),
        ]);
        $this->save(['domain_search_source' => 'resellerclub'])->assertSessionHasErrorsIn('domainSearch', ['domain_search_source']);

        app(\App\Services\Email\ResellerClubSettings::class)->save(['resellerclub_reseller_id' => '1326494'], 'rc-key');
        $this->save(['domain_search_source' => 'resellerclub'])->assertSessionHasNoErrors();
        $this->getJson(route('domains.check', ['domain' => 'google.com']))->assertJsonPath('results.0.status', 'registered');
        $this->getJson(route('domains.check', ['domain' => 'freshbrandxyz.com']))->assertJsonPath('results.0.status', 'available');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'domain-name=google') && substr_count($r->url(), 'tlds=') > 1 && str_contains($r->url(), 'auth-userid=1326494'));
    }

    public function test_a_failing_api_falls_back_to_rdap_unless_switched_off(): void
    {
        Http::fake([
            'domain-availability.whoisxmlapi.com/*' => Http::response('', 500),
            'rdap.org/domain/*' => Http::response([], 404),
            '*' => Http::response('', 500),
        ]);
        $this->save(['domain_search_source' => 'whoisxml', 'domain_search_api_key' => 'k'])->assertSessionHasNoErrors();
        $this->getJson(route('domains.check', ['domain' => 'brandone.in']))->assertJsonPath('results.0.status', 'available');

        $this->save(['domain_search_source' => 'whoisxml', 'domain_search_fallback' => '0']);
        $this->getJson(route('domains.check', ['domain' => 'brandtwo.in']))->assertJsonPath('results.0.status', 'unknown');
    }

    public function test_rdap_asks_the_registry_directly_and_retries_through_rdap_org(): void
    {
        config(['ambition.domains.rdap_bootstrap' => 'https://data.iana.org/rdap/dns.json']);
        Http::fake([
            'data.iana.org/*' => Http::response(['services' => [[['com', 'net'], ['http://rdap.verisign.test/com/v1/', 'https://rdap.verisign.test/com/v1/']]]]),
            'rdap.verisign.test/com/v1/domain/taken.com' => Http::response(['ldhName' => 'TAKEN.COM']),
            'rdap.verisign.test/com/v1/domain/flaky.com' => Http::response('', 429),
            'rdap.verisign.test/*' => Http::response([], 404),
            'rdap.org/domain/flaky.com' => Http::response(['ldhName' => 'FLAKY.COM']),
            '*' => Http::response('', 500),
        ]);

        $this->getJson(route('domains.check', ['domain' => 'taken.com']))->assertJsonPath('results.0.status', 'registered');
        $this->getJson(route('domains.check', ['domain' => 'freshname.com']))->assertJsonPath('results.0.status', 'available');
        $this->getJson(route('domains.check', ['domain' => 'flaky.com']))->assertJsonPath('results.0.status', 'registered');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://rdap.verisign.test/com/v1/domain/taken.com');
        Http::assertNotSent(fn (HttpRequest $r) => $r->url() === 'https://rdap.org/domain/taken.com');
    }

    public function test_only_staff_who_manage_registrars_can_change_it(): void
    {
        $role = StaffRole::create(['name' => 'Brand only', 'slug' => 'brand-only', 'permissions' => ['settings.brand']]);
        $staff = User::factory()->create(['role' => 'staff', 'staff_role_id' => $role->id]);

        $this->actingAs($staff)->put(route('admin.settings.domain-search'), ['domain_search_source' => 'rdap'])->assertForbidden();
        $this->actingAs($staff)->get(route('admin.settings'))->assertOk()->assertDontSee('Search source');
    }
}
