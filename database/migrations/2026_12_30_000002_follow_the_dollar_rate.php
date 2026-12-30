<?php

use App\Models\DomainTld;
use App\Models\DomainTldPrice;
use App\Models\HostingPlan;
use App\Models\HostingPlanPrice;
use App\Services\Pricing\PricingService;
use Illuminate\Database\Migrations\Migration;

/**
 * These extensions and the WordPress plans had their own typed dollar price, above the rupee price (owner 2026-12-30: use the rate).
 * Without a USD row the price is converted from INR with the exchange rate, like everything else. What a client already pays stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        DomainTldPrice::where('currency_code', 'USD')
            ->whereIn('domain_tld_id', DomainTld::whereIn('tld', ['org.in', 'firm.in', 'dev', 'app', 'cloud'])->pluck('id'))->delete();
        HostingPlanPrice::where('currency_code', 'USD')
            ->whereIn('hosting_plan_id', HostingPlan::whereIn('slug', ['wp-starter', 'wp-business', 'wp-pro'])->pluck('id'))->delete();
        PricingService::flush();
    }

    public function down(): void {}
};
