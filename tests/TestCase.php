<?php

namespace Tests;

use App\Services\Domains\Lookup\WhoisLookup;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        set_time_limit(0); // some admin actions limit their own request; here that would stop the whole test run

        // Feature tests render full pages; they must not depend on a prior `npm run build` (CI has none).
        $this->withoutVite();

        // Serialize cached values like the file/database/redis stores do in production, so an object that can't
        // come back out of the cache (cache.serializable_classes = false) fails here too.
        config(['cache.stores.array.serialize' => true]);
        app('cache')->forgetDriver('array');

        // No live DNS lookups in tests: nameserver checks see an unknown state unless a test binds its own answer.
        $this->app->instance(\App\Services\Dns\NsLookup::class, new class extends \App\Services\Dns\NsLookup
        {
            public array $answer = [];

            public function nameservers(string $domain): array
            {
                return $this->answer;
            }
        });
        $this->whoisAnswers([]);
    }

    /** What the registries' WHOIS says in tests (.io, .co, .me ...): name => reply text. Names not listed get no answer. */
    protected function whoisAnswers(array $replies): void
    {
        $this->app->instance(WhoisLookup::class, new class($replies) extends WhoisLookup
        {
            public function __construct(private readonly array $replies) {}

            public function available(array $domains): array
            {
                return array_map(fn ($d) => self::parse($d, $this->replies[$d] ?? ''), $domains);
            }
        });
    }

    /** Another person in the same test is another browser: without this, AuthenticateSession sees a changed password and signs them out. */
    public function be(\Illuminate\Contracts\Auth\Authenticatable $user, $guard = null)
    {
        $this->app['session']->forget('password_hash_web');

        return parent::be($user, $guard);
    }

    /** The live nameserver lookup answers with the domain's expected nameservers (the client zone editor is open). */
    protected function nameserversAreOurs(\App\Models\Domain $domain): void
    {
        app(\App\Services\Dns\NsLookup::class)->answer = collect($domain->expectedNameservers())->map(fn ($n) => strtolower(rtrim($n, '.')))->sort()->values()->all();
    }

    /** The primary domains the checkout asks for: one per hosting / email plan in the session cart. @return array<string, string> */
    protected function planDomains(string $first = 'myshop.in'): array
    {
        $ids = collect(session('cart.items', []))->filter(fn ($i) => ($i['type'] ?? null) === 'plan')->keys();

        return $ids->mapWithKeys(fn ($id, $n) => [(string) $id => $n ? "site{$n}-".$first : $first])->all();
    }
}
