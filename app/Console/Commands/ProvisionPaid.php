<?php

namespace App\Console\Commands;

use App\Models\Service;
use App\Services\Provisioning\PaidSetups;
use Illuminate\Console\Command;

/** Every minute: makes the account of paid orders still waiting although their plan is Automatic (PaidSetups). */
class ProvisionPaid extends Command
{
    protected $signature = 'services:provision-paid';

    protected $description = 'Create the hosting account / VPS of paid orders whose plan is now automatic';

    public function handle(PaidSetups $setups): int
    {
        $setups->run()->each(fn (Service $s) => $this->line("#{$s->id} {$s->domain}: ".($s->fresh()->provisioning_error ?? 'done')));

        return self::SUCCESS;
    }
}
