<?php

namespace App\Console\Commands;

use App\Services\Whmcs\WhmcsImporter;
use Illuminate\Console\Command;
use Symfony\Component\Console\Helper\ProgressBar;

/**
 * php artisan whmcs:import [--chunk=500] [--dry-run] [--only=clients,services] [--products] [--map="pid:plan-slug,..."]
 *
 * Reads the WHMCS database on the "whmcs" connection (entered at /{admin}/migrate-whmcs, else WHMCS_DB_* in .env) and copies it in. Safe to re-run: rows are
 * matched on their legacy_whmcs_* id. Run with --dry-run first and read the log.
 */
class WhmcsImport extends Command
{
    protected $signature = 'whmcs:import
        {--chunk= : Rows per batch (default config whmcs.chunk, 500)}
        {--dry-run : Run everything inside a transaction that is rolled back}
        {--only= : Comma-separated steps: '.'currencies,clients,servers,services,domains,invoices,orders,payments,tickets}
        {--products : List the WHMCS products, their service count and the plan each maps to, then stop}
        {--map= : Save product mappings "pid:plan-slug,pid:plan-slug" (same as Product mapping in the admin; "pid:" clears one), then list them}';

    protected $description = 'Import clients, services, domains, invoices, payments and tickets from a WHMCS database';

    public function handle(WhmcsImporter $importer): int
    {
        $check = $importer->check();
        if (! $check['ok']) {
            $this->error('Cannot read the WHMCS database: '.$check['error']);
            $this->line('Enter the WHMCS database in the admin: WHMCS import > Source database (a read-only MySQL user is enough).');

            return self::FAILURE;
        }
        $this->table(['WHMCS table', 'Rows'], collect($check['counts'])->map(fn ($n, $t) => [$t, $n ?? 'missing'])->values());

        if ($this->option('map') !== null) {
            $map = app(\App\Services\Whmcs\WhmcsSource::class)->productMap();
            $slugs = \App\Models\HostingPlan::pluck('slug')->all();
            foreach (array_filter(array_map('trim', explode(',', (string) $this->option('map')))) as $pair) {
                [$pid, $slug] = array_pad(array_map('trim', explode(':', $pair, 2)), 2, '');
                if (! ctype_digit($pid) || ($slug !== '' && ! in_array($slug, $slugs, true))) {
                    $this->error("Not saved, check \"$pair\": the plan slug must exist here.");

                    return self::INVALID;
                }
                $map[(int) $pid] = $slug;
            }
            app(\App\Services\Whmcs\WhmcsSource::class)->saveMap($map);
            $this->info('Product mapping saved.');
        }

        if ($this->option('products') || $this->option('map') !== null) {
            $this->table(['WHMCS pid', 'Product', 'Group', 'Services', 'Active/suspended', 'Our plan'], collect($importer->products())
                ->map(fn ($p) => [$p['pid'], $p['name'], $p['group'], $p['services'], $p['live'], $p['plan'] ?? ($p['live'] ? 'NOT MAPPED' : 'not mapped (nothing to import)')])->all());
            $this->line('Our plan slugs: '.\App\Models\HostingPlan::orderBy('slug')->pluck('slug')->implode(', '));
            $this->line('Map them in the admin: WHMCS import > Product mapping.');

            return self::SUCCESS;
        }

        $steps = $this->option('only')
            ? array_map('trim', explode(',', (string) $this->option('only')))
            : WhmcsImporter::STEPS;
        if ($unknown = array_diff($steps, WhmcsImporter::STEPS)) {
            $this->error('Unknown step(s): '.implode(', ', $unknown).'. Use: '.implode(', ', WhmcsImporter::STEPS));

            return self::INVALID;
        }

        if (\App\Support\WhmcsSync::busy()) {
            $this->error(\App\Support\WhmcsSync::busyMessage());

            return self::FAILURE;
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

        $rows = collect($run->counts ?? [])->map(fn ($c, $step) => [ucfirst($step), $c['created'] ?? 0, $c['updated'] ?? 0, $c['merged'] ?? 0, $c['skipped'] ?? 0, $c['left_out'] ?? 0, $c['errors'] ?? 0])->values();
        $totals = $run->totals();
        $this->table(['Step', 'Created', 'Updated', 'Merged', 'Skipped', 'Left out', 'Errors'], $rows->push(['Total', $totals['created'], $totals['updated'], $totals['merged'], $totals['skipped'], $totals['left_out'], $totals['errors']])->all());
        foreach (array_slice(explode("\n", (string) $run->log), 0, 60) as $line) {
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
