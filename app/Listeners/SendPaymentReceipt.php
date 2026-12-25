<?php

namespace App\Listeners;

use App\Events\InvoicePaid;
use App\Mail\PaymentReceipt;
use App\Support\WhmcsSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Emails the client a payment receipt for every paid invoice (owner 2026-12-25). A combined payment sends one receipt per
 * invoice in it, never one for itself. Invoices WHMCS still bills are left to WHMCS.
 */
class SendPaymentReceipt implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 1;

    public function handle(InvoicePaid $event): void
    {
        $invoice = $event->invoice->fresh(['items', 'payments', 'user']);
        if (! $invoice?->user?->email || ! $invoice->isPaid() || $invoice->type !== 'tax' || (float) $invoice->total <= 0
            || ($invoice->legacy_whmcs_invoice_id && ! WhmcsSync::closed())) {
            return;
        }
        Mail::to($invoice->user->email)->send(new PaymentReceipt($invoice));
    }
}
