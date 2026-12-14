<?php

namespace App\Services\Servers;

use RuntimeException;

/** $problem: unreachable (no answer on the SSH port), login (password refused), hostkey (the server's key changed). */
class ServerShellException extends RuntimeException
{
    public function __construct(public readonly string $problem, string $message)
    {
        parent::__construct($message);
    }
}
