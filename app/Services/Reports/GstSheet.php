<?php

namespace App\Services\Reports;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Whmcs\WhmcsImporter;
use App\Support\ErrorText;
use App\Support\WhmcsSync;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The monthly GST computation for the accountant (owner 2027-01-02, his own sheet): every invoice paid in the month with 18% GST
 * on it, one row each, by payment date. Read only.
 *
 * In the sheet: sales invoices (never "pay all" or wallet top-ups) with GST on them, also those whose payment was entered without a
 * transaction ID (his own sheet has them; $onlyWithId leaves them out). Everything else paid in the month is listed in `out` with
 * the reason, so nothing disappears silently.
 *
 * The day of a payment: WHMCS saves its own clock, so a WHMCS payment keeps the date WHMCS shows; ours is saved in UTC and read in IST.
 */
class GstSheet
{
    private const ZONE = 'Asia/Kolkata';

    /** WHMCS rounds the tax per line, so its total may differ a little from 18% of the whole. */
    private const ROUNDING = 0.05;

    public function __construct(private readonly WhmcsImporter $whmcs) {}

    /** "2026-12" => first day of the month; null when it is not a month up to today. */
    public static function month(mixed $month): ?Carbon
    {
        if (! is_string($month) || ! preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month)) {
            return null;
        }
        $start = Carbon::createFromFormat('!Y-m', $month);

        return $start->format('Y-m') <= now(self::ZONE)->format('Y-m') ? $start : null;
    }

    /** The last month that is over: the one the accountant needs. */
    public static function lastMonth(): Carbon
    {
        return Carbon::createFromFormat('!Y-m', now(self::ZONE)->startOfMonth()->subMonth()->format('Y-m'));
    }

    /**
     * @param  bool  $onlyWithId  leave out the GST invoices that are paid but have no transaction ID
     * @return array{rows: list<array<string, mixed>>, out: list<array<string, mixed>>, totals: array<string, array<string, float|int>>}
     */
    public function build(Carbon $month, bool $onlyWithId = false): array
    {
        $rows = $out = [];
        Invoice::billable()->whereIn('status', SalesReport::SOLD)->whereBetween('paid_at', self::around($month))
            ->with(['user', 'payments'])->orderBy('id')
            ->chunkById(500, function ($invoices) use ($month, $onlyWithId, &$rows, &$out) {
                foreach ($invoices as $invoice) {
                    $paid = self::paidOn($invoice);
                    if ($paid->format('Y-m') !== $month->format('Y-m')) {
                        continue;
                    }
                    $row = $this->row($invoice, $paid);
                    $reason = match (true) {
                        $row['tax'] <= 0 => $row['abroad'] ? 'No GST: client abroad' : 'No GST on this invoice',
                        $row['payment_id'] === '' && $onlyWithId => 'GST on the invoice, but no transaction ID',
                        default => null,
                    };
                    $reason === null ? $rows[] = $row : $out[] = $row + ['reason' => $reason];
                }
            });
        $order = fn ($a, $b) => [$a['paid'], $a['id']] <=> [$b['paid'], $b['id']];
        usort($rows, $order);
        usort($out, $order);

        $totals = [];
        foreach ($rows as $i => $row) {
            $rows[$i] = ['no' => $i + 1] + $row;
            $t = $totals[$row['currency']] ?? ['count' => 0, 'taxable' => 0.0, 'igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'total' => 0.0];
            $t['count']++;
            foreach (['taxable', 'igst', 'cgst', 'sgst', 'total'] as $key) {
                $t[$key] = round($t[$key] + $row[$key], 2);
            }
            $totals[$row['currency']] = $t;
        }

        return ['rows' => $rows, 'out' => $out, 'totals' => $totals];
    }

    /**
     * The three checks of the sheet. Each: ok (true / false / null = could not be done), title, text, lines (what to look at).
     *
     * @param  array{rows: list<array<string, mixed>>, out: list<array<string, mixed>>, totals: array<string, mixed>}  $sheet
     * @return list<array{ok: ?bool, title: string, text: string, lines: list<string>}>
     */
    public function checks(Carbon $month, array $sheet): array
    {
        return [$this->checkRows($sheet), $this->checkPayments($month, $sheet), $this->checkWhmcs($month, $sheet)];
    }

    /** 1. Every row adds up: 18% of the value, value + GST = bill, money received = bill, state known. */
    private function checkRows(array $sheet): array
    {
        $lines = [];
        $numbers = [];
        foreach ($sheet['rows'] as $row) {
            $numbers[] = $row['bill'];
            foreach ($row['notes'] as $note) {
                $lines[] = "Bill {$row['bill']}: {$note}";
            }
        }
        foreach (array_keys(array_filter(array_count_values(array_map('strval', $numbers)), fn ($n) => $n > 1)) as $twice) {
            $lines[] = "Bill {$twice} is in the sheet more than once.";
        }

        return ['ok' => $lines === [], 'title' => 'Each row adds up', 'lines' => $lines,
            'text' => $lines === [] ? 'GST is 18% of the value, value + GST is the bill, and the same amount was received, on every row.' : 'Look at these bills before you send the sheet.'];
    }

    /** 2. From the other side: every payment of the month with a transaction ID belongs to an invoice listed for this month. */
    private function checkPayments(Carbon $month, array $sheet): array
    {
        $known = array_flip(array_merge(array_column($sheet['rows'], 'id'), array_column($sheet['out'], 'id')));
        $lines = [];
        $seen = 0;
        Payment::query()->whereIn('status', ['captured', 'refunded'])
            ->where(fn ($q) => $q->whereBetween('created_at', self::around($month))->orWhereBetween('updated_at', self::around($month)))
            ->whereHas('invoice', fn ($q) => $q->where('type', 'tax')->where('status', '!=', 'cancelled')->whereRaw('(cgst + sgst + igst) > 0'))
            ->with('invoice')->orderBy('id')->chunkById(500, function ($payments) use ($month, $known, &$lines, &$seen) {
                foreach ($payments as $payment) {
                    if (self::receivedOn($payment)->format('Y-m') !== $month->format('Y-m')) {
                        continue;
                    }
                    $seen++;
                    if (! isset($known[$payment->invoice_id])) {
                        $invoice = $payment->invoice;
                        $lines[] = 'Bill '.$invoice->displayNumber().': '.$payment->currency.' '.number_format((float) $payment->amount, 2).' came in this month, but the invoice '
                            .($invoice->wasPaid() && $invoice->paid_at ? 'is marked paid on '.self::paidOn($invoice)->format('j M Y').'.' : 'is not fully paid yet.');
                    }
                }
            });

        return ['ok' => $lines === [], 'title' => 'Payments of the month', 'lines' => $lines,
            'text' => $lines === [] ? "All {$seen} payments on GST invoices received in this month are accounted for." : 'These payments belong to an invoice of another month or one still open.'];
    }

    /** 3. Next to WHMCS itself: the same paid GST invoices, dates and amounts. */
    private function checkWhmcs(Carbon $month, array $sheet): array
    {
        $title = 'Compared with WHMCS';
        $ours = [];
        foreach (array_merge($sheet['rows'], $sheet['out']) as $row) {
            if ($row['whmcs_id'] && ! $row['paid_here'] && $row['tax'] > 0) {
                $ours[(int) $row['whmcs_id']] = $row;
            }
        }
        if (WhmcsSync::closed()) {
            return ['ok' => null, 'title' => $title, 'text' => 'WHMCS is closed, so there is nothing to compare with any more.', 'lines' => []];
        }
        try {
            $theirs = $this->whmcs->source()->table('tblinvoices')
                ->where('datepaid', '>=', $month->format('Y-m-d 00:00:00'))->where('datepaid', '<', $month->copy()->addMonth()->format('Y-m-d 00:00:00'))
                ->whereIn(DB::raw('LOWER(status)'), ['paid', 'refunded'])->whereRaw('(tax + tax2) > 0')
                ->get(['id', 'subtotal', 'tax', 'tax2', 'datepaid'])->keyBy('id');
        } catch (Throwable $e) {
            return ['ok' => null, 'title' => $title, 'text' => 'WHMCS could not be read: '.Str::limit((string) preg_replace('/\s*\(Connection: .*$/s', '', ErrorText::of($e)), 200), 'lines' => []];
        }

        $lines = [];
        $elsewhere = Invoice::whereIn('legacy_whmcs_invoice_id', $theirs->keys()->diff(array_keys($ours))->all())->with('payments')->get()->keyBy('legacy_whmcs_invoice_id');
        foreach ($theirs as $id => $their) {
            $tax = round((float) $their->tax + (float) $their->tax2, 2);
            $our = $ours[$id] ?? null;
            if (! $our) {
                $here = $elsewhere[$id] ?? null;
                if ($here && self::paidHere($here)) {
                    continue; // paid on this website: our own payment date counts
                }
                $lines[] = "Invoice {$id}: paid in WHMCS on ".Carbon::parse($their->datepaid)->format('j M Y').', but '
                    .($here ? 'here it is '.($here->wasPaid() ? 'paid on '.self::paidOn($here)->format('j M Y').' or without GST' : $here->status).'.' : 'not imported here.');
            } elseif (abs($our['tax'] - $tax) > 0.001 || abs($our['taxable'] - (float) $their->subtotal) > 0.001) {
                $lines[] = "Invoice {$id}: WHMCS says value ".number_format((float) $their->subtotal, 2).' + GST '.number_format($tax, 2).', here '.number_format($our['taxable'], 2).' + '.number_format($our['tax'], 2).'.';
            } elseif (! str_starts_with((string) $their->datepaid, $our['date'])) {
                $lines[] = "Invoice {$id}: WHMCS says paid on ".Carbon::parse($their->datepaid)->format('j M Y').', here '.Carbon::parse($our['date'])->format('j M Y').'.';
            }
        }
        $extra = array_values(array_diff(array_keys($ours), $theirs->keys()->all()));
        $now = $extra === [] ? collect() : $this->whmcs->source()->table('tblinvoices')->whereIn('id', $extra)->get(['id', 'status', 'tax', 'tax2', 'datepaid'])->keyBy('id');
        foreach ($extra as $id) {
            $their = $now[$id] ?? null;
            $lines[] = "Invoice {$id}: paid here on ".Carbon::parse($ours[$id]['date'])->format('j M Y').', but in WHMCS it is now '.($their
                ? strtolower((string) $their->status).', GST '.number_format((float) $their->tax + (float) $their->tax2, 2).', payment date '.(substr((string) $their->datepaid, 0, 10) ?: 'none').'.'
                : 'gone (deleted or merged).');
        }

        return ['ok' => $lines === [], 'title' => $title, 'lines' => $lines,
            'text' => $lines === [] ? "All {$theirs->count()} GST invoices paid in WHMCS in this month are here with the same date and amount." : 'Run a WHMCS sync first, then look at what is left.'];
    }

    /** @return array<string, mixed> */
    private function row(Invoice $invoice, Carbon $paid): array
    {
        $billing = (array) $invoice->billing;
        $states = config('billing.states');
        $country = strtoupper((string) (($billing['country'] ?? null) ?: $invoice->user?->country ?: 'IN'));
        $code = (string) (($billing['state'] ?? null) ?: $invoice->user?->state);
        $state = $country === 'IN' ? ($states[$code] ?? '') : '';
        $gstin = strtoupper(trim((string) ($billing['gstin'] ?? '')));

        $taxable = round((float) $invoice->subtotal, 2);
        $tax = $invoice->taxTotal();
        $local = $state !== '' && $code === (string) config('billing.seller_state');
        // The importer cannot know CGST + SGST from IGST, so the split is worked out from the state, like "Local" and "Central".
        $cgst = $local ? round($tax / 2, 2) : 0.0;
        $sgst = $local ? round($tax - $cgst, 2) : 0.0;

        $received = $invoice->payments->whereIn('status', ['captured', 'refunded']);
        $id = (string) $received->map(fn (Payment $p) => trim($p->reference()))->first(fn (string $r) => $r !== '');
        $credit = $invoice->legacy_whmcs_invoice_id ? $invoice->creditApplied() : 0.0;
        $money = round((float) $received->sum('amount'), 2);
        $rate = (float) config('billing.gst_rate');

        $notes = $tax <= 0 ? [] : array_values(array_filter([
            abs($tax - $taxable * $rate / 100) > self::ROUNDING ? 'GST '.number_format($tax, 2)." is not {$rate}% of ".number_format($taxable, 2).'.' : null,
            abs($money - (float) $invoice->total) > 0.01 ? 'received '.number_format($money, 2).', to pay '.number_format((float) $invoice->total, 2).'.' : null,
            $credit > 0 ? number_format($credit, 2).' of it was paid with WHMCS credit.' : null,
            $state === '' ? 'no Indian state on the client\'s address.' : null,
            $gstin !== '' && $state !== '' && ! str_starts_with($gstin, $code) ? "the GSTIN belongs to another state than {$state}." : null,
            $invoice->currency !== 'INR' ? "paid in {$invoice->currency}, not INR." : null,
            $invoice->status !== 'paid' ? 'refunded later ('.str_replace('_', ' ', $invoice->status).').' : null,
        ]));

        return [
            'id' => $invoice->id, 'whmcs_id' => $invoice->legacy_whmcs_invoice_id, 'paid_here' => self::paidHere($invoice),
            'paid' => $paid->format('Y-m-d H:i:s'), 'date' => $paid->format('Y-m-d'), 'bill' => $invoice->displayNumber(),
            'state' => $state, 'name' => trim((string) (($billing['name'] ?? null) ?: $invoice->user?->name)), 'gstin' => $gstin,
            'rate' => $rate, 'sale' => $local ? 'Local' : 'Central',
            'taxable' => $taxable, 'igst' => $local ? 0.0 : $tax, 'cgst' => $cgst, 'sgst' => $sgst, 'tax' => $tax,
            'total' => round($taxable + $tax, 2), 'currency' => $invoice->currency, 'payment_id' => $id, 'abroad' => $country !== 'IN', 'notes' => $notes,
        ];
    }

    /** A WHMCS invoice that was paid on this website (Razorpay here, wallet, staff). */
    private static function paidHere(Invoice $invoice): bool
    {
        return ! $invoice->legacy_whmcs_invoice_id || $invoice->payments->contains(fn (Payment $p) => $p->gateway !== 'whmcs' && $p->status === 'captured');
    }

    private static function paidOn(Invoice $invoice): Carbon
    {
        return self::paidHere($invoice) ? $invoice->paid_at->copy()->timezone(self::ZONE) : $invoice->paid_at->copy();
    }

    private static function receivedOn(Payment $payment): Carbon
    {
        return $payment->gateway === 'whmcs' ? $payment->created_at->copy() : $payment->updated_at->copy()->timezone(self::ZONE);
    }

    /** The month with a day on each side: which month a payment belongs to is decided per row. */
    private static function around(Carbon $month): array
    {
        return [$month->copy()->subDay(), $month->copy()->addMonth()->addDay()];
    }
}
