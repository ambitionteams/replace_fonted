<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Heartbeat of a scheduled billing/automation command (shown on the admin dashboard). */
class CronRun extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['started_at' => 'datetime', 'finished_at' => 'datetime'];
}
