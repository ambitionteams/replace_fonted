<?php

namespace Tests\Feature\Automation;

use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\DomainTld;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Registrar;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Services\Registrars\DomainOperations;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Tests\Feature\Billing\BillingTestCase;

/**
 * Owner 2026-12-14: per extension Manual / Automatic buying with its own registrar, the admin "place it now through the
 * API" button, the renewal checkout (years, new expiry, grace period, registry limit), hosting plans pinned to a WHM
 * server and the client's own cPanel password change.
 */
class DomainBuyingAndHostingTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false, 'billing.nameservers' => ['ns1.ambitionhost.in', 'ns2.ambitionhost.in']]);
        Mail::fake();
    }

    private function registrar(string $module, bool $default = false): Registrar
    {
        return Registrar::create([
            'module' => $module, 'name' => ucfirst($module), 'sandbox' => true, 'is_active' => true, 'is_default' => $default,
            'credentials' => ['api_user' => 'ahuser', 'api_key' => 'NCKEY', 'username' => 'ahuser', 'client_ip' => '203.0.113.5'],
        ]);
    }

    private function xml(string $inner = ''): string
    {
        return '<?xml version="1.0"?><ApiResponse Status="OK"><Errors/><CommandResponse>'.$inner.'</CommandResponse></ApiResponse>';
    }

    private function buyDomain(User $user): Domain
    {
        $this->actingAs($user)->post(route('cart.add'), ['type' => 'domain', 'domain' => 'myshop.in', 'action' => 'register']);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertSessionHasNoErrors();
        $this->post(route('invoices.test.complete', Invoice::latest('id')->first()), ['outcome' => 'success']);

        return Domain::sole();
    }

    private function domain(User $user, array $attrs = []): Domain
    {
        return Domain::create($attrs + [
            'user_id' => $user->id, 'name' => 'myshop.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR',
            'recurring_amount' => 699, 'auto_renew' => false, 'registered_at' => now()->subYear(),
            'expires_at' => now()->addMonth()->startOfDay(),
        ]);
    }

    public function test_admin_sets_manual_or_automatic_buying_and_the_registrar_per_extension(): void
    {
        $namecheap = $this->registrar('namecheap', default: true);
        $bigrock = $this->registrar('bigrock');
        $in = DomainTld::where('tld', 'in')->firstOrFail();
        $com = DomainTld::where('tld', 'com')->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.registrars'))->assertOk()
            ->assertSee('How each extension is bought')
            ->assertSee('name="tlds['.$in->id.'][mode]"', false)
            ->assertSee('Waits for your team');

        $this->post(route('admin.registrars.buying'), ['tlds' => [
            $in->id => ['mode' => 'auto', 'registrar_id' => $bigrock->id],
            $com->id => ['mode' => 'auto', 'registrar_id' => ''],
        ]])->assertRedirect();
        $this->assertSame([true, $bigrock->id], [$in->fresh()->auto_purchase, $in->fresh()->registrar_id]);
        $this->assertSame([true, null], [$com->fresh()->auto_purchase, $com->fresh()->registrar_id]);
        $this->assertTrue(AuditLog::where('action', 'registrar.tld_buying')->exists());

        // The page says where each one goes: BigRock has no API, so .in still waits for the team; .com goes to the default.
        $this->get(route('admin.registrars'))->assertSee($bigrock->label().' has no API: waits for your team')->assertSee('Bought at Namecheap');

        // The picked registrar wins over the default for a new domain of that extension.
        $user = User::factory()->create();
        $ops = app(DomainOperations::class);
        $this->assertSame($bigrock->id, $ops->registrarFor($this->domain($user))->id);
        $this->assertSame($namecheap->id, $ops->registrarFor(Domain::create(['user_id' => $user->id, 'name' => 'myshop.com', 'tld' => 'com', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 999]))->id);

        // Saving prices no longer touches the buying mode, and staff without registrars.manage cannot change it.
        $this->post(route('admin.pricing.tlds'), ['tlds' => [$in->id => ['is_active' => '1']]])->assertRedirect();
        $this->assertTrue($in->fresh()->auto_purchase);
        $this->actingAs(User::factory()->create(['role' => 'support']))
            ->post(route('admin.registrars.buying'), ['tlds' => [$in->id => ['mode' => 'manual']]])->assertForbidden();
        $this->assertTrue($in->fresh()->auto_purchase);
    }

    public function test_automatic_extension_with_a_manual_registrar_keeps_the_order_for_staff(): void
    {
        $this->registrar('namecheap', default: true);
        $bigrock = $this->registrar('bigrock');
        DomainTld::where('tld', 'in')->update(['auto_purchase' => true, 'registrar_id' => $bigrock->id]);
        Http::fake(['*' => Http::response('', 404)]);

        $domain = $this->buyDomain(User::factory()->billedIn('29')->create());

        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'namecheap'));
        $this->assertSame(['pending', 'register'], [$domain->status, $domain->pending_action]);
    }

    public function test_staff_place_a_waiting_order_through_the_registrar_api_with_one_button(): void
    {
        $namecheap = $this->registrar('namecheap', default: true);
        Http::fake([
            'api.sandbox.namecheap.com/*' => Http::sequence()
                ->push($this->xml('<DomainCreateResult Domain="myshop.in" Registered="true"/>'))
                ->push($this->xml('<DomainRenewResult DomainName="myshop.in" Renew="true"/>')),
            '*' => Http::response('', 404),
        ]);
        $user = User::factory()->billedIn('29')->create();
        $domain = $this->buyDomain($user);
        $this->assertSame('register', $domain->pending_action); // manual extension: waits for staff

        $staff = User::factory()->create(['role' => 'admin']);
        $this->actingAs($staff)->get(route('admin.domains.show', $domain))->assertOk()->assertSee('Register now at Namecheap')->assertSee('Please accept the order first');
        $this->post(route('admin.domains.action', $domain), ['action' => 'api_purchase'])->assertSessionHas('error');
        Http::assertNotSent(fn (HttpRequest $r) => ($r['Command'] ?? null) === 'namecheap.domains.create'); // nothing is bought before the order is accepted
        $this->post(route('admin.orders.status', $domain->order_id), ['action' => 'accept'])->assertSessionHas('status');
        $this->post(route('admin.domains.action', $domain), ['action' => 'api_purchase'])->assertSessionHas('status');

        Http::assertSent(fn (HttpRequest $r) => ($r['Command'] ?? null) === 'namecheap.domains.create' && $r['DomainName'] === 'myshop.in');
        $domain->refresh();
        $this->assertSame(['active', $namecheap->id, null], [$domain->status, $domain->registrar_id, $domain->pending_action]);

        // A paid renewal can be placed the same way, and the page shows the expiry before and after.
        $expires = $domain->expires_at;
        $domain->forceFill(['pending_action' => 'renew', 'pending_years' => 2, 'pending_since' => now()])->save();
        $this->get(route('admin.domains.show', $domain))->assertSee('Renew now at Namecheap')
            ->assertSee('after renewal '.$expires->copy()->addYears(2)->format('j M Y'));
        $this->post(route('admin.domains.action', $domain), ['action' => 'api_purchase'])->assertSessionHas('status');
        $this->assertTrue($domain->fresh()->expires_at->eq($expires->copy()->addYears(2)));
        $this->assertNull($domain->fresh()->pending_action);
    }

    public function test_renewal_checkout_shows_years_and_new_expiry_then_pays_and_waits_for_staff(): void
    {
        $user = User::factory()->billedIn('29')->create();
        $domain = $this->domain($user);
        $expires = $domain->expires_at;

        $this->actingAs($user)->get(route('dashboard.domains.show', $domain))->assertOk()
            ->assertSee(route('dashboard.domains.renew.form', $domain), false);
        $this->get(route('dashboard.domains.renew.form', $domain))->assertOk()
            ->assertSee('How long?')
            ->assertSee('New expiry '.$expires->copy()->addYears(3)->format('j M Y'))
            ->assertSee('Continue to payment');

        // 1 year chosen, then changed to 3: the unpaid invoice is replaced, not doubled.
        $this->post(route('dashboard.domains.renew', $domain), ['years' => 1])->assertRedirect();
        $first = Invoice::latest('id')->first();
        $this->post(route('dashboard.domains.renew', $domain), ['years' => 3])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'new expiry '.$expires->copy()->addYears(3)->format('j M Y')));
        $this->assertSame('cancelled', $first->fresh()->status);
        $invoice = Invoice::where('status', 'unpaid')->sole();
        $this->assertSame(3, (int) $invoice->items->first()->meta['years']);
        $this->assertStringContainsString('3 Year/s ('.$expires->format('d/m/Y').' - '.$expires->copy()->addYears(3)->subDay()->format('d/m/Y').')', $invoice->items->first()->publicDescription());
        $this->assertEqualsWithDelta(699 * 3, (float) $invoice->items->first()->amount, 0.01);

        // Paid: manual extension, so it waits for the domain team; the client cannot pay a second renewal meanwhile.
        $this->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);
        $domain->refresh();
        $this->assertSame(['renew', 3], [$domain->pending_action, $domain->pending_years]);
        $this->get(route('dashboard.domains.renew.form', $domain))->assertSee('Your renewal is paid');
        $this->post(route('dashboard.domains.renew', $domain), ['years' => 1])->assertSessionHas('error');

        // Staff mark it renewed: the expiry moves by the paid years.
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.domains.action', $domain), ['action' => 'mark_renewed'])->assertSessionHas('status');
        $this->assertTrue($domain->fresh()->expires_at->eq($expires->copy()->addYears(3)));
    }

    public function test_renewal_respects_the_registry_limit_the_grace_period_and_pending_orders(): void
    {
        $user = User::factory()->billedIn('29')->create();

        // Already 8.5 years ahead: one more year at most (the 10-year limit).
        $long = $this->domain($user, ['name' => 'long.in', 'expires_at' => now()->addYears(8)->addMonths(6)]);
        $this->assertSame(1, $long->renewal()['max_years']);
        $this->actingAs($user)->post(route('dashboard.domains.renew', $long), ['years' => 2])->assertSessionHasErrors('years');
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, $this->domain($user, ['name' => 'full.in', 'expires_at' => now()->addYears(10)])->renewal()['max_years']);

        // Expired 10 days ago: still renewable inside the 30-day grace, from the old expiry date.
        $late = $this->domain($user, ['name' => 'late.in', 'status' => 'expired', 'expires_at' => now()->subDays(10)->startOfDay()]);
        $this->get(route('dashboard.domains.renew.form', $late))->assertOk()->assertSee('Renew before');
        $this->post(route('dashboard.domains.renew', $late), ['years' => 1])->assertRedirect();
        $this->assertSame(1, Invoice::count());

        // Expired 40 days ago: closed, the client is sent to support.
        $lost = $this->domain($user, ['name' => 'lost.in', 'status' => 'expired', 'expires_at' => now()->subDays(40)]);
        $this->get(route('dashboard.domains.renew.form', $lost))->assertOk()->assertSee('The renewal period ended');
        $this->post(route('dashboard.domains.renew', $lost), ['years' => 1])->assertSessionHas('error');

        // A registration still waiting for staff cannot be renewed yet.
        $new = $this->domain($user, ['name' => 'fresh.in', 'status' => 'pending', 'pending_action' => 'register']);
        $this->post(route('dashboard.domains.renew', $new), ['years' => 1])->assertSessionHas('error');
        $this->assertSame(1, Invoice::count());

        // Another client's domain is not reachable.
        $this->actingAs(User::factory()->create())->get(route('dashboard.domains.renew.form', $late))->assertNotFound();
    }

    public function test_plan_pinned_to_a_whm_server_creates_accounts_only_there(): void
    {
        HostingPlan::where('slug', 'shared-plus')->update(['server_module' => 'cpanel', 'server_package' => 'ah_business']);
        $empty = Server::create(['name' => 'Empty', 'module' => 'cpanel', 'hostname' => 'web1.example.net', 'username' => 'root', 'credentials' => 'T1', 'is_active' => true]);
        $pinned = Server::create(['name' => 'Pinned', 'module' => 'cpanel', 'hostname' => 'web2.example.net', 'username' => 'root', 'credentials' => 'T2', 'is_active' => true]);
        Http::fake(['*/json-api/createacct*' => Http::response(['metadata' => ['result' => 1, 'reason' => 'OK'], 'data' => []]), '*/domain/myshop.in' => Http::response(['ldhName' => 'myshop.in']), '*' => Http::response('', 404)]);

        // Admin assigns the server on the plan page (Products & pricing > plan > Set-up).
        $plan = HostingPlan::where('slug', 'shared-plus')->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.pricing.plan', $plan))->assertOk()->assertSee('name="server_id"', false)->assertSee('Pinned (web2.example.net)');
        $this->put(route('admin.pricing.plan.update', $plan), [
            'name' => $plan->name, 'setup' => 'auto', 'server_module' => 'cpanel', 'server_package' => 'ah_business', 'server_id' => $pinned->id, 'is_active' => '1',
        ])->assertRedirect(route('admin.pricing.plan', $plan));
        $this->assertSame($pinned->id, $plan->fresh()->server_id);

        $user = User::factory()->billedIn('29')->create();
        $this->withPlanInCart($user);
        $line = collect(session('cart.items'))->search(fn ($item) => ($item['type'] ?? null) === 'plan');
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => [$line => 'myshop.in']])->assertSessionHasNoErrors();
        $this->post(route('invoices.test.complete', Invoice::latest('id')->first()), ['outcome' => 'success']);

        $service = Service::sole();
        $this->assertSame(['active', $pinned->id], [$service->status, $service->server_id]);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'web2.example.net:2087/json-api/createacct'));
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'web1.example.net:2087/json-api/createacct'));

        // A switched-off pinned server is not swapped for another one: the order waits with a clear reason.
        $pinned->update(['is_active' => false]);
        $second = Service::create(['user_id' => $user->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually',
            'domain' => 'other.in', 'status' => 'pending', 'currency' => 'INR', 'recurring_amount' => 100]);
        $this->assertFalse(app(\App\Services\Provisioning\Provisioner::class)->create($second));
        $this->assertStringContainsString('assigned to this plan', $second->fresh()->provisioning_error);
        $this->assertNull($second->fresh()->server_id);
        $this->assertNotNull($empty->id);
    }

    public function test_client_changes_the_cpanel_password_from_the_dashboard(): void
    {
        $server = Server::create(['name' => 'Mumbai 1', 'module' => 'cpanel', 'hostname' => 'web1.example.net', 'username' => 'root', 'credentials' => 'T1', 'is_active' => true]);
        $user = User::factory()->create();
        $service = Service::create(['user_id' => $user->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually',
            'domain' => 'myshop.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 100, 'server_id' => $server->id,
            'username' => 'myshop', 'password' => 'OldPassw0rd123', 'next_due_at' => now()->addYear()]);
        Http::fake(['*/json-api/passwd*' => Http::response(['metadata' => ['result' => 1, 'reason' => 'OK'], 'data' => []]), '*' => Http::response('', 404)]);

        $this->actingAs($user)->get(route('dashboard.services.show', $service))->assertOk()
            ->assertSee('Change cPanel password')->assertSee('web1.example.net:2083')
            ->assertSee('Show login details')->assertDontSee('OldPassw0rd123')->assertDontSee('Plan specs');

        // Show login details (owner 2026-12-19): URL, username and password with copy buttons, only in the POST response.
        $this->post(route('dashboard.services.panel-login', $service))->assertOk()
            ->assertSee('https://web1.example.net:2083')->assertSee('data-panel-password', false)->assertSee('OldPassw0rd123')->assertDontSee('Show login details');
        $this->assertStringNotContainsString('OldPassw0rd123', json_encode(AuditLog::where('action', 'service.panel_login_viewed')->sole()->toArray()));
        $this->get(route('dashboard.services.show', $service))->assertDontSee('OldPassw0rd123');

        // Weak, mismatched or username-containing passwords are refused before WHM is called.
        $this->post(route('dashboard.services.panel-password', $service), ['password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password', null, 'panelPassword');
        $this->post(route('dashboard.services.panel-password', $service), ['password' => 'Myshop#12345678', 'password_confirmation' => 'Myshop#12345678'])
            ->assertSessionHasErrors('password', null, 'panelPassword');
        Http::assertNothingSent();

        $new = 'BlueRiver#2026Sun';
        $this->post(route('dashboard.services.panel-password', $service), ['password' => $new, 'password_confirmation' => $new])
            ->assertSessionHas('status')->assertSessionMissing('_old_input.password');

        // Sent as a POST form, never in the URL; stored encrypted; never in the audit log.
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_contains($r->url(), '/json-api/passwd')
            && ! str_contains($r->url(), $new) && $r['user'] === 'myshop' && $r['password'] === $new);
        $this->assertSame($new, $service->fresh()->password);
        $this->assertNotSame($new, $service->fresh()->getRawOriginal('password'));
        $log = AuditLog::where('action', 'service.panel_password_changed')->sole();
        $this->assertStringNotContainsString($new, json_encode($log->toArray()));

        // Another client's service: 404.
        $this->actingAs(User::factory()->create())
            ->post(route('dashboard.services.panel-password', $service), ['password' => $new, 'password_confirmation' => $new])->assertNotFound();
        $this->post(route('dashboard.services.panel-login', $service))->assertNotFound();
    }

    /** Found with two requests at the same moment: the registrar got (and would have charged) the renewal twice. */
    public function test_two_staff_pressing_renew_now_together_buy_one_renewal(): void
    {
        $this->registrar('namecheap', default: true);
        Http::fake([
            'api.sandbox.namecheap.com/*' => Http::response($this->xml('<DomainRenewResult DomainName="myshop.in" Renew="true"/>')),
            '*' => Http::response('', 404),
        ]);
        $domain = $this->domain(User::factory()->billedIn('29')->create(), ['registrar_id' => Registrar::value('id')]);
        $domain->forceFill(['pending_action' => 'renew', 'pending_years' => 1, 'pending_since' => now()])->save();
        $expires = $domain->expires_at->copy();
        [$first, $second] = [Domain::find($domain->id), Domain::find($domain->id)]; // both requests read it before either is done

        $this->assertTrue(app(DomainOperations::class)->purchaseNow($first)[0]);
        app(DomainOperations::class)->purchaseNow($second);

        $renewals = Http::recorded(fn (HttpRequest $r) => ($r['Command'] ?? null) === 'namecheap.domains.renew');
        $this->assertCount(1, $renewals);
        $this->assertTrue($domain->fresh()->expires_at->eq($expires->addYear()));
    }

    /** Someone else is buying it at this moment: nothing is sent, and the page does not say that it was refused. */
    public function test_a_purchase_in_progress_is_not_sent_again(): void
    {
        $this->registrar('namecheap', default: true);
        Http::fake(['*' => Http::response('', 404)]);
        $domain = $this->domain(User::factory()->billedIn('29')->create(), ['registrar_id' => Registrar::value('id')]);
        $domain->forceFill(['pending_action' => 'renew', 'pending_years' => 1, 'pending_since' => now()])->save();
        Sleep::fake(syncWithCarbon: true);
        Cache::lock('buy-domain:'.$domain->id, 600)->get();

        [$ok, $message] = app(DomainOperations::class)->purchaseNow($domain);

        $this->assertFalse($ok);
        $this->assertStringContainsString('being placed at the registrar right now', $message);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'namecheap'));
    }
}
