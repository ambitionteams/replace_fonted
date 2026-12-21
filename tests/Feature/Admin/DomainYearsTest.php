<?php

namespace Tests\Feature\Admin;

use App\Models\DomainTld;
use App\Models\User;
use App\Services\Cart\Cart;
use App\Services\Pricing\PricingService;
use Tests\Feature\Billing\BillingTestCase;

/** Years sold per extension (owner 2026-12-21): price shown per year, the cart buys only the ticked terms. */
class DomainYearsTest extends BillingTestCase
{
    public function test_admin_ticks_terms_and_the_cart_buys_the_shortest_one(): void
    {
        $com = DomainTld::where('tld', 'com')->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.pricing.domains'))->assertOk()->assertSee('Years sold');

        // Nothing ticked: refused, nothing changes.
        $this->post(route('admin.pricing.tlds'), ['tlds' => [$com->id => ['is_active' => '1', 'years_shown' => '1']]])
            ->assertSessionHasErrors("tlds.{$com->id}.years");

        $this->post(route('admin.pricing.tlds'), ['tlds' => [$com->id => ['is_active' => '1', 'is_featured' => '1', 'years_shown' => '1', 'years' => ['5', '2', '3']]]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $com->refresh();
        $this->assertSame([2, 3, 5], $com->sale_years);
        $this->assertSame(2, $com->min_years);

        $pricing = app(PricingService::class);
        $this->assertSame([2, 3, 5], $pricing->tldYears('com'));
        $this->assertSame(3, $pricing->tldTerm('com', 3));
        $this->assertSame(5, $pricing->tldTerm('com', 4));
        $this->assertSame(2, $pricing->tldTerm('com'));
        $perYear = $pricing->tldPrice('com', 'register', 'INR');

        // The client adds it without a term: 2 years at 2 x the yearly price.
        $client = User::factory()->create();
        $this->actingAs($client)->post(route('cart.add'), ['type' => 'domain', 'domain' => 'mybrand.com'])->assertRedirect(route('cart.index'));
        $line = app(Cart::class)->lines('INR')[0];
        $this->assertSame(2, $line['years']);
        $this->assertEquals(round($perYear * 2, 2), $line['amount']);

        $this->get(route('cart.index'))->assertOk()->assertSee('Register for')->assertSee('5 years');

        // Switch to 5 years; a term not offered is refused.
        $this->post(route('cart.years', $line['id']), ['years' => 5])->assertRedirect(route('cart.index'));
        $this->assertSame(5, app(Cart::class)->lines('INR')[0]['years']);
        $this->post(route('cart.years', $line['id']), ['years' => 1])->assertSessionHasErrors('years');
        $this->assertSame(5, app(Cart::class)->lines('INR')[0]['years']);

        // A posted 1 year is lifted to the shortest term offered.
        $this->post(route('cart.add'), ['type' => 'domain', 'domain' => 'other.com', 'years' => 1]);
        $this->assertSame(2, collect(app(Cart::class)->lines('INR'))->firstWhere('domain', 'other.com')['years']);
    }

    public function test_an_older_save_without_terms_keeps_them(): void
    {
        $com = DomainTld::where('tld', 'com')->firstOrFail();
        $com->update(['sale_years' => [1, 2]]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.pricing.tlds'), ['tlds' => [$com->id => ['is_active' => '1']]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([1, 2], $com->fresh()->sale_years);
    }
}
