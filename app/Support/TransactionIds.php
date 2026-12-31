<?php

namespace App\Support;

use App\Models\Payment;
use App\Models\WalletTransaction;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * One payment = one transaction ID (owner, 2026-12-12): the same UTR / UPI reference cannot be added to a wallet and
 * also recorded against an invoice (or twice), so a single bank payment is never counted twice. Upper / lower case,
 * spaces and dashes make no difference ("4123 4567 8901" = "412345678901"); the ID is still shown as it was typed.
 */
class TransactionIds
{
    /** The form two IDs are compared in. */
    public static function key(string $reference): string
    {
        return mb_strtoupper((string) preg_replace('/[\s\p{Pd}]+/u', '', $reference));
    }

    /** The same for a column, also for rows saved with spaces (SQLite and MySQL). $column is ours, never input. */
    private static function sql(string $column): string
    {
        return "UPPER(REPLACE(REPLACE({$column}, ' ', ''), '-', ''))";
    }

    /**
     * Records a payment staff typed ($record) only when its transaction ID is free. One at a time per ID, so two staff
     * who save the same payment at the same moment cannot both pass the check.
     */
    public static function once(string $reference, Closure $record): mixed
    {
        try {
            return Cache::lock('transaction-id:'.sha1(self::key($reference)), 60)->block(15, function () use ($reference, $record) {
                if ($used = self::usedBy($reference)) {
                    throw ValidationException::withMessages(['reference' => "This transaction ID is {$used}. One payment can be used only once."]);
                }

                return $record();
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['reference' => 'Someone else is saving this transaction ID right now. Check the client before you save it again.']);
        }
    }

    /** Where this transaction ID was already recorded, in words, or null when it is free. */
    public static function usedBy(string $reference): ?string
    {
        if (trim($reference) === '') {
            return null;
        }
        $key = self::key($reference);
        if ($key === '') {
            return 'only dashes, not a real transaction ID';
        }

        $wallet = WalletTransaction::with('user:id,name,email')
            ->where(fn ($q) => $q->whereRaw(self::sql('topup_key').' = ?', [$key])
                ->orWhere(fn ($w) => $w->whereIn('source', ['topup', 'adjustment', 'refund'])->whereRaw(self::sql('reference').' = ?', [$key])))
            ->first();
        if ($wallet) {
            return 'already added to the wallet of '.($wallet->user?->email ?? 'a client').' on '.$wallet->created_at->timezone('Asia/Kolkata')->format('j M Y');
        }

        // A payment recorded by staff is saved as manual-{invoice}-{ID}: found by its ending, then compared without that start.
        $id = self::sql('gateway_payment_id');
        $payment = Payment::with('invoice:id,number,type')->where('status', 'captured')
            ->where(fn ($q) => $q->whereRaw("{$id} = ?", [$key])
                ->orWhere(fn ($m) => $m->where('gateway', 'whmcs')->whereRaw(self::sql('payload').' LIKE ?', ['%'.$key.'%']))
                ->orWhere(fn ($m) => $m->where('gateway', 'manual')->whereRaw("SUBSTR({$id}, -".mb_strlen($key).') = ?', [$key])))
            ->get()
            ->first(fn (Payment $p) => match ($p->gateway) {
                'manual' => self::key((string) str($p->gateway_payment_id)->after('manual-'.$p->invoice_id.'-')) === $key,
                'whmcs' => self::key((string) ($p->payload['transaction_id'] ?? '')) === $key, // its bank reference in WHMCS
                default => true,
            });

        return $payment ? 'already recorded as the payment of invoice '.($payment->invoice?->displayNumber() ?? '#'.$payment->invoice_id) : null;
    }
}
