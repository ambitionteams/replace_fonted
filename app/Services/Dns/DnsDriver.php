<?php

namespace App\Services\Dns;

/**
 * A DNS hosting backend. Records are plain arrays:
 * ['type', 'name' (relative: '@', 'www'), 'content', 'ttl', 'priority' (MX/SRV), 'proxied', 'remote_id'].
 * Our database is the source of truth: push() reconciles the provider with the given records.
 * Methods throw DnsException with a message staff can act on.
 */
interface DnsDriver
{
    /** @return array{ok: bool, message: string} */
    public function test(): array;

    /** Creates (or finds) the zone; 'existed' = it was there before (default true). @return array{id: string, nameservers: string[], existed?: bool} */
    public function createZone(string $zone): array;

    public function deleteZone(string $zoneId, string $zone): void;

    /** @return array<int, array> records at the provider (SOA and apex NS left out) */
    public function records(string $zoneId, string $zone): array;

    /**
     * Makes the provider match $records exactly (create, update, delete).
     * @param  array<int, array>  $records
     * @return array<int, ?string> remote id per input index (null when the provider has no per-record ids)
     */
    public function push(string $zoneId, string $zone, array $records): array;

    public function supportsProxy(): bool;
}
