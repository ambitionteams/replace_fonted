<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use Illuminate\Support\Str;

/**
 * Pure-PHP A4 PDF 1.4 generator for Indian GST Tax Invoices & Proforma Invoices (zero external dependencies).
 * Produces crisp Helvetica A4 sheets with seller/client GSTIN, Place of Supply, CGST/SGST/IGST breakdown (no SAC column: owner 2026-12-15),
 * LUT export note, and captured payment references.
 */
class InvoicePdf
{
    private const PAGE_W = 595.28;

    private const PAGE_H = 841.89;

    private const MARGIN_L = 42.0;

    private const MARGIN_R = 553.28;

    /** @var list<string> */
    private array $pages = [];

    private string $stream = '';

    private float $y = 48.0;

    public function filename(Invoice $invoice): string
    {
        $slug = Str::slug($invoice->displayNumber(), '-');

        return ($slug !== '' ? $slug : 'invoice-'.$invoice->id).'.pdf';
    }

    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing('items', 'payments', 'user', 'order', 'topUp');

        $this->pages = [];
        $this->newPage();

        $b = (array) $invoice->billing;
        $sellerGstin = (string) config('ambition.gstin', '');
        $sellerState = (string) config('billing.seller_state', '');
        $states = (array) config('billing.states', []);
        $title = ! $invoice->isPaid() ? 'PROFORMA INVOICE' : ($sellerGstin !== '' && ! $invoice->withoutTax() ? 'TAX INVOICE' : 'INVOICE');

        // Header: Left seller identity, Right invoice block
        $this->text(self::MARGIN_L, $this->y, (string) (config('ambition.legal_name') ?: config('ambition.brand', 'AmbitionHost')), 15, true, [0.06, 0.09, 0.16]);
        $this->text(self::MARGIN_R, $this->y, $title, 16, true, [0.15, 0.39, 0.92], 'right');

        $leftY = $this->y + 18;
        foreach ($this->wrap((string) config('ambition.address', ''), 46) as $line) {
            $this->text(self::MARGIN_L, $leftY, $line, 9.5);
            $leftY += 13;
        }
        if ($sellerGstin !== '') {
            $this->text(self::MARGIN_L, $leftY, 'GSTIN: '.$sellerGstin, 9.5, true);
            $leftY += 13;
        }
        if ($sellerState !== '' && isset($states[$sellerState])) {
            $this->text(self::MARGIN_L, $leftY, 'State: '.$states[$sellerState].' ('.$sellerState.')', 9.5);
            $leftY += 13;
        }
        if ($supportEmail = (string) config('ambition.contact.support_email', '')) {
            $this->text(self::MARGIN_L, $leftY, $supportEmail, 9.5);
            $leftY += 13;
        }

        $rightY = $this->y + 20;
        $this->text(self::MARGIN_R, $rightY, $invoice->displayNumber(), 11, true, [0.06, 0.09, 0.16], 'right');
        $rightY += 14;
        $this->text(self::MARGIN_R, $rightY, 'Status: '.strtoupper((string) $invoice->status), 9.5, true, [0.28, 0.33, 0.41], 'right');
        $rightY += 13;
        $this->text(self::MARGIN_R, $rightY, 'Issued: '.($invoice->paid_at ?? $invoice->created_at)?->format('j M Y'), 9.5, false, [0.28, 0.33, 0.41], 'right');
        $rightY += 13;
        if (! $invoice->isPaid() && $invoice->due_at) {
            $this->text(self::MARGIN_R, $rightY, 'Due: '.$invoice->due_at->format('j M Y'), 9.5, false, [0.28, 0.33, 0.41], 'right');
            $rightY += 13;
        }
        if ($invoice->place_of_supply && ! $invoice->withoutTax()) {
            $this->text(self::MARGIN_R, $rightY, 'Place of supply: '.$invoice->place_of_supply, 9.5, false, [0.28, 0.33, 0.41], 'right');
            $rightY += 13;
        }
        if (! $invoice->withoutTax()) {
            $this->text(self::MARGIN_R, $rightY, 'Reverse charge: No', 9.5, false, [0.28, 0.33, 0.41], 'right');
            $rightY += 13;
        }

        $this->y = max($leftY, $rightY) + 10;
        $this->rule(self::MARGIN_L, $this->y, self::MARGIN_R);
        $this->y += 18;

        // Billed to + Order info
        $this->text(self::MARGIN_L, $this->y, 'BILLED TO', 8.5, true, [0.39, 0.45, 0.55]);
        if ($invoice->order) {
            $this->text(self::MARGIN_R, $this->y, 'ORDER', 8.5, true, [0.39, 0.45, 0.55], 'right');
            $this->text(self::MARGIN_R, $this->y + 14, $invoice->order->number, 10, true, [0.06, 0.09, 0.16], 'right');
        }
        $this->y += 14;

        $primaryName = ! empty($b['company']) ? $b['company'] : ($b['name'] ?? $invoice->user?->name ?? '');
        $this->text(self::MARGIN_L, $this->y, (string) $primaryName, 11, true, [0.06, 0.09, 0.16]);
        $this->y += 14;
        if (! empty($b['company']) && ! empty($b['name'])) {
            $this->text(self::MARGIN_L, $this->y, (string) $b['name'], 9.5);
            $this->y += 13;
        }
        foreach ((array) ($b['address'] ?? []) as $addrLine) {
            foreach ($this->wrap((string) $addrLine, 54) as $wLine) {
                $this->text(self::MARGIN_L, $this->y, $wLine, 9.5);
                $this->y += 13;
            }
        }
        if (! empty($b['gstin'])) {
            $this->text(self::MARGIN_L, $this->y, 'Client GSTIN: '.$b['gstin'], 9.5, true);
            $this->y += 13;
        }
        if (! empty($b['tax_id'])) {
            $this->text(self::MARGIN_L, $this->y, 'Tax ID: '.$b['tax_id'], 9.5);
            $this->y += 13;
        }
        if (! empty($b['email'])) {
            $this->text(self::MARGIN_L, $this->y, (string) $b['email'], 9.5);
            $this->y += 13;
        }
        $clientNo = $b['client_number'] ?? $invoice->user?->client_number;
        if ($clientNo) {
            $this->text(self::MARGIN_L, $this->y, 'Client #'.$clientNo, 9.5);
            $this->y += 13;
        }

        $this->y += 12;
        $this->drawTableHeader($invoice);

        foreach ($invoice->billedItems() as $idx => $item) {
            $descLines = $this->wrap($item->publicDescription(), 72);
            $rowHeight = max(20.0, count($descLines) * 13.0 + 8.0);
            if ($this->y + $rowHeight > 740) {
                $this->newPage();
                $this->drawTableHeader($invoice);
            }

            $this->text(self::MARGIN_L + 6, $this->y + 13, (string) ($idx + 1), 9.5);
            $dy = $this->y + 13;
            foreach ($descLines as $dLine) {
                $this->text(self::MARGIN_L + 32, $dy, $dLine, 9.5, false, [0.06, 0.09, 0.16]);
                $dy += 13;
            }
            $this->text(self::MARGIN_R - 6, $this->y + 13, $this->money($item->amount, $invoice->currency), 9.5, false, [0.06, 0.09, 0.16], 'right');

            $this->y += $rowHeight;
            $this->rule(self::MARGIN_L, $this->y, self::MARGIN_R, [0.89, 0.91, 0.95]);
        }

        // Totals section
        $taxLines = $invoice->taxLines();
        $needed = 90 + count($taxLines) * 16;
        if ($this->y + $needed > 780) {
            $this->newPage();
        }
        $this->y += 18;

        $summaryLeft = self::MARGIN_L;
        $summaryY = $this->y;
        if ($invoice->tax_type === 'export') {
            $lut = config('billing.lut_arn') ? ' LUT ARN '.config('billing.lut_arn').'.' : '';
            foreach ($this->wrap('Supply meant for export of services under LUT without payment of integrated tax.'.$lut, 44) as $lLine) {
                $this->text($summaryLeft, $summaryY, $lLine, 8.5, false, [0.28, 0.33, 0.41]);
                $summaryY += 12;
            }
        }

        $labelX = 370.0;
        $totY = $this->y;
        $this->text($labelX, $totY, $invoice->withoutTax() ? 'Subtotal' : 'Taxable value', 9.5);
        $this->text(self::MARGIN_R - 6, $totY, $this->money($invoice->subtotal, $invoice->currency), 9.5, false, [0.06, 0.09, 0.16], 'right');
        $totY += 16;

        foreach ($taxLines as [$taxLabel, $taxAmount]) {
            $this->text($labelX, $totY, (string) $taxLabel, 9.5);
            $this->text(self::MARGIN_R - 6, $totY, $this->money($taxAmount, $invoice->currency), 9.5, false, [0.06, 0.09, 0.16], 'right');
            $totY += 16;
        }

        $this->rule($labelX, $totY - 4, self::MARGIN_R);
        $totY += 10;
        $this->text($labelX, $totY, 'TOTAL', 11, true, [0.06, 0.09, 0.16]);
        $this->text(self::MARGIN_R - 6, $totY, $this->money($invoice->total, $invoice->currency), 11, true, [0.15, 0.39, 0.92], 'right');
        $totY += 18;

        $fromWallet = (float) $invoice->payments->where('status', 'captured')->where('gateway', 'wallet')->sum('amount');
        if ($fromWallet > 0) {
            $this->text($labelX, $totY, 'Paid from wallet', 9.5, true, [0.02, 0.47, 0.34]);
            $this->text(self::MARGIN_R - 6, $totY, $this->money($fromWallet, $invoice->currency), 9.5, true, [0.02, 0.47, 0.34], 'right');
            $totY += 16;
        }

        $this->y = max($summaryY, $totY) + 12;

        // Captured payments
        $captured = $invoice->payments->where('status', 'captured');
        if ($captured->isNotEmpty()) {
            if ($this->y + 40 > 780) {
                $this->newPage();
            }
            $this->text(self::MARGIN_L, $this->y, 'PAYMENTS RECEIVED', 8.5, true, [0.39, 0.45, 0.55]);
            $this->y += 14;
            foreach ($captured as $p) {
                $line = strtoupper((string) $p->gateway).' · Ref '.($p->gateway_payment_id ?: $p->id).' · '.$this->money($p->amount, $p->currency).' · '.($p->created_at?->format('j M Y') ?? '');
                $this->text(self::MARGIN_L, $this->y, $line, 9.0);
                $this->y += 13;
            }
        }

        if ($t = $invoice->topUp) {
            $this->text(self::MARGIN_L, $this->y, 'PAYMENT RECEIVED', 8.5, true, [0.39, 0.45, 0.55]);
            $this->text(self::MARGIN_L, $this->y + 14, (\App\Models\WalletTransaction::METHODS[$t->method] ?? 'Payment').' · '.$t->created_at->timezone('Asia/Kolkata')->format('j M Y, H:i').' IST', 9.0);
            $this->y += 27;
            foreach ($this->wrap('Transaction ID: '.$t->reference, 100) as $line) {
                $this->text(self::MARGIN_L, $this->y, $line, 9.0);
                $this->y += 13;
            }
        }

        // Footer on final page
        $this->text(self::MARGIN_L, 808, 'This is a computer-generated invoice. '.(string) config('ambition.brand', 'AmbitionHost'), 8.5, false, [0.45, 0.51, 0.60]);

        $this->pages[] = $this->stream;

        return $this->compilePdf();
    }

    private function newPage(): void
    {
        if ($this->stream !== '') {
            $this->pages[] = $this->stream;
        }
        $this->stream = '';
        $this->y = 48.0;
    }

    private function drawTableHeader(Invoice $invoice): void
    {
        $this->rect(self::MARGIN_L, $this->y, self::MARGIN_R - self::MARGIN_L, 22, [0.95, 0.97, 1.0]);
        $this->text(self::MARGIN_L + 6, $this->y + 15, '#', 9, true, [0.06, 0.09, 0.16]);
        $this->text(self::MARGIN_L + 32, $this->y + 15, 'Description', 9, true, [0.06, 0.09, 0.16]);
        $this->text(self::MARGIN_R - 6, $this->y + 15, $invoice->withoutTax() ? 'Amount' : 'Taxable value', 9, true, [0.06, 0.09, 0.16], 'right');
        $this->y += 22;
        $this->rule(self::MARGIN_L, $this->y, self::MARGIN_R);
    }

    private function money(float|string $amount, string $currency): string
    {
        return strtoupper($currency).' '.number_format((float) $amount, 2);
    }

    /** @return list<string> */
    private function wrap(string $text, int $width): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $this->ascii($text)) ?? '');
        if ($text === '') {
            return [];
        }

        return explode("\n", wordwrap($text, $width, "\n", true));
    }

    /** Normalizes non-WinAnsi glyphs safely so built-in Helvetica never renders garbled bytes. */
    private function ascii(string $text): string
    {
        $replaced = strtr($text, [
            '₹' => 'INR ',
            '€' => 'EUR ',
            '£' => 'GBP ',
            '–' => '-',
            '—' => '-',
            '·' => '|',
            '•' => '-',
            '−' => '-',
            '’' => "'",
            '‘' => "'",
            '“' => '"',
            '”' => '"',
        ]);

        return (string) preg_replace('/[^\x20-\x7E]/', ' ', $replaced);
    }

    /** @param array{0:float, 1:float, 2:float} $rgb */
    private function text(float $x, float $topY, string $text, float $size = 10, bool $bold = false, array $rgb = [0.22, 0.27, 0.35], string $align = 'left'): void
    {
        $clean = $this->ascii($text);
        if ($align === 'right') {
            $approxWidth = strlen($clean) * $size * ($bold ? 0.54 : 0.50);
            $x = max(self::MARGIN_L, $x - $approxWidth);
        }
        $pdfY = self::PAGE_H - $topY;
        $font = $bold ? 'F2' : 'F1';
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);
        $this->stream .= sprintf("BT /%s %.2F Tf %.3F %.3F %.3F rg %.2F %.2F Td (%s) Tj ET\n", $font, $size, $rgb[0], $rgb[1], $rgb[2], $x, $pdfY, $escaped);
    }

    /** @param array{0:float, 1:float, 2:float} $rgb */
    private function rule(float $x1, float $topY, float $x2, array $rgb = [0.80, 0.85, 0.93]): void
    {
        $pdfY = self::PAGE_H - $topY;
        $this->stream .= sprintf("q %.3F %.3F %.3F RG 0.7 w %.2F %.2F m %.2F %.2F l S Q\n", $rgb[0], $rgb[1], $rgb[2], $x1, $pdfY, $x2, $pdfY);
    }

    /** @param array{0:float, 1:float, 2:float} $rgb */
    private function rect(float $x, float $topY, float $w, float $h, array $rgb): void
    {
        $pdfY = self::PAGE_H - ($topY + $h);
        $this->stream .= sprintf("q %.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f Q\n", $rgb[0], $rgb[1], $rgb[2], $x, $pdfY, $w, $h);
    }

    private function compilePdf(): string
    {
        // Object layout:
        // 1: Catalog, 2: Pages, 3: F1 Helvetica, 4: F2 Helvetica-Bold,
        // then per page: (Page obj, Content stream obj).
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';

        $pageRefs = [];
        $nextId = 5;
        foreach ($this->pages as $content) {
            $pageId = $nextId++;
            $streamId = $nextId++;
            $pageRefs[] = "{$pageId} 0 R";
            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                self::PAGE_W,
                self::PAGE_H,
                $streamId
            );
            $objects[$streamId] = sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($content), $content);
        }

        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $pageRefs).'] /Count '.count($pageRefs).' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }
}
