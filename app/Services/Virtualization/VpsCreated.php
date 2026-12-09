<?php

namespace App\Services\Virtualization;

/** A machine a panel just created: its id (stored as services.vm_id) and the primary IP when the panel assigned one. */
final class VpsCreated
{
    public function __construct(
        public readonly string $vmId,
        public readonly ?string $ipAddress = null,
    ) {}
}
