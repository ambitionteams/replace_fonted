<?php

namespace App\Services\Provisioning;

use App\Models\Service;

/**
 * One control panel API. Implementations: Drivers\CpanelDriver (WHM API 1), Drivers\DirectAdminDriver.
 * Every method throws ProvisioningException on failure; callers record the error on the service.
 */
interface ServerDriver
{
    /** @return array{ok: bool, message: string} */
    public function testConnection(): array;

    public function createAccount(Service $service, string $package, string $username, string $password, string $email): void;

    public function suspend(Service $service, string $reason): void;

    public function unsuspend(Service $service): void;

    public function terminate(Service $service): void;

    public function changePackage(Service $service, string $package): void;

    /** New password for the hosting account (cPanel / DirectAdmin user). */
    public function changePassword(Service $service, string $password): void;

    /** @return list<string> hosting package names on the panel (WHM listpkgs, DirectAdmin CMD_API_PACKAGES_USER), sorted. */
    public function listPackages(): array;

    /**
     * Accounts on the panel itself (not only ours): suspended is null when the panel does not report it.
     *
     * @return array{total: int, active: int|null, suspended: int|null}
     */
    public function accountStats(): array;

    /**
     * Whether these accounts are really suspended on the panel. An account the panel does not have is left out; null = the
     * panel did not say. Read only.
     *
     * @param  list<string>  $usernames
     * @return array<string, bool|null> lowercase username => suspended
     */
    public function suspensions(array $usernames): array;

    /** The panel's default nameservers (what new accounts are told to use). @return list<string> */
    public function nameservers(): array;

    /** The account that holds $domain on this panel (main, addon or alias), or null. Answers within seconds or throws. */
    public function domainOwner(string $domain): ?string;

    public const SSO_TARGETS = ['panel', 'webmail'];

    /** One-time URL that logs the client straight into their control panel ("panel") or webmail ("webmail"). */
    public function ssoUrl(Service $service, string $target = 'panel'): string;
}
