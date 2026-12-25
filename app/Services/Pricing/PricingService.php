<?php

namespace App\Services\Pricing;

use App\Enums\BillingCycle;
use Illuminate\Support\Facades\Cache;
use NumberFormatter;

/**
 * THE single read-path for every price on the site (plans, renewals, TLDs, currencies).
 * Blade uses it through <x-price>, <x-tld-price>, <x-currency-switcher>; controllers inject it.
 *
 * Registered as a singleton. ResolveCurrency middleware calls setCurrency() per request.
 */
class PricingService
{
    public const CACHE_KEY = 'ambition.pricing.catalog.v2';

    private ?array $catalog = null;

    private ?string $current = null;

    public function __construct(private readonly CatalogCompiler $compiler) {}

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        if (app()->resolved(self::class)) {
            app(self::class)->catalog = null;
        }
    }

    public function catalog(): array
    {
        return $this->catalog ??= Cache::remember(
            self::CACHE_KEY,
            (int) config('ambition_pricing.cache_ttl', 3600),
            fn () => $this->compiler->compile(),
        );
    }

    /* ---------------------------------------------------------------- currencies */

    public function currencies(): array
    {
        return $this->catalog()['currencies'];
    }

    public function defaultCurrency(): string
    {
        return $this->catalog()['default'];
    }

    public function isCurrency(?string $code): bool
    {
        return $code !== null && isset($this->currencies()[strtoupper($code)]);
    }

    public function setCurrency(?string $code): void
    {
        $this->current = $this->isCurrency($code) ? strtoupper($code) : null;
    }

    public function currency(): string
    {
        return $this->current ?? $this->defaultCurrency();
    }

    public function currencyMeta(?string $code = null): array
    {
        return $this->currencies()[$code ?? $this->currency()];
    }

    /* ---------------------------------------------------------------- plans */

    public function groups(): array
    {
        return $this->catalog()['groups'];
    }

    public function group(string $key): ?array
    {
        return $this->groups()[$key] ?? null;
    }

    /** Plans of a group, ordered for display. */
    public function plans(string $group): array
    {
        $plans = array_filter($this->catalog()['plans'], fn ($p) => $p['group'] === $group);
        uasort($plans, fn ($a, $b) => $a['sort'] <=> $b['sort']);

        return array_values($plans);
    }

    /** Public URL of a product group's page (route + optional #anchor from config). */
    public function groupUrl(string $group): ?string
    {
        $meta = $this->group($group);
        if (! $meta || empty($meta['route']) || ! \Illuminate\Support\Facades\Route::has($meta['route'])) {
            return null;
        }

        return route($meta['route']).(empty($meta['anchor']) ? '' : '#'.$meta['anchor']);
    }

    /** Lowest and highest per-unit price in a group (current currency), for JSON-LD AggregateOffer. */
    public function priceRange(string $group, ?string $currency = null): ?array
    {
        $values = [];
        foreach ($this->plans($group) as $plan) {
            foreach ($this->cycles($plan['slug']) as $cycle) {
                $v = $this->quote($plan['slug'], $cycle, $currency)['per_unit'] ?? null;
                if ($v !== null) {
                    $values[] = $v;
                }
            }
        }

        return $values ? ['low' => min($values), 'high' => max($values)] : null;
    }

    /**
     * Biggest discount (vs list price) any plan in a group gets on each billing cycle, for the
     * "-76%" badges on the cycle toggle. Cycles with no discount are left out.
     *
     * @return array<string, int>
     */
    public function cycleSavings(string $group): array
    {
        $out = [];
        foreach ($this->plans($group) as $plan) {
            foreach ($this->cycles($plan['slug']) as $cycle) {
                $pct = $this->quote($plan['slug'], $cycle, $this->defaultCurrency())['savings_percent'] ?? 0;
                if ($pct > 0) {
                    $out[$cycle] = max($out[$cycle] ?? 0, $pct);
                }
            }
        }

        return $out;
    }

    /** Cheapest plan in a group that includes a free domain (plan `free_domain`), for "free domain" offers. */
    public function cheapestPlanWithFreeDomain(string $group): ?string
    {
        $best = null;
        $bestPrice = INF;
        foreach ($this->plans($group) as $plan) {
            if (empty($plan['free_domain'])) {
                continue;
            }
            $price = $this->quote($plan['slug'], null, $this->defaultCurrency())['per_unit'] ?? INF;
            if ($price < $bestPrice) {
                [$best, $bestPrice] = [$plan['slug'], $price];
            }
        }

        return $best;
    }

    /** Slug of the plan with the lowest per-unit price (at its default cycle) in a group, for "from ₹X/mo". */
    public function cheapestPlan(string $group): ?string
    {
        $best = null;
        $bestPrice = INF;
        foreach ($this->plans($group) as $plan) {
            $price = $this->quote($plan['slug'], null, $this->defaultCurrency())['per_unit'] ?? INF;
            if ($price < $bestPrice) {
                [$best, $bestPrice] = [$plan['slug'], $price];
            }
        }

        return $best;
    }

    public function plan(string $slug): ?array
    {
        return $this->catalog()['plans'][$slug] ?? null;
    }

    /** @return string[] billing cycles offered for a plan, shortest first */
    public function cycles(string $slug): array
    {
        return array_keys($this->plan($slug)['prices'] ?? []);
    }

    /**
     * Per cycle of a plan: the price suffix for the whole period ("/mo", "/yr") and how it is billed ("billed yearly").
     * Cards use it so the 1 / 12 month toggle shows the bill for the chosen period.
     *
     * @return array{suffix: array<string,string>, billed: array<string,string>}
     */
    public function cycleTexts(string $slug): array
    {
        $out = ['suffix' => [], 'billed' => []];
        foreach ($this->cycles($slug) as $c) {
            $cycle = \App\Enums\BillingCycle::from($c);
            $out['suffix'][$c] = $cycle->suffix();
            $out['billed'][$c] = $cycle->billed();
        }

        return $out;
    }
    public function defaultCycle(string $slug): ?string
    {
        $plan = $this->plan($slug);
        if (! $plan) {
            return null;
        }
        $cycles = $this->cycles($slug);
        $preferred = $plan['default_cycle'] ?? $this->group($plan['group'])['default_cycle'] ?? null;

        return in_array($preferred, $cycles, true) ? $preferred : (end($cycles) ?: null);
    }

    /**
     * Full price breakdown for one plan + cycle + currency.
     * 'per_unit' values are per month (or per year for groups with per=year).
     */
    public function quote(string $slug, ?string $cycle = null, ?string $currency = null): ?array
    {
        $plan = $this->plan($slug);
        $cycle ??= $this->defaultCycle($slug);
        $currency ??= $this->currency();
        $row = $plan['prices'][$cycle][$currency] ?? null;

        if (! $row) {
            return null;
        }

        $meta = $this->currencyMeta($currency);
        $per = $this->group($plan['group'])['per'] ?? 'month';
        $units = BillingCycle::from($cycle)->units($per);
        $unit = fn (?float $v) => $v === null ? null : round($v / $units, $meta['decimals']);

        return [
            'plan' => $slug,
            'cycle' => $cycle,
            'cycle_label' => BillingCycle::from($cycle)->label(),
            'months' => BillingCycle::from($cycle)->months(),
            'currency' => $currency,
            'per' => $per,
            'price' => $row['price'],
            'renewal' => $row['renewal'],
            'list' => $row['list'],
            'setup' => $row['setup'],
            'per_unit' => $unit($row['price']),
            'renewal_per_unit' => $unit($row['renewal']),
            'list_per_unit' => $unit($row['list']),
            // The epsilon keeps an exact 20% from flooring to 19 through float error.
            'savings_percent' => $row['list'] ? (int) floor((1 - $row['price'] / $row['list']) * 100 + 1e-6) : 0,
        ];
    }

    /**
     * One figure in EVERY active currency, for client-side switching.
     * $field: any numeric key of quote(): per_unit, price, renewal, renewal_per_unit, list_per_unit, ...
     *
     * @return array<string, float|null>
     */
    public function amounts(string $slug, ?string $cycle = null, string $field = 'per_unit'): array
    {
        $out = [];
        foreach (array_keys($this->currencies()) as $code) {
            $out[$code] = $this->quote($slug, $cycle, $code)[$field] ?? null;
        }

        return $out;
    }

    /* ---------------------------------------------------------------- TLDs */

    public function tlds(?string $category = null, bool $featuredOnly = false): array
    {
        $tlds = array_filter($this->catalog()['tlds'], fn ($t) => ($category === null || $t['category'] === $category)
            && (! $featuredOnly || $t['featured']));
        uasort($tlds, fn ($a, $b) => $a['sort'] <=> $b['sort']);

        return array_values($tlds);
    }

    public function tld(string $tld): ?array
    {
        return $this->catalog()['tlds'][ltrim(strtolower($tld), '.')] ?? null;
    }

    /**
     * Years a new registration of $tld can be bought for, shortest first (admin ticks them per extension; the price
     * stays per year).
     *
     * @return list<int>
     */
    public function tldYears(string $tld): array
    {
        $t = $this->tld($tld);

        return $t['years'] ?? \App\Models\DomainTld::yearsFrom(null, (int) ($t['min_years'] ?? 1), (int) ($t['max_years'] ?? 10));
    }

    /** The term a registration is bought for: $years when offered, else the next longer offered term (else the longest). */
    public function tldTerm(string $tld, ?int $years = null): int
    {
        $offered = $this->tldYears($tld);
        foreach ($offered as $y) {
            if ($y >= (int) $years) {
                return $y;
            }
        }

        return end($offered);
    }

    /** @param  'register'|'renew'|'transfer'|'restore'  $action */
    public function tldPrice(string $tld, string $action = 'register', ?string $currency = null): ?float
    {
        return $this->tld($tld)['prices'][$currency ?? $this->currency()][$action] ?? null;
    }

    /** @return array<string, float|null> */
    public function tldAmounts(string $tld, string $action = 'register'): array
    {
        $out = [];
        foreach (array_keys($this->currencies()) as $code) {
            $out[$code] = $this->tldPrice($tld, $action, $code);
        }

        return $out;
    }

    /**
     * A fixed amount in the default currency (e.g. offer prices in config `domain_offers`) in every currency, converted
     * with currencies.exchange_rate like the catalogue's auto-convert. For [data-amounts] so the switcher can follow it.
     *
     * @return array<string, float>
     */
    public function convertedAmounts(float $amount): array
    {
        $currencies = $this->currencies();
        $base = (float) ($currencies[$this->defaultCurrency()]['exchange_rate'] ?? 1) ?: 1.0;
        $out = [];
        foreach ($currencies as $code => $meta) {
            $out[$code] = $code === $this->defaultCurrency()
                ? round($amount, 2)
                : round($amount / $base * (float) $meta['exchange_rate'], max(2, (int) $meta['decimals']));
        }

        return $out;
    }

    /* ---------------------------------------------------------------- formatting */

    /** $decimals overrides the currency's display precision (invoices always show 2 decimals). */
    public function format(?float $amount, ?string $currency = null, ?int $decimals = null): string
    {
        if ($amount === null) {
            return '';
        }
        $meta = $this->currencyMeta($currency ?? $this->currency());
        $meta['decimals'] = $decimals ?? $meta['decimals'];

        if (class_exists(NumberFormatter::class)) {
            $f = new NumberFormatter($meta['locale'], NumberFormatter::CURRENCY);
            $f->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $meta['decimals']);
            $f->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $meta['decimals']);
            $f->setSymbol(NumberFormatter::CURRENCY_SYMBOL, $meta['symbol']);
            $formatted = $f->formatCurrency($amount, $meta['code']);
            if ($formatted !== false) {
                return $formatted;
            }
        }

        return ($amount < 0 ? '-' : '').$meta['symbol'].number_format(abs($amount), $meta['decimals']);
    }

    /** Payload for window.AH.pricing (currency switcher JS). */
    public function clientConfig(): array
    {
        return [
            'current' => $this->currency(),
            'default' => $this->defaultCurrency(),
            'cookie' => config('ambition_pricing.currency_cookie'),
            'currencies' => array_map(fn ($c) => [
                'code' => $c['code'],
                'symbol' => $c['symbol'],
                'locale' => str_replace('_', '-', $c['locale']),
                'decimals' => $c['decimals'],
            ], $this->currencies()),
        ];
    }
}
