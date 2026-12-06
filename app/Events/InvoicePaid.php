<?php

namespace App\Events;

use App\Models\Invoice;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired once, after an invoice is paid and its services/domains are marked active.
 * Hook point for provisioning (cPanel/WHM, VPS, registrar) and receipt emails.
 */
class InvoicePaid
{
    use Dispatchable, SerializesModels;

    public function __construct(public Invoice $invoice) {}
}
