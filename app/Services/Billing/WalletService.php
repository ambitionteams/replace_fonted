<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Client wallet (WHMCS "credit balance"). Funds come in through staff (`/admin/clients/{user}`) after the sales team
 * has received the money, always with the payment's transaction ID, or as USDT confirmed on the public chain (UsdtPayments); a top-up is an advance, not a sale, so it carries no
 * GST. Paying from the wallet costs the price before tax (owner 2026-12-25): a ₹675 domain takes ₹675, never ₹675 + 18%.
 * The invoice then shows that price and no GST at all (applyWalletPrice(), tax_type none). Every change locks the user row and writes a ledger line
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

    /** What $invoice costs from the wallet: the amount before tax (a combined payment: the sum of its invoices). */
    public function priceOf(Invoice $invoice): float
    {
        if (! $invoice->isMassPay()) {
            if ($invoice->hasPartSettled()) {
                return $invoice->balance(); // the first part was paid with GST outside the wallet (or with WHMCS credit): the rest as billed
            }

            return $invoice->taxTotal() > 0 ? round((float) $invoice->subtotal, 2) : round((float) $invoice->total, 2);
        }
        $sum = 0.0;
        foreach ($invoice->items as $item) {
            $inner = Invoice::find($item->meta['invoice_id'] ?? 0);
            $sum += $inner && $inner->status === 'unpaid' ? $this->priceOf($inner) : (float) $item->amount;
        }

        return round($sum, 2);
    }

    /**
     * Staff add money the client paid outside the site (UPI, bank, …). The transaction ID is mandatory and may be
     * used for one top-up only (case and spaces ignored), so the same payment cannot be credited twice: the unique
     * wallet_transactions.topup_key enforces it even when two staff save the same payment at the same moment.
     */
    public function topUp(User $client, User $staff, float $amount, string $currency, string $method, string $reference, ?string $note = null): WalletTransaction
    {
        $reference = trim($reference);
        if ($reference === '') {
            throw ValidationException::withMessages(['reference' => 'Enter the transaction ID of the payment.']);
        }
        $key = mb_strtoupper($reference);
        $duplicate = ValidationException::withMessages(['reference' => 'This transaction ID was already added to a wallet. Check the payment before adding it again.']);
        if (WalletTransaction::where('topup_key', $key)->orWhere(fn ($q) => $q->where('source', 'topup')->where('reference', $reference))->exists()) {
            throw $duplicate;
        }

        try {
            return \App\Support\TransactionIds::once($reference, fn () => $this->write($client, 'credit', 'topup', $amount, $currency, ['method' => $method, 'reference' => $reference, 'topup_key' => $key, 'staff_id' => $staff->id, 'note' => $note]));
        } catch (UniqueConstraintViolationException) {
            throw $duplicate; // saved by someone else a moment ago: the balance change was rolled back
        }
    }

    /** USDT that arrived on the public chain (UsdtPayments only). The transaction hash is the unique top-up key. */
    public function creditUsdt(User $client, float $amount, string $currency, string $txHash, string $note, ?User $staff = null): WalletTransaction
    {
        return $this->write($client, 'credit', 'topup', $amount, $currency, ['method' => 'usdt', 'reference' => $txHash, 'topup_key' => mb_strtoupper($txHash), 'staff_id' => $staff?->id, 'note' => $note]);
    }

    /**
     * Manual correction by staff: credit (goodwill, refund) or debit (mistake, charge-back). A reason is required, and a
     * credit (money into the wallet) also needs a reference: the transaction, refund, invoice or ticket it comes from.
     */
    public function adjust(User $client, User $staff, string $type, float $amount, string $currency, string $note, ?string $reference = null, string $source = 'adjustment'): WalletTransaction
    {
        if ($type === 'credit' && trim((string) $reference) === '') {
            throw ValidationException::withMessages(['reference' => 'Enter the transaction ID or reference (refund, invoice or ticket number) for this credit.']);
        }

        return $this->write($client, $type, $source, $amount, $currency, ['reference' => $reference ?: null, 'staff_id' => $staff->id, 'note' => $note]);
    }

    /**
     * WHMCS import (WhmcsImporter only): brings the wallet in line with the client's WHMCS credit balance through
     * "imported" ledger lines with $reference (WHMCS-CREDIT-{client id}). The first line also claims the reference as a
     * top-up key, so staff can never add the same credit again. A re-run writes only the difference, or nothing.
     */
    public function importCredit(User $client, float $credit, string $currency, string $reference): ?WalletTransaction
    {
        $lines = WalletTransaction::where('user_id', $client->id)->where('source', 'imported')->where('reference', $reference)->get(['type', 'amount']);
        $imported = $lines->sum(fn ($l) => $l->type === 'credit' ? (float) $l->amount : -(float) $l->amount);
        $diff = round(max(0, $credit) - $imported, 2);
        if (abs($diff) < 0.01) {
            return null;
        }

        return $this->write($client, $diff > 0 ? 'credit' : 'debit', 'imported', abs($diff), $currency, [
            'reference' => $reference, 'topup_key' => $lines->isEmpty() ? mb_strtoupper($reference) : null,
            'note' => $lines->isEmpty() ? 'Credit balance imported from WHMCS' : 'WHMCS credit balance changed',
        ]);
    }

    /**
     * Pays an unpaid invoice in full from the wallet: debit + BillingService::markPaid() in one transaction, so the
     * debit rolls back if the invoice cannot be marked paid. The invoice is first moved to its wallet price.
     */
    public function payInvoice(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->status !== 'unpaid') {
                throw ValidationException::withMessages(['gateway' => 'This invoice is not waiting for payment.']);
            }
            $this->applyWalletPrice($invoice);
            $total = $invoice->balance();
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

    /**
     * Takes the GST off an unpaid invoice that is being paid from the wallet: ₹675 + 18% becomes ₹675, printed without any GST
     * (owner 2026-12-25). Invoices paid through a gateway or by bank keep theirs, except
     * when staff record that the client paid the price only (OrderManager::recordPayment()). Runs inside a transaction.
     */
    public function applyWalletPrice(Invoice $invoice): void
    {
        if ($invoice->isMassPay()) {
            foreach ($invoice->items as $item) {
                $inner = Invoice::lockForUpdate()->find($item->meta['invoice_id'] ?? 0);
                if ($inner && $inner->status === 'unpaid' && ! $inner->isMassPay()) {
                    $this->applyWalletPrice($inner);
                    $item->update(['amount' => $inner->balance()]);
                }
            }
            $sum = round((float) $invoice->items->sum('amount'), 2);
            $invoice->update(['subtotal' => $sum, 'total' => $sum]);

            return;
        }
        if ($invoice->taxTotal() <= 0 || $invoice->hasPartSettled()) {
            return; // export, untaxed or partly paid before: what is left is asked as it is
        }
        $price = $this->priceOf($invoice);
        $invoice->update(['subtotal' => $price, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'tax_type' => 'none', 'tax_rate' => 0, 'total' => $price]);
        $invoice->order?->update(['total' => $price]);
    }

    /**
     * Every top-up gets its own paid invoice "W-000123" (owner 2026-12-25), so its transaction ID can be found from Invoices too.
     * No GST, no financial-year number and no `payments` row: the wallet line is the payment.
     */
    public function invoiceTopUp(WalletTransaction $line): Invoice
    {
        $invoice = new Invoice([
            'user_id' => $line->user_id, 'status' => 'paid', 'type' => 'topup', 'currency' => $line->currency, 'tax_type' => 'none', 'tax_rate' => 0,
            'subtotal' => $line->amount, 'total' => $line->amount, 'billing' => $line->user->billingSnapshot(), 'due_at' => $line->created_at, 'paid_at' => $line->created_at,
        ]);
        $invoice->forceFill(['created_at' => $line->created_at])->save();
        // Notes typed by staff stay internal; the USDT note is only the amount and network.
        $invoice->items()->create(['kind' => 'wallet_topup', 'amount' => $line->amount, 'description' => 'Wallet funds added: '
            .($line->method === 'usdt' && $line->note ? $line->note : (WalletTransaction::METHODS[$line->method] ?? 'Payment received'))]);
        $line->update(['invoice_id' => $invoice->id]);

        return $invoice;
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
            if ($source === 'topup') {
                $this->invoiceTopUp($line);
            }
            Audit::log("wallet.{$source}", $user, array_filter([
                'type' => $type, 'amount' => $amount, 'currency' => $currency, 'balance' => $after, 'reference' => $line->reference,
                'method' => $line->method, 'note' => $line->note, 'transaction' => $line->id,
            ], fn ($v) => $v !== null), $line->staff_id);

            return $line;
        });
    }
}
