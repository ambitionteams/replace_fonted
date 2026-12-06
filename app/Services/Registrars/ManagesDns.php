<?php

namespace App\Services\Registrars;

use App\Models\Domain;
use Illuminate\Support\Collection;

/** Registrars that also serve DNS for the domain (records are pushed as a full set). */
interface ManagesDns
{
    /** @param Collection<int, \App\Models\DnsRecord> $records */
    public function setDnsRecords(Domain $domain, Collection $records): void;
}
