<?php

namespace Tests\Feature\Billing;

use App\Models\Service;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Pricing\PricingService;

/** WHMCS rule: a renewal bills the service's own recurring amount (imported or staff-edited), not today's catalogue price. */
class RecurringAmountTest extends BillingTestCase
{
    private function service(float $recurring, ?string $pendingPlan = null): Service
    {
        $user = User::factory()->billedIn()->create();

        return Service::create([
            'user_id' => $user->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually',
            'domain' => 'myshop.in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => $recurring,
            'pending_plan_slug' => $pendingPlan, 'activated_at' => now()->subYear(), 'next_due_at' => now()->addDays(10),
        ]);
    }

    public function test_renewal_bills_the_stored_recurring_amount(): void
    {
        $invoice = app(BillingService::class)->renewService($this->service(1234.0));

        $this->assertEquals(1234.0, (float) $invoice->subtotal);
    }

    public function test_empty_recurring_amount_falls_back_to_the_catalogue(): void
    {
        $catalogue = app(PricingService::class)->quote('shared-plus', 'annually', 'INR')['renewal'];
        $invoice = app(BillingService::class)->renewService($this->service(0.0));

        $this->assertEquals($catalogue, (float) $invoice->subtotal);
    }

    public function test_a_downgrade_moves_to_the_smaller_plans_catalogue_price(): void
    {
        $smaller = app(PricingService::class)->quote('shared-starter', 'annually', 'INR')['renewal'];
        $invoice = app(BillingService::class)->renewService($this->service(9999.0, 'shared-starter'));

        $this->assertEquals($smaller, (float) $invoice->subtotal);
    }
}
