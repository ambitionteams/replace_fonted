<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A domain registered or transferred through us. EPP code is encrypted at rest and never put in page HTML unasked. */
class Domain extends Model
{
    protected $fillable = [
        'user_id', 'order_id', 'name', 'tld', 'status', 'currency', 'recurring_amount', 'auto_renew',
        'nameservers', 'epp_code', 'registered_at', 'expires_at',
    ];

    protected $hidden = ['epp_code'];

    protected $casts = [
        'recurring_amount' => 'decimal:2',
        'auto_renew' => 'boolean',
        'nameservers' => 'array',
        'epp_code' => 'encrypted',
        'registered_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function openInvoice(): ?Invoice
    {
        return Invoice::where('status', 'unpaid')
            ->whereHas('items', fn ($q) => $q->where('domain_id', $this->id)->where('kind', 'renew_domain'))
            ->latest()->first();
    }
}
