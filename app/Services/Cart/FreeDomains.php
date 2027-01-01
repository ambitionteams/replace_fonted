<?php

namespace App\Services\Cart;

use App\Models\Domain;
use App\Models\InvoiceItem;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\Service;
use App\Models\User;
use App\Services\Pricing\PricingService;

/**
 * The free domain of a yearly hosting plan (owner 2027-01-01). The only place that makes a domain free; cart, checkout and staff
 * orders all ask it, on lines priced by PricingService. Nothing about it is stored in the cart or taken from the request.
 *  - the plan is web hosting but not WordPress, names an ending (`hosting_plans.free_domain`) and is bought for 12 months in the same order;
 *  - one new registration per plan, with exactly that ending (.in is not .co.in), never a transfer or a renewal;
 *  - only the first year is free: more years are charged, and it renews at the normal price;
 *  - a plan that a promo code makes free gives no free domain.
 * A client who skips it can ask the sales team later: staff order it with price 0, and openFor() ties it to the plan, once.
 */
class FreeDomains
{
    /** Web hosting that never brings a free domain, whatever the plan says (owner 2027-01-01). */
    private const NEVER = ['wordpress'];

    public function __construct(private readonly PricingService $pricing) {}

    /** The ending a plan gives free when it is paid for $cycle, without the dot, or null. */
    public function ending(?string $slug, ?string $cycle): ?string
    {
        $plan = $slug ? $this->pricing->plan($slug) : null;
        if (! $plan || $cycle !== 'annually' || ! Service::groupNeedsDomain($plan['group']) || in_array($plan['group'], self::NEVER, true)) {
            return null;
        }

        return ltrim((string) ($plan['free_domain'] ?? ''), '.') ?: null;
    }

    /**
     * Plan lines get `free_domain` (ending) and `free_domain_name` (the name that uses it, or null); the domain lines that are free
     * get `free_with` (plan line id), `free_amount` and a lower `amount`.
     */
    public function apply(array $lines, ?PromoCode $promo = null): array
    {
        $taken = [];
        foreach ($lines as $p => $plan) {
            $ending = $plan['type'] === 'plan' ? $this->ending($plan['slug'], $plan['cycle']) : null;
            if ($ending === null || $this->freeByPromo($plan, $promo)) {
                continue;
            }
            $lines[$p]['free_domain'] = $ending;
            $lines[$p]['free_domain_name'] = null;
            foreach ($lines as $d => $line) {
                if ($line['type'] !== 'domain' || $line['action'] !== 'register' || $line['tld'] !== $ending || isset($taken[$d])) {
                    continue;
                }
                $taken[$d] = true;
                $year = round($line['amount'] / max(1, (int) $line['years']), 2);
                $lines[$p]['free_domain_name'] = $line['domain'];
                $lines[$d] = ['amount' => round($line['amount'] - $year, 2), 'free_with' => $plan['id'], 'free_amount' => $year,
                    'detail' => $line['detail'].', first year free with '.$this->pricing->plan($plan['slug'])['name']] + $line;
                break;
            }
        }

        return $lines;
    }

    /** A code that takes the whole price of the plan: nothing is paid for it, so it brings no free domain. */
    private function freeByPromo(array $plan, ?PromoCode $promo): bool
    {
        if (! $promo || ($promo->applies_to && ! in_array($plan['group'], $promo->applies_to, true))) {
            return false;
        }

        return $promo->type === 'percent' ? $promo->value >= 100 : $promo->value >= $plan['amount'];
    }

    /** The domain that used the free domain of $service, or null. A cancelled domain gives it back. */
    public function usedBy(Service $service): ?Domain
    {
        return Domain::whereIn('id', InvoiceItem::where('kind', 'new_domain')->where('meta->free_service', $service->id)->select('domain_id'))
            ->where('status', '!=', 'cancelled')->first();
    }

    /** The free domain a service includes and when it is still open: null for plans without one and for WHMCS services (not known here). */
    public function includedIn(Service $service): ?string
    {
        return $service->legacy_whmcs_service_id ? null : $this->ending($service->plan_slug, $service->cycle);
    }

    /**
     * A paid yearly service of $client that has not used its free .$tld yet, for staff who order it later.
     *
     * @param  list<int>  $except  services already used in the same order
     */
    public function openFor(User $client, string $tld, array $except = []): ?Service
    {
        return $client->services()->whereIn('status', ['active', 'pending'])->whereNotIn('id', $except)
            ->whereIn('order_id', Order::whereIn('status', ['paid', 'active'])->select('id'))->oldest('id')->get()
            ->first(fn (Service $s) => $this->includedIn($s) === $tld && ! $this->usedBy($s));
    }
}
