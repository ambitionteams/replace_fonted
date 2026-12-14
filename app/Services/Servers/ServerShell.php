<?php

namespace App\Services\Servers;

/** Runs a shell script on a client's server over SSH with the login staff saved on the service (a fake in tests). */
interface ServerShell
{
    /**
     * @param  bool  $sudo  run through `sudo -n` when the saved user is not root (reboot, chpasswd)
     * @return array{0: int, 1: string, 2: bool} [exit status, output, timed out]
     *
     * @throws ServerShellException when the server cannot be reached or the login is refused
     */
    public function run(string $script, int $timeout = 30, bool $sudo = false): array;
}
