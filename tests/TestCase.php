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
    }
}
