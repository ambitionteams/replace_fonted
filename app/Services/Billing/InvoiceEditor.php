<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Service;
use App\Models\UsdtPayment;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Staff edit an invoice (owner 2026-12-30): descriptions, note, and while it is unpaid also amounts and the due date. The amounts
 * of a paid invoice never change. WHMCS invoices, combined payments and wallet invoices cannot be edited.
 */
class InvoiceEditor
{
    private const STATUSES = ['unpaid', 'paid', 'partially_refunded', 'refunded'];

    /** Lines whose amount staff may change (never a discount). */
    private const PRICED = ['new_service', 'renew_service', 'new_domain', 'renew_domain', 'upgrade_service', 'custom', 'quote'];

    public function __construct(private readonly TaxCalculator $tax, private readonly BillingService $billing) {}

    public static function canEdit(Invoice $invoice): bool
    {
        return $invoice->type === 'tax' && ! $invoice->legacy_whmcs_invoice_id && in_array($invoice->status, self::STATUSES, true);
    }

    public static function canPrice(Invoice $invoice, InvoiceItem $item): bool
    {
        return self::canEdit($invoice) && $invoice->status === 'unpaid' && in_array($item->kind, self::PRICED, true);
    }

    /**
     * Lines that still name the old domain (or, on an unpaid invoice, the old plan) of a service staff just changed.
     *
     * @return array<int, string> line id => proposed text
     */
    public function suggestions(Service $service, ?string $oldDomain, string $oldName): array
    {
        $domain = strcasecmp((string) $oldDomain, (string) $service->domain) !== 0 ? $service->domain : null;
        $name = $service->name();
        if (! $domain && $name === $oldName) {
            return [];
        }
        $items = InvoiceItem::with('invoice')->where('service_id', $service->id)->whereIn('kind', ['new_service', 'renew_service'])
            ->whereHas('invoice', fn ($q) => $q->where('type', 'tax')->whereNull('legacy_whmcs_invoice_id')->whereIn('status', self::STATUSES))
            ->latest('id')->limit(20)->get();
        $out = [];
        foreach ($items as $item) {
            $text = (string) $item->description;
            if ($item->invoice->status === 'unpaid' && ! isset($item->meta['to_plan'])) {
                $text = str_replace($oldName, $name, $text);
            }
            if ($domain && ! ($item->meta['setup'] ?? false)) {
                $text = $this->withDomain($text, (string) $oldDomain, $domain);
            }
            if ($text !== $item->description) {
                $out[$item->id] = mb_substr($text, 0, 255);
            }
        }

        return $out;
    }

    /** Opens the "change it on the invoice too?" popup on the service page when an invoice still has the old name (owner 2026-12-30). */
    public function offer(Service $service, ?string $oldDomain, ?string $oldName = null): void
    {
        $lines = $this->suggestions($service, $oldDomain, $oldName ?? $service->name());
        if ($lines !== [] && auth()->user()?->hasPermission('invoices.manage')) {
            session()->flash('invoice_lines', $lines);
        }
    }

    private function withDomain(string $text, string $old, string $new): string
    {
        if ($old !== '' && stripos($text, $old) !== false) {
            return str_ireplace($old, $new, $text);
        }
        $any = '~(?<= - | for )[a-z0-9-]+(?:\.[a-z0-9-]+)+~i';
        if (preg_match($any, $text)) {
            return (string) preg_replace_callback($any, fn () => $new, $text, 1);
        }

        // No domain on the line yet: it goes before a typed period.
        return (string) preg_replace_callback('~(\s*\(\d{1,2}/[^()]*\))?$~', fn ($m) => ' - '.$new.($m[1] ?? ''), $text, 1);
    }

    /** @param array<int, string> $texts line id => new description. @return int lines changed */
    public function reword(array $texts): int
    {
        return DB::transaction(function () use ($texts) {
            $changed = 0;
            foreach (InvoiceItem::with('invoice')->whereIn('id', array_keys($texts))->get() as $item) {
                $text = trim($texts[$item->id]);
                if (! $item->invoice || ! self::canEdit($item->invoice) || $text === '' || $text === $item->description) {
                    continue;
                }
                Audit::log('invoice.edited', $item->invoice, ['line' => $item->id, 'from' => $item->description, 'to' => $text]);
                $item->update(['description' => $text]);
                $changed++;
            }

            return $changed;
        });
    }

    /**
     * @param  array{lines?: array<int, array{description: string, amount?: mixed}>, due_at?: ?string, notes?: ?string}  $data
     */
    public function update(Invoice $invoice, array $data): bool
    {
        return DB::transaction(function () use ($invoice, $data) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if (! self::canEdit($invoice)) {
                throw ValidationException::withMessages(['lines' => 'This invoice can no longer be edited.'])->errorBag('edit');
            }
            $log = [];
            $repriced = false;
            foreach ($invoice->items()->get() as $item) {
                $line = $data['lines'][$item->id] ?? null;
                if (! $line) {
                    continue;
                }
                $was = $item->publicDescription();
                $text = trim((string) $line['description']);
                if ($text !== $was) {
                    // What staff type is printed as typed, dates included.
                    $item->fill(['description' => $text, 'meta' => ['typed' => true] + (array) $item->meta]);
                    $log[] = ['line' => $item->id, 'from' => $was, 'to' => $text];
                }
                $amount = isset($line['amount']) && $line['amount'] !== '' ? round((float) $line['amount'], 2) : null;
                if ($amount !== null && self::canPrice($invoice, $item) && abs($amount - (float) $item->amount) > 0.001) {
                    $log[] = ['line' => $item->id, 'amount_from' => (float) $item->amount, 'amount_to' => $amount];
                    // A renewal that also moves to a smaller plan sets the next price from its line: keep that price.
                    $item->fill(['meta' => (array) $item->meta + (isset($item->meta['to_plan']) ? ['recurring' => (float) $item->amount] : []), 'amount' => $amount]);
                    $repriced = true;
                }
                $item->save();
            }

            $notes = trim((string) ($data['notes'] ?? '')) ?: null;
            $invoice->notes = $notes;
            if ($invoice->status === 'unpaid' && filled($data['due_at'] ?? null)) {
                $invoice->due_at = $data['due_at'];
            }
            if ($repriced) {
                $t = $this->tax->compute((float) $invoice->items()->sum('amount'), ['type' => $invoice->tax_type, 'rate' => (float) $invoice->tax_rate, 'place_of_supply' => $invoice->place_of_supply]);
                if ($t['total'] <= 0) {
                    throw ValidationException::withMessages(['lines' => 'The total must be more than zero. Cancel the invoice instead.'])->errorBag('edit');
                }
                $log[] = ['total_from' => (float) $invoice->total, 'total_to' => $t['total']];
                $invoice->fill(['subtotal' => $t['subtotal'], 'cgst' => $t['cgst'], 'sgst' => $t['sgst'], 'igst' => $t['igst'], 'total' => $t['total']]);
            }
            foreach ($invoice->getDirty() as $field => $value) {
                if (in_array($field, ['notes', 'due_at'], true)) {
                    $log[] = [$field => $value];
                }
            }
            $invoice->save();
            if ($repriced) {
                // Anything opened for the old total is out of date: combined payments and waiting USDT requests.
                $this->billing->cancelMassPaysIncluding($invoice);
                UsdtPayment::where('invoice_id', $invoice->id)->where('status', 'waiting')->update(['status' => 'expired', 'expires_at' => now()]);
                if ($invoice->order && $invoice->order->invoices()->count() === 1) {
                    $invoice->order->update(['total' => $invoice->total]);
                }
            }
            if ($log !== []) {
                Audit::log('invoice.edited', $invoice, ['changes' => $log]);
            }

            return $log !== [];
        });
    }
}
