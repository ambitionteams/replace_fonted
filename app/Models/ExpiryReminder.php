<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One expiry email that went out (App\Services\Billing\ExpiryReminders). */
class ExpiryReminder extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'item_type', 'item_id', 'item_name', 'email', 'expires_on', 'stage', 'sent_at'];

    protected $casts = ['expires_on' => 'date', 'stage' => 'integer', 'sent_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** "15 days before", "1 day after". */
    public static function stageLabel(int $stage): string
    {
        return abs($stage).' '.str('day')->plural(abs($stage)).($stage > 0 ? ' before' : ' after');
    }
}
