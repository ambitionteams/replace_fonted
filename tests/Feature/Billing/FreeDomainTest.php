<?php

namespace Tests\Feature\Billing;

use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PromoCode;
use App\Models\Service;
use App\Models\User;
use App\Services\Cart\Cart;
use App\Services\Cart\FreeDomains;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\Http;

/** Owner 2027-01-01: a yearly hosting plan brings the domain its card names, free for one year, and nothing else becomes free. */
class FreeDomainTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(fn () => Http::response([], 404)); // the registry knows no such name: free to register
        config(['admin.require_two_factor' => false]);
    }

    private function plan(string $slug, string $cycle = 'annually'): string
    {
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => $slug, 'cycle' => $cycle])->assertSessionHasNoErrors();

        return array_key_last(session('cart.items'));
    }

    private function domain(string $name, array $more = []): string
    {
        $this->post(route('cart.add'), ['type' => 'domain', 'domain' => $name] + $more)->assertSessionHasNoErrors();

        return array_key_last(session('cart.items'));
    }

    /** @return array<string, float> domain => amount in the cart */
    private function amounts(string $currency = 'INR'): array
    {
        return collect(app(Cart::class)->lines($currency))->where('type', 'domain')->pluck('amount', 'domain')->map(fn ($a) => (float) $a)->all();
    }

    private function register(string $tld, string $currency = 'INR'): float
    {
        return app(PricingService::class)->tldPrice($tld, 'register', $currency);
    }

    public function test_the_cart_asks_for_the_free_domain_and_takes_off_the_first_year(): void
    {
        $this->plan('shared-plus');
        $this->get(route('cart.index'))->assertOk()->assertSee('Please add your free .in domain')->assertSee('ask our sales team for it later')
            ->assertSee('data-free-tlds="in"', false)->assertSee('Continue to checkout');

        $this->domain('newshop.in');
        $this->assertSame(['newshop.in' => 0.0], $this->amounts());
        $this->get(route('cart.index'))->assertOk()->assertDontSee('Please add your free')->assertSee('first year free with Plus')->assertSee('Free domain');
        $this->assertEquals(app(PricingService::class)->quote('shared-plus', 'annually', 'INR')['price'], app(Cart::class)->summary('INR')['total']);
        $this->assertSame(0.0, $this->amounts('USD')['newshop.in']);
    }

    public function test_the_order_matches_the_plan_is_marked_and_renews_at_the_normal_price(): void
    {
        $user = User::factory()->billedIn('27')->create();
        $this->actingAs($user);
        $this->domain('newshop.in'); // the domain first, the plan after it
        $this->plan('shared-plus');
        $this->get(route('checkout'))->assertOk()->assertSee('first year free with Plus')->assertDontSee('is not added yet');
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains('newshop.in'),
            'amount' => 1, 'free_domain' => '.com'])->assertSessionHasNoErrors();

        $invoice = Invoice::sole();
        $price = app(PricingService::class)->quote('shared-plus', 'annually', 'INR')['price'];
        $this->assertEquals($price, (float) $invoice->subtotal);
        $item = $invoice->items()->where('kind', 'new_domain')->sole();
        $this->assertEquals(0, (float) $item->amount);
        $this->assertSame(Service::sole()->id, $item->meta['free_service']);
        $this->assertArrayNotHasKey('free_line', $item->meta);
        $domain = Domain::sole();
        $this->assertSame('pending', $domain->status);
        $this->assertNull($domain->pending_action); // nothing is bought before the payment
        $this->assertEquals(app(PricingService::class)->tldPrice('in', 'renew', 'INR'), (float) $domain->recurring_amount);
        $this->assertSame('newshop.in', app(FreeDomains::class)->usedBy(Service::sole())->name);
    }

    public function test_only_the_right_plan_period_ending_and_kind_make_a_domain_free(): void
    {
        $in = $this->register('in');

        $plan = $this->plan('shared-plus', 'monthly');
        $this->domain('newshop.in');
        $this->assertSame(['newshop.in' => $in], $this->amounts());
        $this->get(route('cart.index'))->assertDontSee('Please add your free');
        $this->post(route('cart.cycle', $plan), ['cycle' => 'semiannually']);
        $this->assertSame($in, $this->amounts()['newshop.in']);
        $this->post(route('cart.cycle', $plan), ['cycle' => 'annually']);
        $this->assertSame(0.0, $this->amounts()['newshop.in']);

        // Back to monthly, or the plan removed: the normal price returns, and the client is told.
        $this->post(route('cart.cycle', $plan), ['cycle' => 'monthly'])->assertSessionHas('status', fn ($s) => str_contains($s, 'newshop.in is now at its normal price'));
        $this->assertSame($in, $this->amounts()['newshop.in']);
        $this->post(route('cart.cycle', $plan), ['cycle' => 'annually']);
        $this->delete(route('cart.remove', $plan))->assertSessionHas('status', fn ($s) => str_contains($s, 'normal price'));
        $this->assertSame($in, $this->amounts()['newshop.in']);

        // Yearly plans that name no domain, and products that are not web hosting.
        foreach (['shared-starter', 'unlimited-seed', 'email-starter'] as $slug) {
            $this->plan($slug);
        }
        HostingPlan::where('group', 'vps')->first()->update(['free_domain' => '.in']);
        $this->plan(HostingPlan::where('group', 'vps')->first()->slug);
        $this->assertSame($in, $this->amounts()['newshop.in']);
    }

    public function test_other_endings_and_transfers_are_charged(): void
    {
        $this->plan('shared-plus');
        $this->domain('newshop.com');
        $this->domain('newshop.co.in');
        $this->domain('oldshop.in', ['action' => 'transfer', 'epp_code' => 'EPP-123456']);
        $this->assertSame([
            'newshop.com' => $this->register('com'), 'newshop.co.in' => $this->register('co.in'),
            'oldshop.in' => app(PricingService::class)->tldPrice('in', 'transfer', 'INR'),
        ], $this->amounts());
        $this->get(route('cart.index'))->assertSee('Please add your free .in domain');
    }

    public function test_one_domain_per_plan_and_only_its_first_year(): void
    {
        $this->plan('shared-plus');
        $first = $this->domain('one.in');
        $this->domain('two.in');
        $in = $this->register('in');
        $this->assertSame(['one.in' => 0.0, 'two.in' => $in], $this->amounts());

        $years = app(PricingService::class)->tldYears('in');
        $this->assertContains(2, $years);
        $this->post(route('cart.years', $first), ['years' => 2])->assertSessionHasNoErrors();
        $this->assertSame($in, $this->amounts()['one.in']);

        $this->plan('cloud-power'); // a second yearly plan brings its own
        $this->assertSame(['one.in' => $in, 'two.in' => 0.0], $this->amounts());
    }

    public function test_a_code_that_makes_the_plan_free_gives_no_free_domain(): void
    {
        $this->plan('shared-plus');
        $this->domain('newshop.in');
        $code = PromoCode::create(['code' => 'ALL', 'type' => 'percent', 'value' => 100, 'is_active' => true, 'applies_to' => ['shared']]);
        $this->post(route('cart.promo'), ['code' => 'ALL'])->assertSessionHasNoErrors();
        $this->assertSame($this->register('in'), $this->amounts()['newshop.in']);
        $this->assertEquals($this->register('in'), app(Cart::class)->summary('INR')['total']);

        $code->update(['value' => 10]);
        $this->assertSame(0.0, $this->amounts()['newshop.in']);
        $plan = app(PricingService::class)->quote('shared-plus', 'annually', 'INR')['price'];
        $this->assertEquals(round($plan * 0.9, 2), app(Cart::class)->summary('INR')['total']);
    }

    public function test_com_plans_bring_a_free_com_and_nothing_else(): void
    {
        foreach (['unlimited-apex', 'shared-pro', 'cloud-advanced', 'cloud-ultra'] as $slug) {
            session()->forget('cart.items');
            $plan = $this->plan($slug);
            $this->get(route('cart.index'))->assertSee('Please add your free .com domain')->assertSee('data-free-tlds="com"', false);
            $this->domain('newshop.com');
            $this->domain('newshop.in');
            $this->assertSame(['newshop.com' => 0.0, 'newshop.in' => $this->register('in')], $this->amounts(), $slug);

            $this->post(route('cart.cycle', $plan), ['cycle' => 'monthly']);
            $this->assertSame($this->register('com'), $this->amounts()['newshop.com'], $slug);
            $this->get(route('cart.index'))->assertSee('Free .com domain only with the yearly plan');
        }
    }

    public function test_plan_cards_promise_the_free_domain_only_for_12_months(): void
    {
        foreach (['hosting.cloud' => ['in', 'com'], 'hosting.unlimited' => ['com'], 'hosting.shared' => ['in', 'com']] as $route => $endings) {
            $page = $this->get(route($route))->assertOk()->assertDontSee('with a free .');
            foreach ($endings as $ending) {
                $page->assertSee("\"annually\":\"Free .{$ending} domain for the first year\"", false)
                    ->assertSee("\"monthly\":\"Free .{$ending} domain only with the yearly plan\"", false);
            }
        }
        foreach (HostingPlan::all() as $plan) {
            $this->assertDoesNotMatchRegularExpression('/free \.\w+/i', $plan->tagline.' '.implode(' ', $plan->features ?? []), $plan->slug);
        }
    }

    public function test_wordpress_plans_never_bring_a_free_domain(): void
    {
        HostingPlan::where('group', 'wordpress')->update(['free_domain' => '.in']); // even when someone fills it in
        PricingService::flush();
        foreach (['wp-business', 'wp-pro'] as $slug) {
            session()->forget('cart.items');
            $this->plan($slug);
            $this->domain('newshop.in');
            $this->assertSame(['newshop.in' => $this->register('in')], $this->amounts(), $slug);
            $this->get(route('cart.index'))->assertDontSee('Please add your free')->assertDontSee('Free .in domain');
        }
        // The only free domain named on the page is that of Cloud hosting, in the menu and its own card.
        $this->get(route('hosting.wordpress'))->assertOk()->assertDontSee('Free domain')->assertDontSee('Free .in')->assertDontSee('free .in domain');
    }

    public function test_the_client_may_skip_it_and_staff_give_it_later_once(): void
    {
        $user = User::factory()->billedIn('27')->create();
        $this->withPlanInCart($user);
        $this->get(route('checkout'))->assertOk()->assertSee('Your free .in domain is not added yet');
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains('myshop.in')])->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $service = Service::sole();
        $free = app(FreeDomains::class);
        $this->assertNull($free->openFor($user, 'in')); // not paid yet
        $this->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);
        $this->assertTrue($invoice->fresh()->isPaid());
        $this->assertSame($service->id, $free->openFor($user, 'in')?->id);
        $this->assertNull($free->openFor($user, 'com'));

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('admin.services.show', $service))->assertOk()->assertSee('.in, not used yet');
        $order = fn (string $name) => $this->post(route('admin.orders.store'), ['user_id' => $user->id, 'payment' => 'invoice', 'send_email' => '0', 'run_automation' => '0',
            'domains' => [['action' => 'register', 'name' => $name, 'years' => 1, 'override' => '0']]])->assertSessionHasNoErrors();
        $order('later.in');
        $this->assertSame('later.in', $free->usedBy($service)->name);
        $this->get(route('admin.services.show', $service))->assertOk()->assertSee('later.in');

        $order('again.in')->assertSessionHas('status', fn ($s) => str_contains($s, 'no paid yearly plan with an unused free .in domain'));
        $this->assertSame(1, InvoiceItem::where('meta->free_service', $service->id)->count());

        Domain::where('name', 'later.in')->sole()->update(['status' => 'cancelled']); // never bought: the plan has it back
        $this->assertNull($free->usedBy($service));
    }
}
