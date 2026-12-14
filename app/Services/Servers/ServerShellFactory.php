<?php

namespace App\Services\Servers;

use App\Models\Service;

/** Swapped in tests for a fake shell. */
class ServerShellFactory
{
    public function make(Service $service, ?string $password = null): ServerShell
    {
        return new SshServerShell($service, $password);
    }
}
