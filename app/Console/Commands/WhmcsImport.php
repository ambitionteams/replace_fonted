<?php

namespace App\Console\Commands;

use App\Services\Whmcs\WhmcsImporter;
use Illuminate\Console\Command;
use Symfony\Component\Console\Helper\ProgressBar;

/**
 * php artisan whmcs:import [--chunk=500] [--dry-run] [--only=clients,services]
 *
 * Reads the WHMCS database on the "whmcs" connection (WHMCS_DB_* in .env) and copies it in. Safe to re-run: rows are
 * matched on their legacy_whmcs_* id. Run with --dry-run first and read the log.
 */
class WhmcsImport extends Command
{
    protected $signature = 'whmcs:import
        {--chunk= : Rows per batch (default config whmcs.chunk, 500)}
        {--dry-run : Run everything inside a transaction that is rolled back}
        {--only= : Comma-separated steps: '.'currencies,clients,servers,services,domains,invoices,payments,tickets}';

    protected $description = 'Import clients, services, domains, invoices, payments and tickets from a WHMCS database';

    public function handle(WhmcsImporter $importer): int
    {
        $check = $importer->check();
        if (! $check['ok']) {
            $this->error('Cannot read the WHMCS database: '.$check['error']);
            $this->line('Set WHMCS_DB_HOST, WHMCS_DB_DATABASE, WHMCS_DB_USERNAME and WHMCS_DB_PASSWORD in .env.');

            return self::FAILURE;
        }
        $this->table(['WHMCS table', 'Rows'], collect($check['counts'])->map(fn ($n, $t) => [$t, $n ?? 'missing'])->values());

        $steps = $this->option('only')
            ? array_map('trim', explode(',', (string) $this->option('only')))
            : WhmcsImporter::STEPS;
        if ($unknown = array_diff($steps, WhmcsImporter::STEPS)) {
            $this->error('Unknown step(s): '.implode(', ', $unknown).'. Use: '.implode(', ', WhmcsImporter::STEPS));

            return self::INVALID;
        }

        /** @var ProgressBar|null $bar */
        $bar = null;
        $current = null;
        $progress = function (string $step, int $done, int $total) use (&$bar, &$current) {
            if ($current !== $step) {
                $bar?->finish();
                $this->newLine();
                $this->line("<info>{$step}</info>");
                $bar = $this->output->createProgressBar(max(1, $total));
                $current = $step;
            }
            $bar->setProgress(min($done, max(1, $total)));
        };

        $dry = (bool) $this->option('dry-run');
        $run = $importer->run($steps, (int) ($this->option('chunk') ?: config('whmcs.chunk')), $dry, $progress);
        $bar?->finish();
        $this->newLine(2);

        $rows = collect($run->counts ?? [])->map(fn ($c, $step) => [$step, $c['created'] ?? 0, $c['updated'] ?? 0, $c['skipped'] ?? 0])->values();
        $this->table(['Step', 'Created', 'Updated', 'Skipped'], $rows);
        foreach (array_slice(explode("\n", (string) $run->log), 0, 40) as $line) {
            if ($line !== '') {
                $this->line('  '.$line);
            }
        }
        $this->line("Full log: /admin/migrate-whmcs (run #{$run->id}).");

        if ($run->status === 'failed') {
            $this->error('The import stopped. Batches before the error were kept; fix the cause and run again.');

            return self::FAILURE;
        }
        $this->info($dry ? 'Dry run finished: nothing was saved.' : 'Import finished.');

        return self::SUCCESS;
    }
}
