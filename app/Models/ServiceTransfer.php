<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request to move a service or domain from one client account to another registered account
 * (App\Services\Transfers\ServiceTransfers). Rows are never deleted: they are the permanent record staff check
 * when a client says "my service was moved". Emails are snapshots taken at request time.
 */
class ServiceTransfer extends Model
{
    protected $guarded = [];

    public const TYPES = ['service' => 'Service', 'domain' => 'Domain'];

    /** Days the recipient has to accept. */
    public const EXPIRES_DAYS = 7;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'decided_at' => 'datetime', 'needs_admin' => 'boolean', 'old_recurring_amount' => 'decimal:2', 'new_recurring_amount' => 'decimal:2'];
    }

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    public function scopeInvolving(Builder $query, User $user): Builder
    {
        return $query->where(fn ($q) => $q->where('from_user_id', $user->id)->orWhere('to_user_id', $user->id));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'pending')->where('expires_at', '>', now());
    }

    public function item(): Service|Domain|null
    {
        return match ($this->item_type) {
            'service' => Service::find($this->item_id),
            'domain' => Domain::find($this->item_id),
            default => null,
        };
    }

    public function isOpen(): bool
    {
        return $this->status === 'pending' && $this->expires_at?->isFuture();
    }

    /** Status shown to people: a pending request past its date reads "expired" even before the sweep updates it. */
    public function displayStatus(): string
    {
        return $this->status === 'pending' && ! $this->isOpen() ? 'expired' : $this->status;
    }
}
