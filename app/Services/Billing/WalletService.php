<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Client wallet (WHMCS "credit balance"). Funds come in only through staff (`/admin/clients/{user}`) after the sales team
 * has received the money, always with the payment's transaction ID; a top-up is an advance, not a sale, so it carries no
 * GST. GST is charged on the invoice the wallet later pays. Every change locks the user row and writes a ledger line
 * with the balance after it, so the balance always equals the sum of the ledger.
 */
class WalletService
{
    public function __construct(private readonly BillingService $billing) {}

    /** True when the wallet holds at least $amount in $currency. */
    public function canPay(User $user, float $amount, string $currency): bool
    {
        return $amount > 0 && $user->wallet_currency === strtoupper($currency) && round((float) $user->wallet_balance - $amount, 2) >= 0;
    }

    /**
     * Staff add money the client paid outside the site (UPI, bank, …). The transaction ID is mandatory and may be
     * used for one top-up only, so the same payment cannot be credited twice.
     */
    public function topUp(User $client, User $staff, float $amount, string $currency, string $method, string $reference, ?string $note = null): WalletTransaction
    {
        $reference = trim($reference);
        if ($reference === '') {
            throw ValidationException::withMessages(['reference' => 'Enter the transaction ID of the payment.']);
        }
        if (WalletTransaction::where('source', 'topup')->where('reference', $reference)->exists()) {
            throw ValidationException::withMessages(['reference' => 'This transaction ID was already added to a wallet. Check the payment before adding it again.']);
        }

        return $this->write($client, 'credit', 'topup', $amount, $currency, ['method' => $method, 'reference' => $reference, 'staff_id' => $staff->id, 'note' => $note]);
    }

    /** Manual correction by staff: credit (goodwill, refund) or debit (mistake, charge-back). A reason is required. */
    public function adjust(User $client, User $staff, string $type, float $amount, string $currency, string $note, ?string $reference = null, string $source = 'adjustment'): WalletTransaction
    {
        return $this->write($client, $type, $source, $amount, $currency, ['reference' => $reference ?: null, 'staff_id' => $staff->id, 'note' => $note]);
    }

    /**
     * Pays an unpaid invoice in full from the wallet: debit + BillingService::markPaid() in one transaction, so the
     * debit rolls back if the invoice cannot be marked paid. The invoice keeps its GST; the payment gateway is "wallet".
     */
    public function payInvoice(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->status !== 'unpaid') {
                throw ValidationException::withMessages(['gateway' => 'This invoice is not waiting for payment.']);
            }
            $total = (float) $invoice->total;
            $line = $this->write($invoice->user, 'debit', 'invoice', $total, $invoice->currency, ['invoice_id' => $invoice->id, 'note' => 'Invoice '.$invoice->displayNumber()]);

            $paymentId = 'WALLET-'.$line->id;
            $paid = $this->billing->markPaid($invoice, 'wallet', $paymentId, $total, $invoice->currency);
            if (! Payment::where(['gateway_payment_id' => $paymentId, 'status' => 'captured'])->exists()) {
                throw new RuntimeException('The wallet payment was not accepted for invoice '.$invoice->id.'.');
            }
            $line->update(['reference' => $paymentId, 'note' => 'Invoice '.$paid->displayNumber()]);

            return $paid;
        });
    }

    private function write(User $client, string $type, string $source, float $amount, string $currency, array $attrs): WalletTransaction
    {
        $amount = round($amount, 2);
        $currency = strtoupper($currency);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above zero.']);
        }

        return DB::transaction(function () use ($client, $type, $source, $amount, $currency, $attrs) {
            $user = User::lockForUpdate()->findOrFail($client->id);
            $balance = (float) $user->wallet_balance;

            // One currency per wallet. An empty wallet takes the currency of its next credit.
            if ($user->wallet_currency && $user->wallet_currency !== $currency && ($balance > 0 || $type === 'debit')) {
                throw ValidationException::withMessages(['amount' => "This wallet holds {$user->wallet_currency}. Use {$user->wallet_currency}, or empty the wallet first."]);
            }
            if ($type === 'debit' && ($user->wallet_currency !== $currency || round($balance - $amount, 2) < 0)) {
                throw ValidationException::withMessages(['amount' => 'The wallet balance is not enough for this.']);
            }

            $after = round($type === 'debit' ? $balance - $amount : $balance + $amount, 2);
            $user->forceFill(['wallet_balance' => $after, 'wallet_currency' => $currency])->save();
            $client->forceFill(['wallet_balance' => $after, 'wallet_currency' => $currency]);

            $line = WalletTransaction::create($attrs + [
                'user_id' => $user->id, 'type' => $type, 'source' => $source, 'amount' => $amount,
                'currency' => $currency, 'balance_after' => $after,
            ]);
            Audit::log("wallet.{$source}", $user, ['type' => $type, 'amount' => $amount, 'currency' => $currency, 'balance' => $after, 'reference' => $line->reference, 'transaction' => $line->id]);

            return $line;
        });
    }
}
