<?php

namespace App\Services\Dns;

/** Runs a shell script on a DNS server (SSH in production, a fake in tests). */
interface RemoteShell
{
    /**
     * @return array{0: int, 1: string} [exit status, output]
     *
     * @throws DnsException when the server cannot be reached or the login fails
     */
    public function run(string $script, int $timeout = 60): array;
}
