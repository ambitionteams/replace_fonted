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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
