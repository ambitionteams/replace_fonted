<?php

namespace App\Services\Email;

use RuntimeException;

/** A ResellerClub call that failed. The message is for staff only, never for the client. */
class EmailProviderException extends RuntimeException
{
    /** True when the provider refused because the reseller balance is too low. */
    public function lowFunds(): bool
    {
        return (bool) preg_match('/insufficient|not enough|low balance|fund|balance/i', $this->getMessage());
    }
}
