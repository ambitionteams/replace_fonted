<?php

namespace Tests\Feature\Billing;

use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Cart\Cart;
use App\Services\Dns\NsLookup;
use App\Services\Domains\DomainAvailability;
use App\Services\Domains\Lookup\WhoisLookup;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;

/** Owner's rule (2026-12-31): a domain that is already registered is never ordered again, whatever the way in. */
class DomainOrderRuleTest extends BillingTestCase
{
    /** What the registry answers right now: 404 = free, 200 = registered, 503 = no answer. */
    private int $registry = 404;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(fn () => Http::response(['objectClassName' => 'domain'], $this->registry));
    }

    private function add(string $name, string $action = 'register')
    {
        return $this->post(route('cart.add'), ['type' => 'domain', 'domain' => $name, 'action' => $action] + ($action === 'transfer' ? ['epp_code' => 'Secret#42'] : []));
    }

    private function checkout()
    {
        return $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1']);
    }

    private function staffOrder(User $client, array $domains)
    {
        return $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.orders.store'), ['user_id' => $client->id, 'domains' => $domains, 'payment' => 'invoice']);
    }

    private function heldDomain(User $user, string $name, string $status = 'active', array $extra = []): Domain
    {
        return Domain::create($extra + ['user_id' => $user->id, 'name' => $name, 'tld' => 'in', 'status' => $status, 'currency' => 'INR', 'recurring_amount' => 999]);
    }

    public function test_a_registered_name_does_not_get_into_the_cart_but_can_be_transferred(): void
    {
        $this->registry = 200;
        $this->actingAs(User::factory()->billedIn()->create());

        $this->add('taken.in')->assertSessionHasErrors('domain');
        $this->postJson(route('cart.add'), ['type' => 'domain', 'domain' => 'taken.in'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'already registered'));
        $this->assertSame(0, app(Cart::class)->count());

        $this->add('taken.in', 'transfer')->assertSessionHasNoErrors();
        $this->checkout()->assertSessionHasNoErrors();
        $this->assertSame('taken.in', Domain::sole()->name);
    }

    public function test_a_name_registered_after_it_went_in_the_cart_is_refused_at_checkout_despite_the_cache(): void
    {
        $this->actingAs(User::factory()->billedIn()->create());
        $this->add('mybrand.in')->assertSessionHasNoErrors();
        $this->assertSame('available', Cache::get('domain.availability.mybrand.in'));

        $this->registry = 200;
        $this->checkout()->assertSessionHasErrors('cart');
        $this->assertSame([0, 0, 0], [Order::count(), Invoice::count(), Domain::count()]);
    }

    public function test_no_order_when_nobody_can_say_or_when_the_name_answers_in_dns(): void
    {
        $this->actingAs(User::factory()->billedIn()->create());
        $this->add('mybrand.in')->assertSessionHasNoErrors();

        $this->registry = 503;
        $this->checkout()->assertSessionHasErrors('cart');
        $this->registry = 404;
        app(NsLookup::class)->answer = ['ns1.elsewhere.test'];
        Cache::flush();
        $this->checkout()->assertSessionHasErrors('cart');
        $this->assertSame(0, Order::count());

        app(NsLookup::class)->answer = [];
        Cache::flush();
        $this->checkout()->assertSessionHasNoErrors();
        $this->assertSame(1, Order::count());
    }

    public function test_a_domain_of_our_own_clients_is_never_ordered_again_not_even_as_a_transfer(): void
    {
        $owner = User::factory()->billedIn()->create();
        $other = User::factory()->billedIn()->create();
        $this->heldDomain($owner, 'live.in');
        $this->heldDomain($owner, 'waiting.in', 'pending');
        $this->heldDomain($owner, 'grace.in', 'expired', ['expires_at' => today()->subDays(3)]);

        foreach ([$owner, $other] as $user) {
            foreach (['live.in', 'waiting.in', 'grace.in'] as $name) {
                $this->actingAs($user);
                $this->add($name)->assertSessionHasErrors('domain');
                $this->add($name, 'transfer')->assertSessionHasErrors('domain');
                $this->staffOrder($user, [['action' => 'register', 'name' => $name]])->assertSessionHasErrors('domains.0.name');
                $this->staffOrder($user, [['action' => 'transfer', 'name' => $name, 'epp' => 'Secret#42']])->assertSessionHasErrors('domains.0.name');
            }
        }
        $this->assertSame(0, Order::count());
        // The public search says so too, though the registry calls the name free.
        $this->getJson(route('domains.check', ['domain' => 'waiting.in']))->assertJsonPath('results.0.status', 'registered');
    }

    public function test_staff_cannot_order_a_registered_name_or_the_same_name_twice(): void
    {
        $client = User::factory()->billedIn()->create();
        $this->registry = 200;
        $this->staffOrder($client, [['action' => 'register', 'name' => 'taken.in']])->assertSessionHasErrors('domains.0.name');

        Cache::flush();
        $this->registry = 404;
        $this->staffOrder($client, [['action' => 'register', 'name' => 'twice.in'], ['action' => 'register', 'name' => 'twice.in']])->assertSessionHasErrors();
        $this->assertSame([0, 0, 0], [Order::count(), Invoice::count(), Domain::count()]); // the first line was rolled back as well

        $this->staffOrder($client, [['action' => 'register', 'name' => 'twice.in']])->assertSessionHasNoErrors();
        $this->assertSame(1, Domain::count());
    }

    public function test_two_clients_at_the_same_moment_get_one_order(): void
    {
        [$first, $second] = User::factory()->billedIn()->count(2)->create()->all();
        $lines = app(Cart::class)->priceItems(['d1' => ['type' => 'domain', 'domain' => 'race.in', 'tld' => 'in', 'action' => 'register', 'years' => 1]], 'INR');
        $billing = app(BillingService::class);

        // Someone else holds the name while this order waits: nothing is placed.
        Sleep::fake(syncWithCarbon: true);
        $lock = Cache::lock('order-domain:race.in', 60);
        $lock->get();
        try {
            $billing->placeOrder($second, $lines, 'INR');
            $this->fail('The order did not wait for the other one.');
        } catch (ValidationException) {
            $this->assertSame(0, Order::count());
        }
        $lock->forceRelease();

        // Both passed the checks before either was saved: the second is refused by placeOrder() itself.
        $billing->placeOrder($first, $lines, 'INR');
        try {
            $billing->placeOrder($second, $lines, 'INR');
            $this->fail('The same domain was ordered twice.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('already on an account with us', $e->getMessage());
        }
        $this->assertSame([1, 1, $first->id], [Order::count(), Domain::count(), Domain::sole()->user_id]);
        $this->assertTrue(Cache::lock('order-domain:race.in', 5)->get()); // released again
    }

    public function test_a_cancelled_order_does_not_come_back_when_its_domain_was_registered_meanwhile(): void
    {
        $client = User::factory()->billedIn()->create();
        $this->staffOrder($client, [['action' => 'register', 'name' => 'later.in']])->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->post(route('admin.orders.status', $order), ['action' => 'cancel']);
        $this->assertSame('cancelled', $order->fresh()->status);

        $this->registry = 200;
        Cache::flush();
        $this->post(route('admin.orders.status', $order), ['action' => 'pending'])->assertSessionHas('error');
        $this->assertSame(['cancelled', 'cancelled', 'cancelled'], [$order->fresh()->status, Domain::sole()->status, Invoice::sole()->status]);

        $this->registry = 404;
        Cache::flush();
        $this->post(route('admin.orders.status', $order), ['action' => 'pending'])->assertSessionHas('status');
        $this->assertSame(['pending', 'pending', 'unpaid'], [$order->fresh()->status, Domain::sole()->status, Invoice::sole()->status]);
    }

    public function test_an_old_cancelled_record_cannot_become_a_second_live_one_and_does_not_block_the_live_one(): void
    {
        $user = User::factory()->billedIn()->create();
        $old = $this->heldDomain($user, 'again.in', 'cancelled');
        $live = $this->heldDomain($user, 'again.in');
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post(route('admin.domains.bulk'), ['bulk_action' => 'mark_active', 'ids' => [$old->id]]);
        $this->put(route('admin.domains.update', $old), ['status' => 'active', 'recurring_amount' => 999])->assertSessionHasErrors('name');
        $this->assertSame('cancelled', $old->fresh()->status);
        $this->put(route('admin.domains.update', $live), ['status' => 'active', 'recurring_amount' => 1200])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertEquals(1200, (float) $live->fresh()->recurring_amount);
    }

    /** rdap.org says 404 for .io, .co, .me, .us and .it because it knows no server for them: that is not "free". */
    public function test_extensions_without_rdap_ask_the_registrys_whois(): void
    {
        $this->whoisAnswers([
            'github.io' => "Domain Name: github.io\r\nRegistrar: X\r\n", 'free-one.io' => "Domain not found.\r\n>>> Last update <<<",
            'github.co' => "Domain Name: GITHUB.CO\r\n", 'free-one.co' => 'The queried object does not exist: DOMAIN NOT FOUND',
            'free-one.us' => "No Data Found\r\n", 'github.it' => "* note *\r\nDomain:             github.it\r\nStatus:             ok", 'free-one.it' => "Domain:             free-one.it\r\nStatus:             AVAILABLE",
            'locked.me' => "This domain is protected by the Registry Lock service.\r\nDomain Name: locked.me", 'busy.me' => 'Number of allowed queries exceeded.',
        ]);
        $names = ['github.io', 'free-one.io', 'github.co', 'free-one.co', 'free-one.us', 'github.it', 'free-one.it', 'locked.me', 'busy.me', 'silent.io'];
        $this->assertSame(
            ['registered', 'available', 'registered', 'available', 'available', 'registered', 'available', 'registered', 'unknown', 'unknown'],
            array_column(app(DomainAvailability::class)->checkMany($names), 'status'),
        );
        Http::assertNothingSent();
        $this->assertNull(WhoisLookup::parse('a.io', 'Domain Name: other.io'));
    }

    public function test_an_extension_nobody_can_be_asked_about_is_unknown_not_available(): void
    {
        config(['ambition.domains.rdap_bootstrap' => 'https://data.iana.org/rdap/dns.json', 'ambition.domains.whois' => []]);
        Cache::put('domain.rdap.bootstrap', ['in' => 'https://rdap.registry.in/'], 600);

        $this->assertSame('unknown', app(DomainAvailability::class)->check('github.io')['status']);
        Http::assertNothingSent();
        $this->assertSame('available', app(DomainAvailability::class)->check('mybrand.in')['status']);
    }
}
