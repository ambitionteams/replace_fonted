<?php

namespace App\Services\Cart;

use App\Services\Pricing\PricingService;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

/**
 * Session cart. Stores only WHAT was chosen (slug, cycle, domain, years);
 * prices are always recalculated from PricingService in the current currency,
 * so the client can never tamper with an amount. Phase 4 adds checkout + orders.
 */
class Cart
{
    private const KEY = 'cart.items';

    public function __construct(private readonly Session $session, private readonly PricingService $pricing) {}

    public function addPlan(string $slug, string $cycle): string
    {
        return $this->push(['type' => 'plan', 'slug' => $slug, 'cycle' => $cycle]);
    }

    public function addDomain(string $domain, string $tld, string $action, int $years): string
    {
        foreach ($this->raw() as $id => $item) {
            if ($item['type'] === 'domain' && $item['domain'] === $domain) {
                $this->remove($id); // one line per domain
            }
        }

        return $this->push(['type' => 'domain', 'domain' => $domain, 'tld' => $tld, 'action' => $action, 'years' => $years]);
    }

    public function remove(string $id): void
    {
        $items = $this->raw();
        unset($items[$id]);
        $this->session->put(self::KEY, $items);
    }

    public function count(): int
    {
        return count($this->raw());
    }

    /** Priced lines in the current currency. Lines whose product vanished are dropped. */
    public function lines(): array
    {
        $lines = [];
        foreach ($this->raw() as $id => $item) {
            if ($item['type'] === 'plan') {
                $plan = $this->pricing->plan($item['slug']);
                $quote = $this->pricing->quote($item['slug'], $item['cycle']);
                if (! $plan || ! $quote) {
                    continue;
                }
                $lines[] = [
                    'id' => $id,
                    'title' => $this->pricing->group($plan['group'])['name'].' — '.$plan['name'],
                    'detail' => $quote['cycle_label'],
                    'amount' => $quote['price'] + $quote['setup'],
                    'renewal' => $quote['renewal'],
                ];
            } else {
                $first = $this->pricing->tldPrice($item['tld'], $item['action']);
                $renew = $this->pricing->tldPrice($item['tld'], 'renew');
                if ($first === null) {
                    continue;
                }
                // Transfer price includes one year; extra years are charged at the renewal rate.
                $amount = $first + max(0, $item['years'] - 1) * $renew;
                $lines[] = [
                    'id' => $id,
                    'title' => $item['domain'],
                    'detail' => ucfirst($item['action']).' · '.$item['years'].' '.Str::plural('year', $item['years']),
                    'amount' => round($amount, 2),
                    'renewal' => $renew,
                ];
            }
        }

        return $lines;
    }

    public function subtotal(): float
    {
        return round(array_sum(array_column($this->lines(), 'amount')), 2);
    }

    private function raw(): array
    {
        return $this->session->get(self::KEY, []);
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
