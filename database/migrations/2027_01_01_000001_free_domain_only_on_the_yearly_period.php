<?php

use App\Services\Pricing\PricingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner 2027-01-01: a plan card showed "free .in domain" on every billing period, but it comes with 12 months only. The card now
 * says it by itself from `free_domain` (components/product/free-domain), so the fixed words leave the tagline and the feature list.
 * WordPress plans bring no free domain at all.
 * Texts that staff changed are left alone, apart from a feature line that only names the free domain.
 */
return new class extends Migration
{
    private const TAGLINES = [
        'unlimited-apex' => ['Unlimited websites, plus a free .com on yearly plans.', 'Unlimited websites on one account.'],
        'shared-plus' => ['Ten websites and a free .in domain on yearly plans.', 'Ten websites for a growing business.'],
        'shared-pro' => ['Twenty-five websites and a free .com domain on yearly plans.', 'Twenty-five websites with more storage.'],
        'cloud-power' => ['One busy website on cloud resources, with a free .in domain.', 'One busy website on cloud resources.'],
        'cloud-advanced' => ['Two websites and a free .com domain.', 'Two busy websites on cloud resources.'],
    ];

    public function up(): void
    {
        foreach (self::TAGLINES as $slug => [$old, $new]) {
            DB::table('hosting_plans')->where('slug', $slug)->where('tagline', $old)->update(['tagline' => $new]);
        }
        foreach (DB::table('hosting_plans')->whereNotNull('free_domain')->get(['id', 'features']) as $plan) {
            $features = json_decode((string) $plan->features, true);
            if (! is_array($features)) {
                continue;
            }
            $kept = array_values(array_filter($features, fn ($f) => ! preg_match('/^free \.[a-z.]+ domain( on yearly plans| for 1 year)?$/i', trim((string) $f))));
            if (count($kept) !== count($features)) {
                DB::table('hosting_plans')->where('id', $plan->id)->update(['features' => json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            }
        }
        DB::table('hosting_plans')->where('group', 'wordpress')->update(['free_domain' => null]);
        PricingService::flush();
    }

    public function down(): void
    {
        // Wording only: nothing to take back.
    }
};
