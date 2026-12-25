<?php

namespace App\Services\Domains;

use App\Models\Domain;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Services\Provisioning\Provisioner;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Checks the primary domain of a hosting order (owner 2026-12-25): a control panel account needs a real main domain, never a
 * subdomain or an IP address, and one that is not on our hosting yet. It need not be registered: clients also build a site first and
 * buy the name later (owner 2026-12-25). Used by checkout and by staff orders.
 */
class PrimaryDomain
{
    /** Second-level endings such as co.in, com.au: with a two-letter country code they belong to the ending, not to the name. */
    private const SECOND_LEVEL = ['co', 'com', 'net', 'org', 'gov', 'edu', 'ac', 'or', 'ne', 'go', 'gen', 'firm', 'ind', 'res', 'nic', 'mil', 'info', 'ltd', 'plc', 'me', 'sch', 'web', 'id', 'asn', 'gob', 'nom', 'biz'];

    /** Endings sold like a TLD under a normal domain. */
    private const SHARED_ENDINGS = ['in.net', 'co.com', 'uk.com', 'us.com', 'eu.com', 'de.com', 'uk.net', 'gb.net', 'org.uk', 'me.uk'];

    public function __construct(private readonly DomainAvailability $availability, private readonly Provisioner $provisioner) {}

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
     * formError() plus: not on hosting with us already (our records, then the servers themselves, which also know addon domains and
     * aliases) and not registered in another client's account. A server that does not answer never blocks the order.
     */
    public function error(string $name, User $client): ?string
    {
        if ($error = $this->formError($name)) {
            return $error;
        }
        $hosted = Service::where('domain', $name)->whereIn('group', Service::HOSTING_GROUPS)->where(fn ($q) => $q
            ->whereIn('status', ['active', 'suspended'])
            ->orWhere(fn ($p) => $p->where('status', 'pending')->whereIn('order_id', fn ($o) => $o->select('id')->from('orders')->whereIn('status', ['paid', 'active']))))->exists();
        if ($hosted || $this->onAServer($name)) {
            return "{$name} is already added in our hosting. Please contact our support team, or use a different main domain name.";
        }
        if (Domain::where('name', $name)->where('status', 'active')->where('user_id', '!=', $client->id)->exists()) {
            return "{$name} is in another account with us. Please contact our support team, or use a different main domain name.";
        }

        return null;
    }

    /** True when a cPanel / DirectAdmin server holds the domain in any account, as main domain, addon or alias. */
    private function onAServer(string $name): bool
    {
        $until = microtime(true) + 12; // slow or dead servers must not hold the checkout
        foreach (Server::where('is_active', true)->get() as $server) {
            if (microtime(true) > $until) {
                break;
            }
            try {
                if ($this->provisioner->driver($server)->domainOwner($name) !== null) {
                    return true;
                }
            } catch (Throwable $e) {
                Log::info('Domain check skipped a server.', ['server' => $server->id, 'error' => $e->getMessage()]);
            }
        }

        return false;
    }
}
