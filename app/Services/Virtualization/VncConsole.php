<?php

namespace App\Services\Virtualization;

/**
 * A console session. With $url the browser opens an HTML5 (noVNC) console directly; otherwise the client gets the
 * VNC host, port and one-time password for a desktop VNC viewer.
 */
final class VncConsole
{
    public function __construct(
        public readonly ?string $url = null,
        public readonly ?string $host = null,
        public readonly ?int $port = null,
        public readonly ?string $password = null,
    ) {}
}
