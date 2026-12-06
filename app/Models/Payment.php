<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One payment attempt with a gateway. gateway_payment_id is unique, which makes callbacks and webhooks idempotent. */
class Payment extends Model
{
    protected $fillable = ['invoice_id', 'gateway', 'gateway_order_id', 'gateway_payment_id', 'currency', 'amount', 'status', 'payload'];

    protected $casts = ['amount' => 'decimal:2', 'payload' => 'array'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
