<?php

namespace App\Services\Billing;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Refunds against paid / partially refunded GST invoices with sequential FY GST Credit Notes (CN/2026-27/00001).
 * Proportionally reverses taxable value and CGST / SGST / IGST, optionally credits the client wallet atomically,
 * and transitions invoice status between partially_refunded and refunded.
 */
class RefundService
{
    public function __construct(private readonly WalletService $wallet) {}

    public function issue(
        Invoice $invoice,
        User $staff,
        float $amount,
        string $method,
        string $reason,
        ?string $reference = null,
    ): CreditNote {
        $amount = round($amount, 2);

        return DB::transaction(function () use ($invoice, $staff, $amount, $method, $reason, $reference) {
            /** @var Invoice $locked */
            $locked = Invoice::lockForUpdate()->with('user', 'creditNotes')->findOrFail($invoice->id);

            if (! in_array($locked->status, ['paid', 'partially_refunded'], true) || $locked->type !== 'tax') {
                throw ValidationException::withMessages(['amount' => 'Only paid individual GST invoices can be refunded.']);
            }

            $priorTotal = round((float) $locked->creditNotes->sum('total'), 2);
            $remaining = round((float) $locked->total - $priorTotal, 2);

            if ($amount <= 0 || $amount > $remaining + 0.001) {
                throw ValidationException::withMessages([
                    'amount' => 'Refund amount must be between 0.01 and '.number_format($remaining, 2).'.',
                ]);
            }

            // Full remaining refund avoids penny-rounding drift by reconciling exact remaining component sums.
            $isFullRemaining = abs($remaining - $amount) < 0.01;
            if ($isFullRemaining) {
                $amount = $remaining;
                $cgst = round((float) $locked->cgst - (float) $locked->creditNotes->sum('cgst'), 2);
                $sgst = round((float) $locked->sgst - (float) $locked->creditNotes->sum('sgst'), 2);
                $igst = round((float) $locked->igst - (float) $locked->creditNotes->sum('igst'), 2);
                $subtotal = round($amount - ($cgst + $sgst + $igst), 2);
            } else {
                $ratio = (float) $locked->total > 0 ? ($amount / (float) $locked->total) : 1.0;
                $cgst = round((float) $locked->cgst * $ratio, 2);
                $sgst = round((float) $locked->sgst * $ratio, 2);
                $igst = round((float) $locked->igst * $ratio, 2);
                $subtotal = round($amount - ($cgst + $sgst + $igst), 2);
            }

            $number = $this->nextNumber();
            $walletTxId = null;
            if ($method === 'wallet') {
                $walletLine = $this->wallet->adjust(
                    $locked->user,
                    $staff,
                    'credit',
                    $amount,
                    $locked->currency,
                    "Refund {$number} for ".$locked->displayNumber().": {$reason}",
                    $number
                );
                $walletTxId = $walletLine->id;
            }

            $creditNote = CreditNote::create([
                'number' => $number,
                'invoice_id' => $locked->id,
                'user_id' => $locked->user_id,
                'issued_by_id' => $staff->id,
                'currency' => $locked->currency,
                'tax_type' => $locked->tax_type,
                'tax_rate' => $locked->tax_rate,
                'subtotal' => $subtotal,
                'cgst' => $cgst,
                'sgst' => $sgst,
                'igst' => $igst,
                'total' => $amount,
                'method' => $method,
                'reference' => $reference ? trim($reference) : ($method === 'wallet' ? $number : null),
                'reason' => trim($reason),
                'wallet_transaction_id' => $walletTxId,
                'issued_at' => now(),
            ]);

            $newRemaining = round($remaining - $amount, 2);
            $locked->update(['status' => $newRemaining <= 0.009 ? 'refunded' : 'partially_refunded']);

            Audit::log('invoice.refunded', $locked, [
                'credit_note' => $number,
                'amount' => $amount,
                'currency' => $locked->currency,
                'method' => $method,
                'reference' => $creditNote->reference,
            ]);

            return $creditNote;
        });
    }

    private function nextNumber(): string
    {
        $now = now('Asia/Kolkata'); // the financial year of the date printed on it
        $fyStart = $now->month >= 4 ? $now->year : $now->year - 1;
        $fy = $fyStart.'-'.substr((string) ($fyStart + 1), -2);
        $prefix = "CN/{$fy}/";

        $last = CreditNote::where('number', 'like', $prefix.'%')
            ->orderByDesc('number')
            ->value('number');

        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
    }
}
