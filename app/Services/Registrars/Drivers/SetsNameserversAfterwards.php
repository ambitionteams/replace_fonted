<?php

namespace App\Services\Registrars\Drivers;

use App\Services\Registrars\NameserversNotSet;
use App\Services\Registrars\RegistrarException;
use Closure;

/** For registrars that take the nameservers only in a second call: the purchase stands even when that call fails. */
trait SetsNameserversAfterwards
{
    private function afterRegistration(Closure $setNameservers): void
    {
        try {
            $setNameservers();
        } catch (RegistrarException $e) {
            throw new NameserversNotSet($e->getMessage(), previous: $e);
        }
    }
}
