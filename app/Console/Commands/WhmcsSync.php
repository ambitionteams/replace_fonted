<?php

namespace App\Console\Commands;

use App\Services\Whmcs\WhmcsImporter;
use App\Support\WhmcsSync as Sync;
use Illuminate\Console\Command;

/**
 * php artisan whmcs:sync [--force] [--full]
 *
 * Scheduled every minute; does work only when "Sync now" was pressed at /{admin}/migrate-whmcs, or the live sync is on
 * there and its interval has passed (--force: now, even when off). Runs the same idempotent import as whmcs:import, at low CPU priority with a short
 * pause between batches, so the website on the same server keeps its speed.
 */
class WhmcsSync extends Command
{
    protected $signature = 'whmcs:sync {--force : Sync now, even when the live sync is off or not due} {--full : Read every row, not only what changed}';

    protected $description = 'Bring changes made in WHMCS (clients, services, domains, invoices, payments, tickets) into this app';

    public function handle(WhmcsImporter $importer): int
    {
        if (Sync::closed() && ! $this->option('force')) {
            $this->line('WHMCS is closed: this app is the master now, nothing to sync.');

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! Sync::due()) {
            $this->line(Sync::enabled() ? 'Not due yet.' : 'Live sync is off.');

            return self::SUCCESS;
        }
        if (Sync::busy()) {
            $this->line(Sync::busyMessage());

            return $this->option('force') ? self::FAILURE : self::SUCCESS;
        }
        $check = $importer->check();
        if (! $check['ok']) {
            $this->error('Cannot read the WHMCS database: '.$check['error']);

            return self::FAILURE;
        }

        if (function_exists('proc_nice')) {
            @proc_nice(10); // the website's PHP and web server go first
        }
        $pause = max(0, (int) config('whmcs.sync_pause_ms', 200)) * 1000;
        // Only what changed in WHMCS since the last full pass of each step (a minute or two), unless --full.
        $since = $this->option('full') ? null : Sync::since();
        $this->line($since ? 'Reading WHMCS changes since '.$since->toDateTimeString().'.' : 'Reading every WHMCS row (full sync).');
        $run = $importer->run(WhmcsImporter::STEPS, (int) config('whmcs.chunk'), false, fn () => $pause && usleep($pause), null, sync: true, since: $since);

        $t = $run->totals();
        $this->info("Sync #{$run->id} {$run->status}: {$t['created']} created, {$t['updated']} checked/updated, {$t['skipped']} skipped, {$t['errors']} errors.");

        return $run->status === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}
