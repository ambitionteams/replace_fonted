<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One `whmcs:import` run: options, per-table counts and the log, so a migration can be audited afterwards. */
class ImportRun extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'dry_run' => 'boolean',
        'options' => 'array',
        'counts' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    /** @return array{created: int, updated: int, merged: int, skipped: int, errors: int, left_out: int} summed over every step (left_out: not brought over on purpose) */
    public function totals(): array
    {
        $totals = ['created' => 0, 'updated' => 0, 'merged' => 0, 'skipped' => 0, 'errors' => 0, 'left_out' => 0];
        foreach ($this->counts ?? [] as $counts) {
            foreach ($totals as $key => $n) {
                $totals[$key] = $n + (int) ($counts[$key] ?? 0);
            }
        }

        return $totals;
    }

    /** @return list<string> log lines of one level (error, skip, warn, info), without the [level] prefix */
    public function logLines(string $level): array
    {
        $prefix = '['.$level.'] ';

        return collect(explode("\n", (string) $this->log))
            ->filter(fn ($line) => str_starts_with($line, $prefix))
            ->map(fn ($line) => substr($line, strlen($prefix)))->values()->all();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
