<?php

namespace App\Jobs;

use App\Models\Service;
use App\Services\Provisioning\Provisioner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Suspends or unsuspends one service at its panel; many ticked services become one job each, so the page never waits. */
class ChangeServiceState implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @param 'suspend'|'unsuspend' $action  @param string $expect the status when staff pressed the button */
    public function __construct(public readonly int $serviceId, public readonly string $action, public readonly string $expect, public readonly string $reason = '') {}

    /** Reads the service again: one paid, suspended or cancelled since then is left alone. A failure is kept on the service. */
    public function handle(Provisioner $provisioner): void
    {
        $service = Service::with('server')->find($this->serviceId);
        if ($service?->status === $this->expect) {
            $this->action === 'suspend' ? $provisioner->suspend($service, $this->reason) : $provisioner->unsuspend($service);
        }
    }
}
