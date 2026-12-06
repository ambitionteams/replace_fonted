<?php

namespace App\Console\Commands\Concerns;

use App\Models\CronRun;
use Throwable;

/** Wraps a scheduled command so /admin can show when it last ran and whether it worked (cron health). */
trait RecordsHeartbeat
{
    /** @param callable(): string $work returns a one-line summary */
    protected function withHeartbeat(callable $work): int
    {
        $run = CronRun::create(['command' => $this->getName(), 'status' => 'running', 'started_at' => now()]);

        try {
            $summary = $work();
            $run->update(['status' => 'ok', 'output' => $summary, 'finished_at' => now()]);
            $this->info($summary);

            return self::SUCCESS;
        } catch (Throwable $e) {
            $run->update(['status' => 'failed', 'output' => $e->getMessage(), 'finished_at' => now()]);
            report($e);
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            CronRun::where('command', $this->getName())->where('started_at', '<', now()->subDays(60))->delete();
        }
    }
}
