<?php

namespace App\Services\Domains;

use App\Models\Domain;
use App\Models\Service;
use App\Models\User;

/**
 * Checks the primary domain of a hosting order (owner 2026-12-25): a control panel account needs a real main domain, never a
 * subdomain, an IP address or a name nobody owns. Used by checkout and by staff orders.
 */
class PrimaryDomain
{
    /** Second-level endings such as co.in, com.au: with a two-letter country code they belong to the ending, not to the name. */
    private const SECOND_LEVEL = ['co', 'com', 'net', 'org', 'gov', 'edu', 'ac', 'or', 'ne', 'go', 'gen', 'firm', 'ind', 'res', 'nic', 'mil', 'info', 'ltd', 'plc', 'me', 'sch', 'web', 'id', 'asn', 'gob', 'nom', 'biz'];

    /** Endings sold like a TLD under a normal domain. */
    private const SHARED_ENDINGS = ['in.net', 'co.com', 'uk.com', 'us.com', 'eu.com', 'de.com', 'uk.net', 'gb.net', 'org.uk', 'me.uk'];

    public function __construct(private readonly DomainAvailability $availability) {}

    /** The domain a client can register for $name: blog.shop.co.in gives shop.co.in. Null when $name is only an ending or not a domain. */
    public function registrable(string $name): ?string
    {
        $parts = explode('.', $name);
        $count = count($parts);
        if ($count < 2 || ! preg_match('/^(?:[a-z]{2,63}|xn--[a-z0-9-]+)$/', $parts[$count - 1])) {
            return null;
        }
        $lastTwo = $parts[$count - 2].'.'.$parts[$count - 1];
        $sold = $this->availability->split($name)[1] ?? null;
        $ending = max($sold ? substr_count($sold, '.') + 1 : 1,
            in_array($lastTwo, self::SHARED_ENDINGS, true) || (strlen($parts[$count - 1]) === 2 && in_array($parts[$count - 2], self::SECOND_LEVEL, true)) ? 2 : 1);

        return $count > $ending ? implode('.', array_slice($parts, -($ending + 1))) : null;
    }

    /** What is wrong with $name (already normalised) as a primary domain, or null. */
    public function formError(string $name): ?string
    {
        $main = $this->registrable($name);
        if ($main === null) {
            return 'Enter a full domain like yourbusiness.in.';
        }
        if ($main !== $name) {
            return "{$name} is a subdomain. Hosting needs a main domain: use {$main}, and add the subdomain later in your control panel.";
        }
        $own = array_filter([parse_url((string) config('app.url'), PHP_URL_HOST), config('ambition.domain')]);
        if (in_array($name, array_map(fn ($h) => preg_replace('/^www\./', '', strtolower((string) $h)), $own), true)) {
            return "{$name} is our own domain. Enter your domain.";
        }

        return null;
    }

    /**
     * formError() plus: not on another hosting account with us, not on another client's account, and registered by someone
     * unless it is in the same order ($ordered). An answer the registry does not give never blocks the order.
     *
     * @param  list<string>  $ordered  domains bought or transferred in the same order
     */
    public function error(string $name, User $client, array $ordered = []): ?string
    {
        if ($error = $this->formError($name)) {
            return $error;
        }
        $hosted = Service::where('domain', $name)->whereIn('group', Service::HOSTING_GROUPS)->where(fn ($q) => $q
            ->whereIn('status', ['active', 'suspended'])
            ->orWhere(fn ($p) => $p->where('status', 'pending')->whereIn('order_id', fn ($o) => $o->select('id')->from('orders')->whereIn('status', ['paid', 'active']))))->exists();
        if ($hosted) {
            return "{$name} already has a hosting plan with us. Use another domain, or upgrade the plan it is on.";
        }
        if (in_array($name, $ordered, true)) {
            return null;
        }
        $held = Domain::where('name', $name)->whereIn('status', ['active', 'pending'])->first(['id', 'user_id', 'status']);
        if ($held && $held->status === 'active' && $held->user_id !== $client->id) {
            return "{$name} is on another account with us. Use a domain you own.";
        }
        if (! $held && $this->availability->check($name)['status'] === DomainAvailability::STATUS_AVAILABLE) {
            return "{$name} is not registered yet. Check the spelling, or add the domain to your order first.";
        }

        return null;
    }
}
