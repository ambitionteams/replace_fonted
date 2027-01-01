<?php

namespace App\Services\Pricing;

use App\Enums\BillingCycle;
use App\Models\Currency;
use App\Models\DomainTld;
use App\Models\HostingPlan;
use App\Models\Service;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Compiles the pricing catalogue into ONE normalised array shape,
 * whether it comes from the database (live) or config/ambition_pricing.php (seed + fallback).
 *
 * Shape:
 *  source     'database' | 'config'
 *  default    'INR'
 *  currencies [CODE => [code,name,symbol,locale,decimals,exchange_rate,tax_label]]
 *  groups     [key => [name, per, default_cycle, path]]
 *  plans      [slug => [slug,group,name,tagline,specs,features,resources,free_domain,featured,default_cycle,sort,
 *                       prices => [cycle => [CODE => [price,renewal,list,setup]]]]]   (cycle TOTALS)
 *  tlds       [tld  => [tld,category,featured,promo,min_years,max_years,sort,
 *                       prices => [CODE => [register,renew,transfer,restore]]]]     (per year)
 *
 * Every active currency is guaranteed to exist in every price map: missing ones
 * are converted from the default currency with currencies.exchange_rate.
 */
class CatalogCompiler
{
    public function compile(): array
    {
        $catalog = $this->fromDatabase() ?? $this->fromConfig();

        // Currencies first: 12 months in USD is then exactly 12 x the monthly USD price shown.
        return $this->fillStandardCycles($this->fillMissingCurrencies($catalog));
    }

    /** Hosting and VPS plans are sold for 1, 3, 6 and 12 months (owner 2026-12-25). */
    public const STANDARD_CYCLES = ['monthly', 'quarterly', 'semiannually', 'annually'];

    public static function sellsStandardCycles(?string $group): bool
    {
        return in_array($group, [...Service::HOSTING_GROUPS, ...Service::VPS_GROUPS, 'vps-managed'], true);
    }

    /** The terms a group is sold for when it has a monthly price (Business Email: ResellerClub sells 1 and 12 months). Null = its own price rows. */
    public static function fixedTerms(?string $group): ?array
    {
        if (in_array($group, Service::HAND_BUILT_GROUPS, true)) {
            return ['monthly']; // Windows RDP and Residential VPS: month by month only (owner 2027-01-01)
        }

        return self::sellsStandardCycles($group) ? self::STANDARD_CYCLES : ($group === 'email' ? ['monthly', 'annually'] : null);
    }

    /**
     * No plan has a discount for paying longer (owner 2026-12-26): every term costs the monthly price x its months, in the
     * purchase and in the renewal, and nothing shows a crossed-out price. Price rows of longer terms and list prices still in
     * the database are ignored. A plan without a monthly price (Google Workspace, sold per year) keeps its own rows.
     */
    private function fillStandardCycles(array $catalog): array
    {
        foreach ($catalog['plans'] as $slug => $plan) {
            $monthly = $plan['prices']['monthly'] ?? null;
            $terms = $monthly ? self::fixedTerms($plan['group']) : null;
            if ($terms) {
                $plan['prices'] = [];
                foreach ($terms as $cycle) {
                    $months = BillingCycle::from($cycle)->months();
                    $plan['prices'][$cycle] = array_map(fn (array $row) => [
                        'price' => round($row['price'] * $months, 2),
                        'renewal' => round($row['renewal'] * $months, 2),
                        'list' => null,
                        'setup' => $row['setup'],
                    ], $monthly);
                }
            }
            $catalog['plans'][$slug]['prices'] = array_map(
                fn (array $rows) => array_map(fn (array $row) => ['list' => null] + $row, $rows), $plan['prices'],
            );
        }

        return $catalog;
    }
    public function fromDatabase(): ?array
    {
        try {
            if (! Schema::hasTable('currencies') || ! Schema::hasTable('hosting_plans')) {
                return null;
            }

            $currencies = Currency::query()->where('is_active', true)->orderBy('sort_order')->get();
            if ($currencies->isEmpty()) {
                return null;
            }

            $plans = HostingPlan::query()->with('prices')->where('is_active', true)
                ->orderBy('group')->orderBy('sort_order')->get();
            $tlds = DomainTld::query()->with('prices')->where('is_active', true)->orderBy('sort_order')->get();
        } catch (Throwable) {
            return null; // DB unreachable -> config fallback keeps the site rendering
        }

        $default = $currencies->firstWhere('is_default', true)?->code ?? $currencies->first()->code;

        $catalog = [
            'source' => 'database',
            'default' => $default,
            'currencies' => $currencies->mapWithKeys(fn (Currency $c) => [$c->code => [
                'code' => $c->code,
                'name' => $c->name,
                'symbol' => $c->symbol,
                'locale' => $c->locale,
                'decimals' => $c->decimals,
                'exchange_rate' => $c->exchange_rate,
                'tax_label' => $c->tax_label,
            ]])->all(),
            'groups' => config('ambition_pricing.groups'),
            'plans' => [],
            'tlds' => [],
        ];

        foreach ($plans as $plan) {
            $prices = [];
            foreach ($plan->prices as $p) {
                $prices[$p->billing_cycle->value][$p->currency_code] = [
                    'price' => $p->price,
                    'renewal' => $p->renewal_price,
                    'list' => $p->list_price,
                    'setup' => $p->setup_fee,
                ];
            }

            $catalog['plans'][$plan->slug] = [
                'slug' => $plan->slug,
                'group' => $plan->group,
                'name' => $plan->name,
                'tagline' => $plan->tagline,
                'specs' => $plan->specs ?? [],
                'features' => $plan->features ?? [],
                'resources' => $plan->resources ?? [],
                'free_domain' => filled($plan->free_domain) ? '.'.ltrim((string) $plan->free_domain, '.') : null,
                'featured' => $plan->is_featured,
                'default_cycle' => $plan->default_cycle,
                'sort' => $plan->sort_order,
                'prices' => $this->sortCycles($prices),
            ];
        }

        foreach ($tlds as $tld) {
            $catalog['tlds'][$tld->tld] = [
                'tld' => $tld->tld,
                'category' => $tld->category,
                'featured' => $tld->is_featured,
                'promo' => $tld->is_promo,
                'min_years' => $tld->min_years,
                'max_years' => $tld->max_years,
                'years' => $tld->saleYears(),
                'sort' => $tld->sort_order,
                'prices' => $tld->prices->mapWithKeys(fn ($p) => [$p->currency_code => [
                    'register' => $p->register,
                    'renew' => $p->renew,
                    'transfer' => $p->transfer,
                    'restore' => $p->restore,
                ]])->all(),
            ];
        }

        return $catalog;
    }

    /** Normalises config/ambition_pricing.php. Also used by PricingSeeder, so both paths agree. */
    public function fromConfig(): array
    {
        $config = config('ambition_pricing');

        $catalog = [
            'source' => 'config',
            'default' => $config['default_currency'],
            'currencies' => [],
            'groups' => $config['groups'],
            'plans' => [],
            'tlds' => [],
        ];

        foreach ($config['currencies'] as $code => $c) {
            $catalog['currencies'][$code] = [
                'code' => $code,
                'name' => $c['name'],
                'symbol' => $c['symbol'],
                'locale' => $c['locale'],
                'decimals' => $c['decimals'],
                'exchange_rate' => (float) $c['exchange_rate'],
                'tax_label' => $c['tax_label'],
                'is_default' => (bool) ($c['is_default'] ?? false),
                'sort_order' => $c['sort_order'] ?? 0,
            ];
        }

        foreach ($config['plans'] as $group => $plans) {
            $per = $config['groups'][$group]['per'] ?? 'month';

            foreach (array_values($plans) as $i => $plan) {
                $prices = [];
                foreach ($plan['rates'] as $cycle => $byCurrency) {
                    $units = BillingCycle::from($cycle)->units($per);
                    foreach ($byCurrency as $code => [$intro, $renew]) {
                        $list = $plan['list'][$code] ?? null;
                        $prices[$cycle][$code] = [
                            'price' => round($intro * $units, 2),
                            'renewal' => round($renew * $units, 2),
                            // A "was" price only when it is above the price (the 1-month term has none).
                            'list' => $list === null || $list <= $intro ? null : round($list * $units, 2),
                            'setup' => 0.0,
                        ];
                    }
                }

                $catalog['plans'][$plan['slug']] = [
                    'slug' => $plan['slug'],
                    'group' => $group,
                    'name' => $plan['name'],
                    'tagline' => $plan['tagline'] ?? null,
                    'specs' => $plan['specs'] ?? [],
                    'features' => $plan['features'] ?? [],
                    'resources' => $plan['resources'] ?? [],
                    'free_domain' => $plan['free_domain'] ?? null,
                    'featured' => (bool) ($plan['featured'] ?? false),
                    'default_cycle' => $plan['default_cycle'] ?? ($config['groups'][$group]['default_cycle'] ?? null),
                    'sort' => $i + 1,
                    'prices' => $this->sortCycles($prices),
                ];
            }
        }

        $i = 0;
        foreach ($config['tlds'] as $tld => $t) {
            $catalog['tlds'][$tld] = [
                'tld' => $tld,
                'category' => $t['category'],
                'featured' => (bool) $t['featured'],
                'promo' => (bool) $t['promo'],
                'min_years' => $t['min_years'] ?? 1,
                'max_years' => $t['max_years'] ?? 10,
                'years' => \App\Models\DomainTld::yearsFrom($t['years'] ?? null, $t['min_years'] ?? 1, $t['max_years'] ?? 10),
                'sort' => ++$i,
                'prices' => array_map(fn ($p) => [
                    'register' => (float) $p[0],
                    'renew' => (float) $p[1],
                    'transfer' => (float) $p[2],
                    'restore' => isset($p[3]) ? (float) $p[3] : null,
                ], $t['prices']),
            ];
        }

        return $catalog;
    }

    private function fillMissingCurrencies(array $catalog): array
    {
        $default = $catalog['default'];

        foreach ($catalog['plans'] as $slug => $plan) {
            foreach ($plan['prices'] as $cycle => $byCurrency) {
                foreach ($catalog['currencies'] as $code => $currency) {
                    if (! isset($byCurrency[$code]) && isset($byCurrency[$default])) {
                        $catalog['plans'][$slug]['prices'][$cycle][$code] = array_map(
                            fn ($v) => $v === null ? null : $this->convert($v, $currency),
                            $byCurrency[$default],
                        );
                    }
                }
            }
        }

        foreach ($catalog['tlds'] as $tld => $data) {
            foreach ($catalog['currencies'] as $code => $currency) {
                if (! isset($data['prices'][$code]) && isset($data['prices'][$default])) {
                    $catalog['tlds'][$tld]['prices'][$code] = array_map(
                        fn ($v) => $v === null ? null : $this->convert($v, $currency),
                        $data['prices'][$default],
                    );
                }
            }
        }

        return $catalog;
    }

    private function convert(float $amount, array $currency): float
    {
        return round($amount * $currency['exchange_rate'], max(2, $currency['decimals']));
    }

    private function sortCycles(array $prices): array
    {
        uksort($prices, fn ($a, $b) => BillingCycle::from($a)->months() <=> BillingCycle::from($b)->months());

        return $prices;
    }
}
