<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use Illuminate\Support\Str;

/**
 * Pure-PHP A4 PDF of an invoice, without any package. The layout follows the owner's WHMCS invoice (2026-12-30): logo, status
 * ribbon, seller, grey number box, "Invoiced to", items, totals, transactions, on one page. Who it comes from and which tax
 * lines it shows is decided by Invoice::isGst(). The same layout for the browser: resources/views/invoices/document.blade.php.
 */
class InvoicePdf
{
    private const PAGE_W = 595.28;

    private const PAGE_H = 841.89;

    private const L = 42.0;

    private const R = 553.28;

    private const BOTTOM = 790.0;

    /** Left edge of the amount column. */
    private const SPLIT = 443.0;

    private const INK = [0.06, 0.09, 0.16];

    private const SOFT = [0.28, 0.33, 0.41];

    private const LINE = [0.80, 0.84, 0.90];

    private const BOX = [0.945, 0.955, 0.97];

    /** Advance widths of Helvetica and Helvetica-Bold for the characters 32 to 126 (Adobe font metrics). */
    private const WIDTHS = [
        'F1' => [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584],
        'F2' => [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584],
    ];

    /** @var list<string> */
    private array $pages = [];

    private string $stream = '';

    private float $y = 0.0;

    public function filename(Invoice $invoice): string
    {
        $slug = Str::slug(str_replace('/', '-', $invoice->heading()), '-');

        return ($slug !== '' ? $slug : 'invoice-'.$invoice->id).'.pdf';
    }

    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing('items', 'payments', 'user', 'order', 'topUp');
        $this->pages = [];
        $this->stream = '';
        $currency = $invoice->currency;
        $gst = $invoice->isGst();

        $this->logo(self::L, 58);
        $this->ribbon($invoice);

        // Seller, on the right under the ribbon
        $seller = $invoice->seller();
        $y = 128.0;
        $this->text(self::R, $y, $seller['name'], 13, true, self::INK, 'right');
        $y += 14;
        foreach ($seller['lines'] as $line) {
            foreach ($this->wrap($line, 230, 9.5) as $part) {
                $this->text(self::R, $y, $part, 9.5, false, self::SOFT, 'right');
                $y += 12.5;
            }
        }
        if ($seller['gstin']) {
            $this->text(self::R, $y, 'GSTIN: '.$seller['gstin'], 9.5, true, self::INK, 'right');
            $y += 12.5;
        }
        if ($seller['state']) {
            $this->text(self::R, $y, 'State: '.$seller['state'], 9.5, false, self::SOFT, 'right');
            $y += 12.5;
        }

        // Number and dates
        $this->y = max(186.0, $y + 4);
        $rows = ['Invoice Date: '.$invoice->issuedOn()?->format('l, F jS, Y')];
        if (! $invoice->isTopUp() && $invoice->due_at) {
            $rows[] = 'Due Date: '.$invoice->due_at->format('l, F jS, Y');
        }
        $side = array_filter([
            $gst && $invoice->place_of_supply ? 'Place of supply: '.$invoice->place_of_supply : null,
            $gst ? 'Reverse charge: No' : null,
            $invoice->order ? 'Order: '.$invoice->order->number : null,
        ]);
        $height = 28 + 15 * max(count($rows), count($side) - 1) + 4;
        $this->rect(self::L, $this->y, self::R - self::L, $height, self::BOX);
        $this->text(self::L + 8, $this->y + 21, $invoice->heading(), 15, true, self::INK);
        foreach ($rows as $i => $row) {
            $this->text(self::L + 8, $this->y + 38 + $i * 15, $row, 10, false, self::SOFT);
        }
        foreach (array_values($side) as $i => $row) {
            $this->text(self::R - 8, $this->y + 20 + $i * 15, $row, 9.5, false, self::SOFT, 'right');
        }
        $this->y += $height + 26;

        $this->client($invoice);
        $this->items($invoice, $gst);
        $this->transactions($invoice);

        $note = $invoice->isTopUp() ? 'Funds added to the wallet, ready to pay orders and renewals.' : null;
        if ($gst && ! $invoice->wasPaid()) {
            $note = 'The GST invoice with its number is issued when the payment is received.';
        }
        $this->y += 22;
        foreach (array_filter([$note, 'This is a computer-generated invoice and needs no signature.', 'PDF generated on '.now('Asia/Kolkata')->format('l, F jS, Y')]) as $line) {
            $this->room(13);
            $this->text((self::L + self::R) / 2, $this->y, $line, 8.5, false, self::SOFT, 'center');
            $this->y += 12;
        }
        $this->pages[] = $this->stream;

        return $this->compilePdf();
    }

    private function client(Invoice $invoice): void
    {
        $b = (array) $invoice->billing;
        $clientNo = $b['client_number'] ?? $invoice->user?->client_number;
        $this->text(self::L, $this->y, 'Invoiced To', 11, true, self::INK);
        $this->y += 14;
        $lines = [
            [($b['company'] ?? null) ?: ($b['name'] ?? $invoice->user?->name ?? ''), true],
            [($b['company'] ?? null) ? ($b['name'] ?? '') : '', false],
            ...array_map(fn ($line) => [(string) $line, false], (array) ($b['address'] ?? [])),
            [($b['gstin'] ?? null) ? 'GSTIN: '.$b['gstin'] : '', true],
            [($b['tax_id'] ?? null) ? 'Tax ID: '.$b['tax_id'] : '', false],
            [(string) ($b['email'] ?? ''), false],
            [$clientNo ? 'Client #'.$clientNo : '', false],
        ];
        foreach ($lines as [$line, $bold]) {
            foreach ($this->wrap((string) $line, 330, 9.5) as $part) {
                $this->text(self::L, $this->y, $part, 9.5, $bold, $bold ? self::INK : self::SOFT);
                $this->y += 12.5;
            }
        }
        $this->y += 12;
    }

    private function items(Invoice $invoice, bool $gst): void
    {
        $currency = $invoice->currency;
        $head = fn () => $this->row([['Description', self::L, self::SPLIT, 'center'], ['Total', self::SPLIT, self::R, 'center']], 19, true, true);
        $head();
        foreach ($invoice->billedItems() as $item) {
            $lines = $this->wrap($item->publicDescription(), self::SPLIT - self::L - 14, 9.5);
            $height = max(1, count($lines)) * 12.5 + 8;
            if ($this->room($height)) {
                $head();
            }
            $top = $this->y;
            foreach ($lines as $i => $line) {
                $this->text(self::L + 6, $top + 14 + $i * 12.5, $line, 9.5, false, self::INK);
            }
            $this->money((self::SPLIT + self::R) / 2, $top + 14, (float) $item->amount, $currency, 9.5, false, 'center');
            $this->frame($top, $height, [self::L, self::SPLIT, self::R]);
            $this->y += $height;
        }

        $wallet = (float) $invoice->payments->where('status', 'captured')->where('gateway', 'wallet')->sum('amount');
        $totals = [[$gst ? 'Taxable value' : 'Sub Total', (float) $invoice->subtotal], ...$invoice->taxLines()];
        if (! $invoice->isTopUp() && $wallet <= 0) {
            $totals[] = ['Credit', $invoice->creditApplied()];
        }
        $totals[] = ['Total', (float) $invoice->total];
        if ($wallet > 0) {
            $totals[] = ['Paid from wallet', $wallet];
        }
        $this->room(count($totals) * 18 + 6);
        foreach ($totals as [$label, $amount]) {
            $this->totalRow($label, $amount, $currency);
        }
        if ($invoice->tax_type === 'export' && $gst) {
            $this->y += 14;
            $this->text(self::L, $this->y, 'Export of services under LUT without payment of integrated tax.', 8.5);
        }
        $this->y += 30;
    }

    private function transactions(Invoice $invoice): void
    {
        $rows = $invoice->transactions();
        if ($rows === []) {
            if (! $invoice->wasPaid()) {
                $this->y -= 30;
                $this->totalRow('Balance', $invoice->balance(), $invoice->currency);
                $this->y += 12;
            }

            return;
        }
        $this->room(80);
        $this->text(self::L, $this->y, 'Transactions', 12, true, self::INK);
        $this->y += 10;
        $x = [self::L, 172.0, 268.0, self::SPLIT, self::R];
        $this->row([['Transaction Date', $x[0], $x[1], 'center'], ['Gateway', $x[1], $x[2], 'center'], ['Transaction ID', $x[2], $x[3], 'center'], ['Amount', $x[3], $x[4], 'center']], 19, true, true);
        foreach ($rows as $row) {
            $cells = [$this->wrap($row['date'], 118, 9), $this->wrap($row['gateway'], 86, 9), $this->wrap($row['id'], 165, 9)];
            $height = max(1, ...array_map('count', $cells)) * 12 + 8;
            $this->room($height);
            $top = $this->y;
            foreach ($cells as $c => $lines) {
                foreach ($lines as $i => $line) {
                    $this->text(($x[$c] + $x[$c + 1]) / 2, $top + 14 + $i * 12, $line, 9, false, self::INK, 'center');
                }
            }
            $this->money(($x[3] + $x[4]) / 2, $top + 14, $row['amount'], $invoice->currency, 9.5, false, 'center');
            $this->frame($top, $height, $x);
            $this->y += $height;
        }
        $this->totalRow('Balance', $invoice->balance(), $invoice->currency);
    }

    private function totalRow(string $label, float $amount, string $currency): void
    {
        $this->rect(self::L, $this->y, self::R - self::L, 18, self::BOX);
        $this->text(self::SPLIT - 6, $this->y + 12.5, $label, 9.5, true, self::INK, 'right');
        $this->money((self::SPLIT + self::R) / 2, $this->y + 12.5, $amount, $currency, 9.5, true, 'center');
        $this->frame($this->y, 18, [self::L, self::SPLIT, self::R]);
        $this->y += 18;
    }

    /** @param list<array{0: string, 1: float, 2: float, 3: string}> $cells text, left, right, align */
    private function row(array $cells, float $height, bool $bold, bool $fill): void
    {
        if ($fill) {
            $this->rect(self::L, $this->y, self::R - self::L, $height, self::BOX);
        }
        foreach ($cells as [$text, $left, $right]) {
            $this->text(($left + $right) / 2, $this->y + 13, $text, 9.5, $bold, self::INK, 'center');
        }
        $this->frame($this->y, $height, [...array_column($cells, 1), self::R]);
        $this->y += $height;
    }

    /** Starts a new page when $height does not fit any more. */
    private function room(float $height): bool
    {
        if ($this->y + $height <= self::BOTTOM) {
            return false;
        }
        $this->pages[] = $this->stream;
        $this->stream = '';
        $this->y = 48.0;

        return true;
    }

    /** The brand mark of the website (components/logo): rising bars and the name, the last "o" of the first word as a target. */
    private function logo(float $x, float $top): void
    {
        $brand = (string) config('ambition.brand', 'AmbitionHost');
        $blue = [0.145, 0.388, 0.922];
        $indigo = [0.310, 0.275, 0.898];
        $h = 34.0;
        foreach ([[0, 18, $blue], [8, 12, [0.20, 0.35, 0.915]], [16, 6, [0.255, 0.31, 0.905]], [24, 0, $indigo]] as [$bx, $by, $rgb]) {
            $this->rect($x + $bx * $h / 30, $top + $by * $h / 30, 5.5 * $h / 30, (30 - $by) * $h / 30, $rgb);
        }
        [$first, $last] = preg_match('/^(\S+?)([A-Z][a-z0-9]+)$/', $brand, $m) ? [$m[1], $m[2]] : [$brand, ''];
        $cx = $x + $h + 5;
        $base = $top + $h - 2;
        $size = 27.0;
        $o = strrpos($first, 'o');
        $parts = $o === false ? [[$first, $blue]] : [[substr($first, 0, $o), $blue], [null, null], [substr($first, $o + 1), $indigo]];
        foreach ([...$parts, [$last, [0.58, 0.64, 0.72]]] as [$word, $rgb]) {
            if ($word === null) {
                $r = 6.9;
                $this->circle($cx + $r + 1, $base - $r, $r - 1, $blue, 2.1);
                $this->circle($cx + $r + 1, $base - $r, 3.1, $indigo, 1.7);
                $this->circle($cx + $r + 1, $base - $r, 1.3, [0.882, 0.114, 0.282], null);
                $this->line($cx + $r + 1, $base - $r, $cx + 2 * $r + 1, $base - 2 * $r - 0.5, [0.706, 0.325, 0.035], 1.2);
                $cx += 2 * $r + 2.5;
            } elseif ($word !== '') {
                $this->text($cx, $base, $word, $size, true, $rgb);
                $cx += $this->width($this->ascii($word), $size, true);
            }
        }
    }

    /** PAID / UNPAID band across the top right corner. */
    private function ribbon(Invoice $invoice): void
    {
        [$label, $rgb] = match ($invoice->status) {
            'paid' => ['PAID', [0.016, 0.471, 0.341]],
            'unpaid' => ['UNPAID', [0.725, 0.110, 0.110]],
            'refunded', 'partially_refunded' => ['REFUNDED', self::SOFT],
            default => [strtoupper((string) $invoice->status), self::SOFT],
        };
        $w = self::PAGE_W;
        $h = self::PAGE_H;
        $this->stream .= sprintf("q %.3F %.3F %.3F rg %.2F %.2F m %.2F %.2F l %.2F %.2F l %.2F %.2F l f Q\n", ...[...$rgb, $w - 132, $h, $w - 92, $h, $w, $h - 92, $w, $h - 132]);
        // Text along the band (45 degrees down), centred on its middle.
        $size = strlen($label) > 6 ? 13 : 17;
        $half = $this->width($label, $size, true) / 2;
        $c = 0.70711;
        $mx = $w - 56 - $size * 0.35 * $c;
        $my = $h - 56 - $size * 0.35 * $c;
        $this->stream .= sprintf("BT /F2 %.2F Tf 1 1 1 rg %.5F %.5F %.5F %.5F %.2F %.2F Tm (%s) Tj ET\n", $size, $c, -$c, $c, $c, $mx - $half * $c, $my + $half * $c, $label);
    }

    /** "₹1,199.00 INR": the rupee sign is drawn, because the built-in PDF fonts have none. */
    private function money(float $x, float $topY, float $amount, string $currency, float $size, bool $bold, string $align): void
    {
        $currency = strtoupper($currency);
        $number = ($amount < 0 ? '-' : '').($currency === 'USD' ? '$' : ($currency === 'EUR' ? "\x80" : '')).number_format(abs($amount), 2).' '.$currency;
        $sign = $currency === 'INR' ? $size * 0.60 : 0.0;
        $width = $this->width($number, $size, $bold) + $sign;
        $x -= $align === 'center' ? $width / 2 : $width;
        if ($sign > 0) {
            $y = self::PAGE_H - $topY;
            $p = fn (float $px, float $py) => sprintf('%.2F %.2F', $x + $px * $size, $y + $py * $size);
            $this->stream .= sprintf("q %.3F %.3F %.3F RG %.2F w ", ...[...self::INK, $size * ($bold ? 0.095 : 0.065)])
                .$p(0.05, 0.67).' m '.$p(0.50, 0.67).' l '.$p(0.05, 0.50).' m '.$p(0.50, 0.50).' l '
                .$p(0.05, 0.67).' m '.$p(0.18, 0.67).' l '.$p(0.42, 0.67).' '.$p(0.42, 0.32).' '.$p(0.18, 0.32).' c '.$p(0.06, 0.32).' l '.$p(0.38, 0.0)." l S Q\n";
        }
        $this->raw($x + $sign, $topY, $number, $size, $bold, self::INK);
    }

    /** @return list<string> $text broken into lines of at most $width points */
    private function wrap(string $text, float $width, float $size): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $this->ascii($text)) ?? '');
        if ($text === '') {
            return [];
        }
        $lines = [];
        $line = '';
        foreach (explode(' ', $text) as $word) {
            while ($this->width($word, $size, true) > $width) { // one long word (a transaction ID): cut it
                $cut = 1;
                while ($cut < strlen($word) && $this->width(substr($word, 0, $cut + 1), $size, true) <= $width) {
                    $cut++;
                }
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                $lines[] = substr($word, 0, $cut);
                $word = substr($word, $cut);
            }
            $try = $line === '' ? $word : $line.' '.$word;
            if ($line !== '' && $this->width($try, $size, true) > $width) {
                $lines[] = $line;
                $try = $word;
            }
            $line = $try;
        }

        return $line === '' ? $lines : [...$lines, $line];
    }

    private function width(string $text, float $size, bool $bold): float
    {
        $sum = 0;
        foreach (str_split($text) as $char) {
            $sum += self::WIDTHS[$bold ? 'F2' : 'F1'][ord($char) - 32] ?? 556;
        }

        return $text === '' ? 0.0 : $sum * $size / 1000;
    }

    /** Normalizes glyphs the built-in fonts do not have, so nothing is garbled. */
    private function ascii(string $text): string
    {
        $replaced = strtr($text, [
            '₹' => 'INR ', '€' => 'EUR ', '£' => 'GBP ', '–' => '-', '—' => '-', '·' => '|', '•' => '-', '−' => '-',
            '’' => "'", '‘' => "'", '“' => '"', '”' => '"',
        ]);

        return (string) preg_replace('/[^\x20-\x7E]/', ' ', Str::ascii($replaced));
    }

    private function text(float $x, float $topY, string $text, float $size = 10, bool $bold = false, array $rgb = self::SOFT, string $align = 'left'): void
    {
        $clean = $this->ascii($text);
        $width = $align === 'left' ? 0 : $this->width($clean, $size, $bold);
        $this->raw($x - ($align === 'right' ? $width : ($align === 'center' ? $width / 2 : 0)), $topY, $clean, $size, $bold, $rgb);
    }

    private function raw(float $x, float $topY, string $text, float $size, bool $bold, array $rgb): void
    {
        $escaped = str_replace(['\\', '(', ')', "\x80"], ['\\\\', '\\(', '\\)', '\\200'], $text);
        $this->stream .= sprintf("BT /%s %.2F Tf %.3F %.3F %.3F rg %.2F %.2F Td (%s) Tj ET\n", $bold ? 'F2' : 'F1', $size, $rgb[0], $rgb[1], $rgb[2], $x, self::PAGE_H - $topY, $escaped);
    }

    private function line(float $x1, float $top1, float $x2, float $top2, array $rgb = self::LINE, float $w = 0.7): void
    {
        $this->stream .= sprintf("q %.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S Q\n", $rgb[0], $rgb[1], $rgb[2], $w, $x1, self::PAGE_H - $top1, $x2, self::PAGE_H - $top2);
    }

    /** Border of a table row with its column lines. @param list<float> $xs */
    private function frame(float $top, float $height, array $xs): void
    {
        $this->line($xs[0], $top, end($xs), $top);
        $this->line($xs[0], $top + $height, end($xs), $top + $height);
        foreach ($xs as $x) {
            $this->line($x, $top, $x, $top + $height);
        }
    }

    private function rect(float $x, float $topY, float $w, float $h, array $rgb): void
    {
        $this->stream .= sprintf("q %.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f Q\n", $rgb[0], $rgb[1], $rgb[2], $x, self::PAGE_H - ($topY + $h), $w, $h);
    }

    /** A ring, or a disc when $stroke is null. */
    private function circle(float $x, float $topY, float $r, array $rgb, ?float $stroke): void
    {
        $y = self::PAGE_H - $topY;
        $k = 0.5523 * $r;
        $this->stream .= sprintf('q %.3F %.3F %.3F %s ', $rgb[0], $rgb[1], $rgb[2], $stroke === null ? 'rg' : 'RG')
            .($stroke === null ? '' : sprintf('%.2F w ', $stroke))
            .sprintf('%.2F %.2F m %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F %.2F %.2F %.2F %.2F c ', $x + $r, $y, $x + $r, $y + $k, $x + $k, $y + $r, $x, $y + $r, $x - $k, $y + $r, $x - $r, $y + $k, $x - $r, $y)
            .sprintf("%.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F %.2F %.2F %.2F %.2F c %s Q\n", $x - $r, $y - $k, $x - $k, $y - $r, $x, $y - $r, $x + $k, $y - $r, $x + $r, $y - $k, $x + $r, $y, $stroke === null ? 'f' : 's');
    }

    private function compilePdf(): string
    {
        // 1: Catalog, 2: Pages, 3: Helvetica, 4: Helvetica-Bold, then per page: the page and its content stream.
        $font = '<< /Type /Font /Subtype /Type1 /BaseFont /%s /Encoding /WinAnsiEncoding >>';
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => sprintf($font, 'Helvetica'), 4 => sprintf($font, 'Helvetica-Bold')];
        $refs = [];
        $id = 5;
        foreach ($this->pages as $content) {
            $refs[] = "{$id} 0 R";
            $objects[$id] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::PAGE_W, self::PAGE_H, $id + 1);
            $objects[$id + 1] = sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($content), $content);
            $id += 2;
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $refs).'] /Count '.count($refs).' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $n => $body) {
            $offsets[$n] = strlen($pdf);
            $pdf .= "{$n} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        return $pdf."trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
