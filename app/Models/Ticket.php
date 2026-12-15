<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    protected $fillable = ['user_id', 'service_id', 'number', 'department', 'subject', 'priority', 'status', 'last_reply_at'];

    protected $casts = ['last_reply_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->oldest();
    }

    /** Who wrote in: the client, or the sender of a WHMCS guest ticket (no account). */
    public function requesterName(): string
    {
        return $this->user?->name ?? ($this->guest_name ?: 'Guest');
    }

    public function requesterEmail(): string
    {
        return $this->user?->email ?? (string) $this->guest_email;
    }

    public function departmentName(): string
    {
        return config('ambition.contact.departments')[$this->department] ?? ucfirst($this->department);
    }
}
