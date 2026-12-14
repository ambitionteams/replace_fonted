<?php

namespace App\Services\Dns;

use App\Models\DnsProvider;

/** Makes the shell for a root-login VPS provider. Tests bind a fake factory in the container. */
class SshShellFactory
{
    public function make(DnsProvider $provider): RemoteShell
    {
        return new SshShell($provider);
    }
}
