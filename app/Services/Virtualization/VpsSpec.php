<?php

namespace App\Services\Virtualization;

/**
 * What to build for a new VPS (or the new size for a resize). $package is the panel's own plan id / name / template
 * for this node's driver (hosting_plans.server_package); the sizes come from the plan's resources and are used by
 * panels that have no plans of their own (Proxmox) or to override them. $rootPassword is never stored.
 */
final class VpsSpec
{
    /**
     * @param  list<string>  $sshKeys
     */
    public function __construct(
        public readonly string $hostname,
        public readonly string $package,
        public readonly string $template = '',
        public readonly string $rootPassword = '',
        public readonly array $sshKeys = [],
        public readonly ?int $cores = null,
        public readonly ?int $ramMb = null,
        public readonly ?int $diskGb = null,
        public readonly ?int $bandwidthGb = null,
        public readonly string $email = '',
        public readonly string $clientName = '',
        public readonly string $clientRef = '',
    ) {}
}
