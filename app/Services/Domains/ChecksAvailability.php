<?php

namespace App\Services\Domains;

/**
 * A domain availability source for the public domain search (Admin > Settings > Domain search).
 * Registrar drivers that can answer it implement this too, so a saved registrar account can power the search.
 */
interface ChecksAvailability
{
    /**
     * @param  list<string>  $domains  normalised names, e.g. mybrand.in
     * @return array<string, bool|null> domain => true (available), false (registered) or null (no clear answer)
     *
     * May throw on a connection or credential error; the caller then falls back to RDAP when that is switched on.
     */
    public function checkAvailability(array $domains): array;
}
