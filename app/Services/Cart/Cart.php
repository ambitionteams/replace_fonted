<?php

namespace App\Services\Cart;

use App\Models\PromoCode;
use App\Models\Service;
use App\Models\User;
use App\Services\Pricing\PricingService;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Session cart. Stores only WHAT was chosen (slug, cycle, domain, years);
 * prices are always recalculated from PricingService in the current currency,
 * so the client can never tamper with an amount. Checkout turns it into an order (BillingService::placeOrder).
 */
class Cart
{
    private const KEY = 'cart.items';

    private const PROMO = 'cart.promo';

    public function __construct(private readonly Session $session, private readonly PricingService $pricing) {}

    public function addPlan(string $slug, string $cycle, int $qty = 1): string
    {
        return $this->push(['type' => 'plan', 'slug' => $slug, 'cycle' => $cycle] + ($qty > 1 ? ['qty' => min(self::MAX_SEATS, $qty)] : []));
    }

    /** Most mailboxes / users one email line can order. */
    public const MAX_SEATS = 300;

    /** Number of mailboxes / users on an email line (email and workspace plans are priced per seat). */
    public function setQuantity(string $id, int $qty): bool
    {
        $items = $this->raw();
        $item = $items[$id] ?? null;
        $plan = $item && $item['type'] === 'plan' ? $this->pricing->plan($item['slug']) : null;
        if (! $plan || ! in_array($plan['group'], Service::SEAT_GROUPS, true) || $qty < 1 || $qty > self::MAX_SEATS) {
            return false;
        }
        $items[$id]['qty'] = $qty;
        $this->session->put(self::KEY, $items);

        return true;
    }

    /** $epp (transfers only) is stored encrypted; sessions live in the database. */
    public function addDomain(string $domain, string $tld, string $action, int $years, ?string $epp = null): string
    {
        foreach ($this->raw() as $id => $item) {
            if ($item['type'] === 'domain' && $item['domain'] === $domain) {
                $this->remove($id); // one line per domain
            }
        }

        return $this->push(array_filter([
            'type' => 'domain', 'domain' => $domain, 'tld' => $tld, 'action' => $action, 'years' => $years,
            'epp' => $epp !== null ? Crypt::encryptString($epp) : null,
        ], fn ($v) => $v !== null));
    }

    /** Change a plan line's billing period. Returns false when the line or cycle is not valid. */
    public function setCycle(string $id, string $cycle): bool
    {
        $items = $this->raw();
        $item = $items[$id] ?? null;
        if (! $item || $item['type'] !== 'plan' || ! in_array($cycle, $this->pricing->cycles($item['slug']), true)) {
            return false;
        }
        $items[$id]['cycle'] = $cycle;
        $this->session->put(self::KEY, $items);

        return true;
    }

    /** Change a domain registration line's term. Returns false when the line is not a registration or the term is not offered. */
    public function setYears(string $id, int $years): bool
    {
        $items = $this->raw();
        $item = $items[$id] ?? null;
        if (! $item || $item['type'] !== 'domain' || $item['action'] !== 'register' || ! in_array($years, $this->pricing->tldYears($item['tld']), true)) {
            return false;
        }
        $items[$id]['years'] = $years;
        $this->session->put(self::KEY, $items);

        return true;
    }

    public function applyPromo(PromoCode $promo): void
    {
        $this->session->put(self::PROMO, $promo->code);
    }

    public function removePromo(): void
    {
        $this->session->forget(self::PROMO);
    }

    public function promo(): ?PromoCode
    {
        $code = $this->session->get(self::PROMO);

        return $code ? PromoCode::findByCode($code) : null;
    }

    /**
     * Lines plus the money summary the cart and checkout show: subtotal, savings against list price, promo discount.
     *
     * @return array{lines: array, subtotal: float, savings: float, promo: ?PromoCode, discount: float, promo_error: ?string, total: float, needs_server: bool}
     */
    public function summary(?string $currency = null, ?User $user = null): array
    {
        $currency ??= $this->pricing->currency();
        $lines = $this->lines($currency);
        $subtotal = round(array_sum(array_column($lines, 'amount')), 2);
        $savings = round(array_sum(array_map(fn ($l) => max(0, ($l['list'] ?? 0) - ($l['price'] ?? 0)), $lines)), 2);
        $promo = $this->promo();
        $result = $promo && $lines ? app(Promotions::class)->evaluate($promo, $lines, $currency, $user) : null;
        $discount = $result['discount'] ?? 0.0;

        return [
            'lines' => $lines,
            'subtotal' => $subtotal,
            'savings' => round($savings + $discount, 2),
            'promo' => $promo,
            'discount' => $discount,
            'promo_error' => $result['error'] ?? null,
            'total' => round($subtotal - $discount, 2),
            'needs_server' => $this->needsServer($lines, $user),
        ];
    }

    /**
     * A management plan (group vps-managed: cPanel & WHM + our server team) is not a server: it runs on a VPS.
     * True when the cart holds one but no VPS, and the client has no VPS with us yet. Checkout is blocked until then.
     */
    public function needsServer(array $lines, ?User $user = null): bool
    {
        $groups = array_column(array_filter($lines, fn ($l) => $l['type'] === 'plan'), 'group');
        if (! in_array('vps-managed', $groups, true) || array_intersect(Service::VPS_GROUPS, $groups)) {
            return false;
        }

        return ! ($user && $user->services()->whereIn('group', Service::VPS_GROUPS)->whereNotIn('status', ['cancelled', 'terminated'])->exists());
    }

    public function remove(string $id): void
    {
        $items = $this->raw();
        unset($items[$id]);
        $this->session->put(self::KEY, $items);
    }

    /** Decrypted EPP code for a transfer line (checkout / registrar job only). */
    public function eppCode(string $id): ?string
    {
        $epp = $this->raw()[$id]['epp'] ?? null;

        return $epp ? Crypt::decryptString($epp) : null;
    }

    public function count(): int
    {
        return count($this->raw());
    }

    public function clear(): void
    {
        $this->session->forget([self::KEY, self::PROMO]);
    }

    /**
     * Priced lines in $currency (default: the visitor's active currency). Lines whose product vanished are dropped.
     * The free domain of a yearly plan is already taken off (FreeDomains).
     * Each line carries its choice ('type', 'slug'/'cycle' or 'domain'/'tld'/'action'/'years'), never the EPP code.
     */
    public function lines(?string $currency = null): array
    {
        return app(FreeDomains::class)->apply($this->priceItems($this->raw(), $currency), $this->promo());
    }

    /**
     * Prices raw choices (line id => [type, slug, cycle] or [type, domain, tld, action, years]) exactly as the cart does.
     * Used by the cart and by staff orders (AdminOrderController), so both bill the same PricingService amounts.
     */
    public function priceItems(array $items, ?string $currency = null): array
    {
        $lines = [];
        foreach ($items as $id => $item) {
            $choice = array_diff_key($item, ['epp' => true]);
            if ($item['type'] === 'plan') {
                $plan = $this->pricing->plan($item['slug']);
                $quote = $this->pricing->quote($item['slug'], $item['cycle'], $currency);
                if (! $plan || ! $quote) {
                    continue;
                }
                // Email plans are priced per mailbox / user: every amount is multiplied by the number of seats.
                $seats = in_array($plan['group'], Service::SEAT_GROUPS, true);
                $qty = $seats ? max(1, min(self::MAX_SEATS, (int) ($item['qty'] ?? 1))) : 1;
                $lines[] = ['qty' => $qty] + $choice + [
                    'id' => $id,
                    'group' => $plan['group'],
                    'seats' => $seats,
                    'title' => $this->pricing->group($plan['group'])['name'].' — '.$plan['name'],
                    'detail' => $quote['cycle_label'].($seats ? ', '.$qty.' '.Str::plural($plan['group'] === 'workspace' ? 'user' : 'mailbox', $qty) : ''),
                    'amount' => round($quote['price'] * $qty + $quote['setup'], 2),
                    'price' => round($quote['price'] * $qty, 2),
                    'list' => round(($quote['list'] ?? $quote['price']) * $qty, 2),
                    'setup' => (float) $quote['setup'],
                    'months' => $quote['months'],
                    'renewal' => round($quote['renewal'] * $qty, 2),
                ];
            } else {
                if ($item['action'] === 'register') {
                    // Only the terms the extension offers (admin may have changed them since it was added).
                    $item['years'] = $choice['years'] = $this->pricing->tldTerm($item['tld'], (int) ($item['years'] ?? 0));
                }
                $first = $this->pricing->tldPrice($item['tld'], $item['action'], $currency);
                $renew = $this->pricing->tldPrice($item['tld'], 'renew', $currency);
                if ($first === null) {
                    continue;
                }
                // Owner 2026-12-15: every year of a new registration / transfer costs the first-year price (2 years = 2 x 1 year).
                $amount = $first * max(1, (int) $item['years']);
                $lines[] = $choice + [
                    'id' => $id,
                    'title' => $item['domain'],
                    'detail' => ($item['action'] === 'transfer' ? 'Transfer, EPP code received, adds ' : 'Register for ')
                        .$item['years'].' '.Str::plural('year', $item['years']),
                    'amount' => round($amount, 2),
                    'renewal' => $renew,
                ];
            }
        }

        return $lines;
    }

    public function subtotal(?string $currency = null): float
    {
        return round(array_sum(array_column($this->lines($currency), 'amount')), 2);
    }

    private function raw(): array
    {
        // Ordered from the sales team, never here (owner 2027-01-01): also gone from a cart filled before.
        return array_filter($this->session->get(self::KEY, []), fn (array $item) => ($item['type'] ?? null) !== 'plan' || ! $this->soldByTeam($item['slug']));
    }

    /** Windows RDP and Residential VPS: order and payment go through WhatsApp, staff place the order. */
    public function soldByTeam(string $slug): bool
    {
        return in_array($this->pricing->plan($slug)['group'] ?? null, Service::HAND_BUILT_GROUPS, true);
    }

    private function push(array $item): string
    {
        $id = (string) Str::ulid();
        $items = $this->raw();
        $items[$id] = $item;
        $this->session->put(self::KEY, $items);

        return $id;
    }
}
