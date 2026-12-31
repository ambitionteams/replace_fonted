<?php

namespace App\Services\Provisioning;

use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Paid orders whose account was never made because the plan was still Manual when the money came (owner 2026-12-30). As soon as the
 * plan is Automatic (saved in Products & pricing) they are built like a fresh payment; `services:provision-paid` looks again every
 * minute, so nothing is missed. Never an unpaid order, a cancelled one, one from WHMCS, or one staff already set up by hand.
 * Email plans are left out: they are bought at the provider with money, right after payment or by staff with Retry.
 */
class PaidSetups
{
    public const MODULES = ['cpanel', 'directadmin', Provisioner::VPS_MODULE];

    public function __construct(private readonly Provisioner $provisioner) {}

    private function waiting(?string $planSlug = null): Builder
    {
        return Service::query()
            ->where('status', 'pending')
            ->whereNull('legacy_whmcs_service_id')->whereNull('username')->whereNull('vm_id')->whereNull('provider_order_id')
            ->when($planSlug, fn ($q) => $q->where('plan_slug', $planSlug))
            ->whereIn('plan_slug', fn ($q) => $q->select('slug')->from('hosting_plans')->whereIn('server_module', self::MODULES)->whereNotNull('server_package'))
            ->whereHas('invoiceItems', fn ($q) => $q->where('kind', 'new_service')->whereHas('invoice', fn ($i) => $i->where('status', 'paid')))
            ->where(fn ($q) => $q->whereNull('order_id')->orWhereIn('order_id', fn ($o) => $o->select('id')->from('orders')->whereNotIn('status', ['cancelled', 'fraud'])));
    }

    /** The plan's set-up was just saved: earlier failures get a new try with the new server / package. @return int how many wait */
    public function retryPlan(string $planSlug): int
    {
        $waiting = $this->waiting($planSlug)->count(); // not the result of update(): MySQL counts only rows that really changed
        $this->waiting($planSlug)->where(fn ($q) => $q->whereNull('provisioning_error')->orWhere('provisioning_error', 'not like', '%'.Provisioner::VPS_UNSURE.'%'))
            ->update(['provisioning_error' => null]);

        return $waiting;
    }

    /** Builds what waits; one that fails keeps its reason and is not tried again until staff press Retry or save the plan. @return Collection<int, Service> */
    public function run(?string $planSlug = null, int $limit = 10): Collection
    {
        return $this->waiting($planSlug)->whereNull('provisioning_error')->orderBy('id')->limit($limit)->get()
            ->each(fn (Service $service) => $this->provisioner->create($service));
    }
}
