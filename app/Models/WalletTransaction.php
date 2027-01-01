<?php

namespace App\Models;

use App\Support\TransactionIds;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a client's wallet ledger. Written only by App\Services\Billing\WalletService. */
class WalletTransaction extends Model
{
    public const METHODS = [
        'whatsapp' => 'WhatsApp payment',
        'upi' => 'UPI',
        'bank' => 'Bank transfer (NEFT / IMPS / RTGS)',
        'card' => 'Card',
        'cash' => 'Cash',
        'cheque' => 'Cheque',
        'usdt' => 'USDT',
        'paypal' => 'PayPal',
        'other' => 'Other',
    ];

    public const SOURCES = [
        'topup' => 'Funds added',
        'invoice' => 'Invoice payment',
        'adjustment' => 'Adjustment',
        'refund' => 'Refund to wallet',
        'imported' => 'Opening balance (WHMCS credit)',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'balance_after' => 'decimal:2'];
    }

    /** Always saved in the compared form, so the unique index also stops two staff who type one ID with different spaces at the same moment. */
    protected function topupKey(): Attribute
    {
        return Attribute::set(fn (?string $value) => $value === null ? null : TransactionIds::key($value));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function signedAmount(): float
    {
        return $this->type === 'debit' ? -(float) $this->amount : (float) $this->amount;
    }

    public function label(): string
    {
        return self::SOURCES[$this->source] ?? ucfirst($this->source);
    }
}
