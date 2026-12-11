<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Every outgoing email logged for WHMCS-style client Email History & Resend (sensitive OTP/password values redacted). */
class EmailLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id', 'to_email', 'subject', 'body', 'mailable', 'status', 'sent_by_id', 'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_id');
    }
}
