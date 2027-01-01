<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One request to pay in USDT: a wallet top-up (an invoice only on requests made before 2027-01-01). Written only by App\Services\Usdt\UsdtPayments. */
class UsdtPayment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:6', 'received' => 'decimal:6', 'credit_amount' => 'decimal:2', 'expires_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function reviewTransfer(): BelongsTo
    {
        return $this->belongsTo(UsdtTransfer::class, 'review_transfer_id');
    }

    /** "25.0037": the amount to send, without idle zeros after the fourth decimal. */
    public function amountText(): string
    {
        return UsdtTransfer::plain($this->amount);
    }

    public function networkName(): string
    {
        return (string) config("usdt.networks.{$this->network}.name", strtoupper($this->network));
    }

    public function chainName(): string
    {
        return (string) config("usdt.networks.{$this->network}.chain", '');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['waiting', 'review', 'expired'], true);
    }

    /** @return array{0: string, 1: string} label and badge variant, for client and staff alike */
    public function badge(): array
    {
        return match ($this->status) {
            'waiting' => ['Waiting for payment', 'warning'],
            'review' => ['Our team is checking', 'info'],
            'expired' => ['Time is over', 'muted'],
            'confirmed' => ['Confirmed', 'success'],
            default => ['Not accepted', 'destructive'],
        };
    }
}
