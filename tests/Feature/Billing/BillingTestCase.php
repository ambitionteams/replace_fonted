<?php

namespace Tests\Feature\Billing;

use App\Models\User;
use Database\Seeders\PricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Shared setup: seeded prices, our GSTIN in Maharashtra (27), test-mode payments, no real HTTP. */
abstract class BillingTestCase extends TestCase
{
    use RefreshDatabase;

    protected const SELLER_GSTIN = '27AAPFU0939F1ZV';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PricingSeeder::class);
        config([
            'ambition.gstin' => self::SELLER_GSTIN,
            'billing.seller_state' => '27',
            'billing.payments.test_mode' => true,
            'services.razorpay' => ['key_id' => null, 'key_secret' => null, 'webhook_secret' => null],
            'services.stripe' => ['secret' => null, 'webhook_secret' => null],
        ]);
        Http::preventStrayRequests();
    }

    /** Puts a plan in the cart as $user and returns them, logged in. */
    protected function withPlanInCart(User $user, string $slug = 'shared-business', string $cycle = 'annually'): User
    {
        $this->actingAs($user)->post(route('cart.add'), ['type' => 'plan', 'slug' => $slug, 'cycle' => $cycle])->assertRedirect(route('cart.index'));

        return $user;
    }
}
