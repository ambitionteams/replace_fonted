<?php

namespace App\Listeners;

use App\Events\InvoicePaid;
use App\Models\Domain;
use App\Models\Service;
use App\Services\Provisioning\Provisioner;
use App\Services\Registrars\DomainOperations;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Runs the automation for a paid invoice, on the queue (php artisan queue:work), after the payment commits:
 * create hosting accounts, apply plan changes, unsuspend renewed services. Domains are bought by hand: register /
 * transfer / renew only queue the domain for staff (DomainOperations::activate()/renew() never call a registrar).
 * Each step records its own failure (services.provisioning_error / domains.sync_error) for staff to retry.
 */
class ProvisionPaidInvoice implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 1;

    /** Seconds: a VPS clone alone may take minutes (config virtualization.task_timeout). Shorter than the lock of Provisioner::create(). */
    public int $timeout = 900;

    public function __construct(private readonly Provisioner $provisioner, private readonly DomainOperations $domains) {}

    public function handle(InvoicePaid $event): void
    {
        foreach ($event->invoice->items()->get() as $item) {
            $meta = $item->meta ?? [];
            $service = $item->service_id ? Service::find($item->service_id) : null;
            $domain = $item->domain_id ? Domain::find($item->domain_id) : null;

            match ($item->kind) {
                'new_service' => $service && $this->provisioner->create($service),
                'upgrade_service' => $service && $this->changePlan($service),
                'renew_service' => $service && $this->renewed($service, $meta),
                'new_domain' => $domain && $this->domains->activate($domain, $meta['action'] ?? 'register', (int) ($meta['years'] ?? 1)),
                'renew_domain' => $domain && $this->domains->renew($domain, (int) ($meta['years'] ?? 1)),
                default => null,
            };
        }
    }

    private function renewed(Service $service, array $meta): void
    {
        if ($service->provider_order_id && \App\Services\Email\EmailProvisioner::handles($service->providerData('module'))) {
            app(\App\Services\Email\EmailProvisioner::class)->renew($service);
        }
        if (isset($meta['to_plan'])) {
            $this->changePlan($service);
        }
        // Only a suspension for non-payment lifts on payment; staff suspensions (abuse etc.) stay.
        if ($service->status === 'suspended' && ($service->suspension_reason === null || Provisioner::meansUnpaid($service->suspension_reason))) {
            $this->provisioner->unsuspend($service);
        }
    }

    /** The paid plan change on the server, or a task for the team when this service is looked after by hand. */
    private function changePlan(Service $service): void
    {
        if ($this->provisioner->changePackage($service, $service->plan_slug) && ! $this->provisioner->changesItself($service, $service->plan_slug)) {
            $service->forceFill(['provisioning_error' => now('Asia/Kolkata')->format('Y-m-d H:i').' '.Provisioner::PLAN_BY_HAND
                .' Give it the size of '.$service->name().', then save Product details once: this note goes away.'])->save();
            app(\App\Services\Notify\EmailOrderAlerts::class)->planByHand($service);
        }
    }
}
