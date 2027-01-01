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

    /** How staff say a payment outside the website came in (order Accept, staff order, mark paid). */
    public const RECEIVED_BY = ['whatsapp' => 'WhatsApp payment', 'upi' => 'UPI (direct)', 'bank' => 'Bank transfer (NEFT/RTGS/IMPS)', 'cheque' => 'Cheque', 'cash' => 'Cash'];

    /** Readable method: an imported WHMCS payment shows the gateway it was paid with there (Razorpay, Bank transfer…). */
    public function methodLabel(): string
    {
        return match ($this->gateway) {
            'whmcs' => \App\Http\Controllers\Admin\TransactionController::whmcsGateway((string) ($this->payload['whmcs_gateway'] ?? '')),
            'manual' => WalletTransaction::METHODS[$this->payload['method'] ?? ''] ?? 'Manual payment',
            'upi' => 'UPI',
            'usdt' => 'USDT',
            default => ucfirst((string) $this->gateway),
        };
    }

    /** The payment's own transaction ID (UTR, pay_…), never our internal whmcs-{row} key; empty when none was kept. */
    public function reference(): string
    {
        return match ($this->gateway) {
            'whmcs' => trim((string) ($this->payload['transaction_id'] ?? '')),
            'manual' => (string) ($this->payload['reference'] ?? $this->gateway_payment_id),
            default => (string) $this->gateway_payment_id,
        };
    }
}
