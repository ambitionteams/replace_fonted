<?php

namespace App\Services\Virtualization;

/**
 * One virtualization panel (Virtualizor, Proxmox VE, SolusVM). $vmId is the panel's own id for the machine as stored
 * on services.vm_id. Every method throws VirtualizationException when the panel refuses or can't be reached.
 */
interface VpsDriverInterface
{
    public const FEATURES = ['reinstall', 'password', 'console', 'graceful_stop', 'resize'];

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

    /**
     * Builds a new machine for a paid order (Provisioner::create through VpsManager::provision). Returns the panel id
     * of the new VM and its primary IP when known. Must not return before the panel has accepted the job.
     */
    public function create(VpsSpec $spec): VpsCreated;

    /** Suspends for non-payment or abuse: the VM stops and the client cannot start it from the panel. */
    public function suspend(string $vmId): void;

    public function unsuspend(string $vmId): void;

    /** Deletes the machine and its disks. */
    public function terminate(string $vmId): void;

    /** Moves the VM to a new plan / size (upgrade or downgrade at renewal). Only when supports('resize'). */
    public function resize(string $vmId, VpsSpec $spec): void;
}
