<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file on a ticket message. Stored on the private local disk; downloaded only through an ownership-checked route. */
class TicketAttachment extends Model
{
    protected $fillable = ['ticket_message_id', 'path', 'original_name', 'mime', 'size'];

    protected $hidden = ['path'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(TicketMessage::class, 'ticket_message_id');
    }
}
