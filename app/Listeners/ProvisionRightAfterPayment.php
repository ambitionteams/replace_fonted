<?php

namespace App\Listeners;

use App\Events\InvoicePaid;
use App\Models\Invoice;
use App\Models\Service;
use App\Services\Provisioning\Provisioner;
use Illuminate\Contracts\Foundation\Application;
use Throwable;

/**
 * Creates the hosting account in the same request that took the payment, as soon as the page has been sent, instead of
 * waiting for the queue cron (owner 2026-12-25). Only cPanel / DirectAdmin plans. The queued ProvisionPaidInvoice stays as the
 * second try: Provisioner::create() holds a lock per service and does nothing when the account already exists.
 */
class ProvisionRightAfterPayment
{
    public function __construct(private readonly Application $app, private readonly Provisioner $provisioner) {}

    public function handle(InvoicePaid $event): void
    {
        if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
            return; // a command or queue worker: the queued listener does it
        }
        $invoiceId = $event->invoice->id;
        $done = false;
        $this->app->terminating(function () use ($invoiceId, &$done) {
            if ($done) {
                return;
            }
            $done = true;
            try {
                $this->provision($invoiceId);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    private function provision(int $invoiceId): void
    {
        $invoice = Invoice::with('items')->find($invoiceId);
        if ($invoice?->status !== 'paid') {
            return;
        }
        foreach ($invoice->items->where('kind', 'new_service') as $item) {
            $service = $item->service_id ? Service::find($item->service_id) : null;
            if ($service?->status !== 'pending' || $service->provisioning_error || ! in_array($this->provisioner->automation($service)['module'] ?? null, ['cpanel', 'directadmin'], true)) {
                continue;
            }
            ignore_user_abort(true);
            if (! $this->app->runningInConsole()) {
                @set_time_limit(150); // for this one request; in a test run it would stop the whole run
            }
            $this->provisioner->create($service);
        }
    }
}
