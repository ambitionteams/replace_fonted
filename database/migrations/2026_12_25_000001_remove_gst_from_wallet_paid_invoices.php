<?php

use App\Support\Audit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner 2026-12-25: an invoice paid from the wallet shows the full price and no GST. The first wallet invoices were written
 * with the GST taken out of the price (a "Wallet price" line). They get the new form: same total, same payment, no tax.
 * Invoices with a credit note are left alone. The old figures stay in the audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        $lines = DB::table('invoice_items')->where('kind', 'discount')->where('description', 'Wallet price: GST is included in the amount')->get();
        foreach ($lines as $line) {
            $invoice = DB::table('invoices')->find($line->invoice_id);
            if (! $invoice || DB::table('credit_notes')->where('invoice_id', $line->invoice_id)->exists()) {
                continue;
            }
            DB::transaction(function () use ($line, $invoice) {
                DB::table('invoice_items')->where('id', $line->id)->delete();
                DB::table('invoices')->where('id', $invoice->id)->update([
                    'subtotal' => $invoice->total, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'tax_type' => 'none', 'tax_rate' => 0,
                ]);
                Audit::log('invoice.wallet_no_gst', null, ['invoice_id' => $invoice->id, 'number' => $invoice->number, 'total' => $invoice->total, 'old_subtotal' => $invoice->subtotal,
                    'old_cgst' => $invoice->cgst, 'old_sgst' => $invoice->sgst, 'old_igst' => $invoice->igst, 'old_tax_type' => $invoice->tax_type]);
            });
        }
    }

    public function down(): void
    {
        // The old figures are in the audit log; nothing is rewritten.
    }
};
