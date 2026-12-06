<?php

namespace Tests\Feature;

use App\Services\Pricing\PricingService;
use Database\Seeders\PricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Visual overhaul: honesty guards, plan resources, cycle savings and the interactive art. */
class OverhaulTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PricingSeeder::class);
    }

    public function test_no_placeholder_reviews_or_invented_rating_are_shown(): void
    {
        config(['ambition.reviews.rating.score' => null, 'ambition.reviews.items' => []]);

        $this->get('/')->assertOk()
            ->assertDontSee('Sample review')
            ->assertDontSee('/5 on ', false)
            ->assertDontSee('What our customers say');
    }

    public function test_rating_badge_and_reviews_render_when_real_data_is_configured(): void
    {
        config([
            'ambition.reviews.rating' => ['source' => 'Google', 'score' => '4.8', 'count' => '312', 'url' => 'https://g.page/r/example'],
            'ambition.reviews.items' => [['quote' => 'Moved our store in a day.', 'name' => 'A. Customer', 'role' => 'Store owner', 'source' => 'Google']],
        ]);

        $this->get('/')->assertOk()
            ->assertSee('4.8</strong>/5 on Google', false)
            ->assertSee('312 reviews')
            ->assertSee('Moved our store in a day.');
    }

    public function test_plan_cards_carry_a_full_server_specs_drawer_from_the_catalogue(): void
    {
        $this->get('/hosting/wordpress')->assertOk()
            ->assertSee('data-specs-sync', false)
            ->assertSee('See full server specs')
            ->assertSee('PHP workers')
            ->assertSee('Imunify360');
    }

    public function test_cycle_toggle_shows_savings_derived_from_prices(): void
    {
        // Live prices: hosting yearly = 12 x monthly (no badge); Business Email yearly is 40% off the first year.
        $this->assertArrayNotHasKey('annually', app(PricingService::class)->cycleSavings('shared'));
        $savings = app(PricingService::class)->cycleSavings('email');

        $this->assertArrayHasKey('annually', $savings);
        $this->get('/email')->assertSee('save up to '.$savings['annually'].'%');
    }

    public function test_free_domain_offer_points_at_a_plan_that_includes_one(): void
    {
        $pricing = app(PricingService::class);
        $slug = $pricing->cheapestPlanWithFreeDomain('shared');

        $this->assertNotNull($slug);
        $this->assertNotEmpty($pricing->plan($slug)['free_domain']);
        $this->get('/')->assertSee('free '.$pricing->plan($slug)['free_domain'].' domain on '.$pricing->plan($slug)['name']);
    }

    public function test_interactive_art_renders_on_its_pages(): void
    {
        $this->get('/')->assertOk()->assertSee('data-speed-model', false)->assertSee('data-ticker=', false)->assertSee('data-tabs', false);
        $this->get('/hosting/wordpress')->assertOk()->assertSee('LiteSpeed Cache')->assertSee('data-purge', false);
        $this->get('/hosting/vps')->assertOk()->assertSee('4K random read');
        $this->get('/domains')->assertOk()->assertSee('data-ticker=', false);
    }
}
