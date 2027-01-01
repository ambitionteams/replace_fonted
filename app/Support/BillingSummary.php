<?php

namespace App\Support;

use App\Models\Domain;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Service;

/**
 * The WHMCS-style billing summary of a service or domain: registration date, first payment, recurring amount,
 * billing cycle, next due date, payment method and status. Read by components/billing-summary (admin + client).
 */
final class BillingSummary
{
    private const GATEWAYS = [
        'razorpay' => 'Razorpay (UPI / cards / net banking)',
        'stripe' => 'Card (Stripe)',
        'wallet' => 'Wallet',
        'manual' => 'Offline payment',
        'mass_pay' => 'Pay all',
        'test' => 'Test gateway',
    ];

    private const METHODS = ['whatsapp' => 'WhatsApp payment', 'bank' => 'bank transfer', 'upi' => 'UPI', 'cheque' => 'cheque', 'cash' => 'cash'];

    /**
     * @return array{registered: ?\Carbon\CarbonInterface, first_payment: ?float, recurring: float, currency: string,
     *               cycle: string, next_due: ?\Carbon\CarbonInterface, method: string, status: string, next_due_label: string}
     */
    public static function for(Service|Domain $record): array
    {
        $isService = $record instanceof Service;
        $item = InvoiceItem::query()
            ->where($isService ? 'service_id' : 'domain_id', $record->id)
            ->where('kind', $isService ? 'new_service' : 'new_domain')
            ->with('invoice:id,status')->oldest('id')->first();

        return [
            'registered' => $isService ? $record->created_at?->timezone('Asia/Kolkata') : ($record->registered_at ?? $record->created_at),
            'first_payment' => $record->first_payment_amount !== null ? (float) $record->first_payment_amount : null,
            'recurring' => (float) $record->recurring_amount,
            'currency' => $record->currency,
            'cycle' => $isService ? $record->cycleLabel() : 'Yearly',
            'next_due' => $isService ? $record->next_due_at : $record->expires_at,
            'next_due_label' => $isService ? 'Next due date' : 'Expiry / next due',
            'method' => self::method($item),
            'status' => $record->status,
        ];
    }

    private static function method(?InvoiceItem $item): string
    {
        if (! $item?->invoice) {
            return '–';
        }
        $payment = Payment::where('invoice_id', $item->invoice_id)->where('status', 'captured')->latest('id')->first(['gateway', 'payload']);
        if (! $payment) {
            return $item->invoice->status === 'cancelled' ? 'Invoice cancelled' : 'Not paid yet';
        }
        $label = self::GATEWAYS[$payment->gateway] ?? ucfirst($payment->gateway);
        $method = $payment->gateway === 'manual' ? (self::METHODS[$payment->payload['method'] ?? ''] ?? null) : null;

        return $method ? $label.': '.$method : $label;
    }
}
