<?php

namespace App\Services\Registrars;

use App\Models\Domain;
use App\Models\User;

/**
 * One registrar API. Implementations live in Drivers/. Every method throws RegistrarException on failure.
 * Drivers that also host DNS implement ManagesDns.
 */
interface RegistrarDriver
{
    /** @return array{ok: bool, message: string} */
    public function testConnection(): array;

    /** @param list<string> $nameservers */
    public function register(Domain $domain, int $years, array $nameservers, User $contact): void;

    public function transfer(Domain $domain, string $eppCode, int $years, User $contact): void;

    public function renew(Domain $domain, int $years): void;

    /** @param list<string> $nameservers */
    public function setNameservers(Domain $domain, array $nameservers): void;

    public function setLock(Domain $domain, bool $locked): void;

    public function eppCode(Domain $domain): string;

    /** @return array{expires_at?: ?\Carbon\CarbonInterface, locked?: ?bool, nameservers?: ?list<string>} */
    public function info(Domain $domain): array;
}
