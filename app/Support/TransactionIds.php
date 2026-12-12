<?php

namespace App\Support;

use App\Models\Payment;
use App\Models\WalletTransaction;

/**
 * One payment = one transaction ID (owner, 2026-12-12): the same UTR / UPI reference cannot be added to a wallet and
 * also recorded against an invoice (or twice), so a single bank payment is never counted twice. Case-insensitive.
 */
class TransactionIds
{
    /** Where this transaction ID was already recorded, in words, or null when it is free. */
    public static function usedBy(string $reference): ?string
    {
        $reference = trim($reference);
        if ($reference === '') {
            return null;
        }
        $key = mb_strtoupper($reference);

        $wallet = WalletTransaction::with('user:id,name,email')
            ->where(fn ($q) => $q->where('topup_key', $key)->orWhere(fn ($w) => $w->whereIn('source', ['topup', 'adjustment', 'refund'])->whereRaw('UPPER(reference) = ?', [$key])))
            ->first();
        if ($wallet) {
            return 'already added to the wallet of '.($wallet->user?->email ?? 'a client').' on '.$wallet->created_at->format('j M Y');
        }

        $suffix = '-'.addcslashes($reference, '%_\\');
        $payment = Payment::with('invoice:id,number,type')->where('status', 'captured')
            ->where(fn ($q) => $q->whereRaw('UPPER(gateway_payment_id) = ?', [$key])
                ->orWhere(fn ($m) => $m->where('gateway', 'manual')->where('gateway_payment_id', 'like', 'manual-%'.$suffix)))
            ->first();
        if ($payment && ($payment->gateway !== 'manual' || mb_strtoupper((string) str($payment->gateway_payment_id)->after('manual-'.$payment->invoice_id.'-')) === $key)) {
            return 'already recorded as the payment of invoice '.($payment->invoice?->displayNumber() ?? '#'.$payment->invoice_id);
        }

        return null;
    }
}
