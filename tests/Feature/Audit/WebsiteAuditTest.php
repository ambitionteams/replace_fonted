<?php

namespace Tests\Feature\Audit;

use App\Models\Service;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Cart\Cart;
use App\Services\Pricing\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebsiteAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_vps_upgrade_options_cross_locations(): void
    {
        $this->seed(\Database\Seeders\PricingSeeder::class);
        $p = app(PricingService::class);
        $usa = collect($p->plans('vps'))->first(fn ($x) => ($x['specs']['location'] ?? '') === 'USA');
        $s = Service::forceCreate(['user_id' => User::factory()->create()->id, 'recurring_amount' => 100, 'group' => 'vps', 'plan_slug' => $usa['slug'],
            'cycle' => 'monthly', 'currency' => 'INR', 'status' => 'active', 'next_due_at' => now()->addDays(20)]);
        $loc = collect(app(BillingService::class)->upgradeOptions($s))->keys()->map(fn ($k) => $p->plan($k)['specs']['location'])->countBy()->all();
        $this->assertSame(['USA'], array_keys($loc));
    }
}
