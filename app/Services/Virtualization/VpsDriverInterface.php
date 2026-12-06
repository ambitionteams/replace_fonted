<?php

namespace App\Services\Virtualization;

/**
 * One virtualization panel (Virtualizor, Proxmox VE, SolusVM). $vmId is the panel's own id for the machine as stored
 * on services.vm_id. Every method throws VirtualizationException when the panel refuses or can't be reached.
 */
interface VpsDriverInterface
{
    public const FEATURES = ['reinstall', 'password', 'console', 'graceful_stop'];

    /** Checks the API answers with these credentials. */
    public function testConnection(): void;

    public function status(string $vmId): VpsStatus;

    public function start(string $vmId): void;

    /** Graceful shutdown (ACPI). */
    public function stop(string $vmId): void;

    /** Graceful reboot. */
    public function reboot(string $vmId): void;

    /** Hard power off, like pulling the plug. */
    public function powerOff(string $vmId): void;

    /**
     * Wipes the disk and installs $template (the node's template / OS id).
     *
     * @param  list<string>  $sshKeys  OpenSSH public keys for root, where the panel can install them
     */
    public function reinstall(string $vmId, string $template, string $rootPassword, array $sshKeys = []): void;

    public function resetPassword(string $vmId, string $rootPassword): void;

    public function console(string $vmId): VncConsole;

    /** Whether this panel can do one of FEATURES; the client page hides what it can't. */
    public function supports(string $feature): bool;
}
