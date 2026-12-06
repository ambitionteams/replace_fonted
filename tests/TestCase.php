<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
    }
}
