<?php

namespace App\Services\Billing;

use App\Models\CreditNote;
use Illuminate\Support\Str;

/** Pure-PHP A4 PDF 1.4 generator for GST Credit Notes (zero external dependencies). */
class CreditNotePdf
{
    private const PAGE_W = 595.28;

    private const PAGE_H = 841.89;

    private const MARGIN_L = 42.0;

    private const MARGIN_R = 553.28;

    private string $stream = '';

    private float $y = 48.0;

    public function filename(CreditNote $creditNote): string
    {
        $slug = Str::slug($creditNote->number, '-');

        return ($slug !== '' ? $slug : 'credit-note-'.$creditNote->id).'.pdf';
    }

    public function render(CreditNote $creditNote): string
    {
        $creditNote->loadMissing('invoice', 'user', 'issuedBy');
        $invoice = $creditNote->invoice;
        $b = (array) ($invoice?->billing ?? $creditNote->user?->billingSnapshot() ?? []);

        $this->stream = '';
        $this->y = 48.0;

        $sellerGstin = (string) config('ambition.gstin', '');
        $sellerState = (string) config('billing.seller_state', '');
        $states = (array) config('billing.states', []);

        $this->text(self::MARGIN_L, $this->y, (string) (config('ambition.legal_name') ?: config('ambition.brand', 'AmbitionHost')), 15, true, [0.06, 0.09, 0.16]);
        $this->text(self::MARGIN_R, $this->y, 'GST CREDIT NOTE', 16, true, [0.15, 0.39, 0.92], 'right');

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

        $rightY = $this->y + 20;
        $this->text(self::MARGIN_R, $rightY, $creditNote->number, 11, true, [0.06, 0.09, 0.16], 'right');
        $rightY += 14;
        $this->text(self::MARGIN_R, $rightY, 'Issued: '.($creditNote->issued_at?->format('j M Y') ?? ''), 9.5, false, [0.28, 0.33, 0.41], 'right');
        $rightY += 13;
        if ($invoice) {
            $this->text(self::MARGIN_R, $rightY, 'Against Invoice: '.$invoice->displayNumber(), 9.5, true, [0.28, 0.33, 0.41], 'right');
            $rightY += 13;
            if ($invoice->place_of_supply) {
                $this->text(self::MARGIN_R, $rightY, 'Place of supply: '.$invoice->place_of_supply, 9.5, false, [0.28, 0.33, 0.41], 'right');
                $rightY += 13;
            }
        }

        $this->y = max($leftY, $rightY) + 10;
        $this->rule(self::MARGIN_L, $this->y, self::MARGIN_R);
        $this->y += 18;

        $this->text(self::MARGIN_L, $this->y, 'CREDITED TO', 8.5, true, [0.39, 0.45, 0.55]);
        $this->text(self::MARGIN_R, $this->y, 'REFUND METHOD', 8.5, true, [0.39, 0.45, 0.55], 'right');
        $this->y += 14;

        $primaryName = ! empty($b['company']) ? $b['company'] : ($b['name'] ?? $creditNote->user?->name ?? '');
        $this->text(self::MARGIN_L, $this->y, (string) $primaryName, 11, true, [0.06, 0.09, 0.16]);
        $this->text(self::MARGIN_R, $this->y, $creditNote->methodLabel(), 10, true, [0.06, 0.09, 0.16], 'right');
        $this->y += 14;

        if (! empty($b['gstin'])) {
            $this->text(self::MARGIN_L, $this->y, 'Client GSTIN: '.$b['gstin'], 9.5, true);
        }
        if ($creditNote->reference) {
            $this->text(self::MARGIN_R, $this->y, 'Ref: '.$creditNote->reference, 9.5, false, [0.28, 0.33, 0.41], 'right');
        }
        if (! empty($b['gstin']) || $creditNote->reference) {
            $this->y += 14;
        }
        if (! empty($b['email'])) {
            $this->text(self::MARGIN_L, $this->y, (string) $b['email'], 9.5);
            $this->y += 14;
        }

        $this->y += 12;
        $this->rect(self::MARGIN_L, $this->y, self::MARGIN_R - self::MARGIN_L, 22, [0.95, 0.97, 1.0]);
        $this->text(self::MARGIN_L + 8, $this->y + 15, 'Description / Reason', 9, true, [0.06, 0.09, 0.16]);
        $this->text(self::MARGIN_R - 8, $this->y + 15, 'Taxable credit', 9, true, [0.06, 0.09, 0.16], 'right');
        $this->y += 22;
        $this->rule(self::MARGIN_L, $this->y, self::MARGIN_R);

        $desc = 'Refund credit against '.($invoice?->displayNumber() ?? 'invoice').': '.$creditNote->reason;
        $lines = $this->wrap($desc, 64);
        $dy = $this->y + 15;
        foreach ($lines as $i => $line) {
            $this->text(self::MARGIN_L + 8, $dy, $line, 9.5, false, [0.06, 0.09, 0.16]);
            if ($i === 0) {
                $this->text(self::MARGIN_R - 8, $dy, $this->money($creditNote->subtotal, $creditNote->currency), 9.5, false, [0.06, 0.09, 0.16], 'right');
            }
            $dy += 14;
        }
        $this->y = $dy + 4;
        $this->rule(self::MARGIN_L, $this->y, self::MARGIN_R);
        $this->y += 20;

        $labelX = 365.0;
        $this->text($labelX, $this->y, 'Taxable credit', 9.5);
        $this->text(self::MARGIN_R - 8, $this->y, $this->money($creditNote->subtotal, $creditNote->currency), 9.5, false, [0.06, 0.09, 0.16], 'right');
        $this->y += 16;

        foreach ($creditNote->taxLines() as [$taxLabel, $taxAmount]) {
            $this->text($labelX, $this->y, (string) $taxLabel, 9.5);
            $this->text(self::MARGIN_R - 8, $this->y, $this->money($taxAmount, $creditNote->currency), 9.5, false, [0.06, 0.09, 0.16], 'right');
            $this->y += 16;
        }

        $this->rule($labelX, $this->y - 4, self::MARGIN_R);
        $this->y += 10;
        $this->text($labelX, $this->y, 'TOTAL CREDITED', 11, true, [0.06, 0.09, 0.16]);
        $this->text(self::MARGIN_R - 8, $this->y, $this->money($creditNote->total, $creditNote->currency), 11, true, [0.15, 0.39, 0.92], 'right');

        $this->text(self::MARGIN_L, 808, 'This is a computer-generated GST Credit Note. '.(string) config('ambition.brand', 'AmbitionHost'), 8.5, false, [0.45, 0.51, 0.60]);

        return $this->compilePdf();
    }

    private function money(float|string $amount, string $currency): string
    {
        return strtoupper($currency).' '.number_format((float) $amount, 2);
    }

    /** @return list<string> */
    private function wrap(string $text, int $width): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $this->ascii($text)) ?? '');

        return $text === '' ? [] : explode("\n", wordwrap($text, $width, "\n", true));
    }

    private function ascii(string $text): string
    {
        $replaced = strtr($text, ['₹' => 'INR ', '€' => 'EUR ', '£' => 'GBP ', '–' => '-', '—' => '-', '·' => '|', '’' => "'", '‘' => "'"]);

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
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [5 0 R] /Count 1 >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
            5 => sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents 6 0 R >>', self::PAGE_W, self::PAGE_H),
            6 => sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($this->stream), $this->stream),
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 7\n0000000000 65535 f \n";
        for ($i = 1; $i <= 6; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size 7 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        return $pdf;
    }
}
