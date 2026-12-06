<?php

namespace App\Jobs;

use App\Services\Whmcs\WhmcsImporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Runs an import started from /admin/migrate-whmcs on the queue worker, one at a time. */
class RunWhmcsImport implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public int $uniqueFor = 3600;

    public function __construct(public array $steps, public int $chunk, public bool $dryRun, public ?int $userId) {}

    public function handle(WhmcsImporter $importer): void
    {
        @set_time_limit($this->timeout);
        $importer->run($this->steps, $this->chunk, $this->dryRun, null, $this->userId);
    }
}
