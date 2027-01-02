<?php

namespace App\Services\Reports;

use Illuminate\Support\Carbon;

/**
 * The GST computation as an Excel file, laid out like the owner's Google Sheet (2027-01-02): company block in rows 2 to 5, heads in
 * row 7, one bill per row from row 8. Real dates and numbers, so the accountant can add them up. An .xlsx file is a ZIP of XML
 * files; both are written here, without a package or the PHP zip extension.
 */
class GstSheetFile
{
    public const HEADS = ['S.NO', 'TYPE', 'Date', 'Bill No', 'State Name', 'Name', 'GST Number', 'Rate', 'Sale Type', 'Taxable value', 'IGST', 'CGST', 'SGST', 'Total Bill Value'];

    private const WIDTHS = [7, 13, 13, 13, 16, 30, 20, 7, 11, 13, 11, 11, 11, 17];

    /** "GST COMPUTATION Dec 2026 [JIXTECH PVT. LTD.]" */
    public static function title(Carbon $month): string
    {
        $company = str_ireplace('PRIVATE LIMITED', 'PVT. LTD.', strtoupper((string) config('ambition.legal_name')));

        return 'GST COMPUTATION '.$month->format('M Y').' ['.trim(preg_replace('~[\\\\/:*?"<>|%\x00-\x1F]+~', ' ', $company)).']';
    }

    /** "2026-27" */
    public static function year(Carbon $month): string
    {
        $from = $month->year - ($month->month < 4 ? 1 : 0);

        return $from.'-'.substr((string) ($from + 1), -2);
    }

    /** @param list<array<string, mixed>> $rows the rows of GstSheet::build() */
    public static function make(Carbon $month, array $rows, string $clientCode = ''): string
    {
        $text = fn (string $cell, string $value, int $style) => $value === '' ? "<c r=\"{$cell}\" s=\"{$style}\"/>"
            : "<c r=\"{$cell}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">".self::xml($value).'</t></is></c>';
        $number = fn (string $cell, float|int $value, int $style) => "<c r=\"{$cell}\" s=\"{$style}\"><v>{$value}</v></c>";
        $auto = fn (string $cell, string $value, int $style) => ctype_digit($value) && strlen($value) < 15 && $value[0] !== '0' ? $number($cell, (int) $value, $style) : $text($cell, $value, $style);

        $xml = '<row r="2">'.$text('A2', 'COMPANY', 1).$text('B2', strtoupper((string) config('ambition.legal_name')), 1).'</row>'
            .'<row r="3">'.$text('A3', 'GSTIN NO', 1).$text('B3', (string) config('ambition.gstin'), 1).$text('G3', 'LOCAL- TRANSACTION WITH IN YOUR STATE', 2).'</row>'
            .'<row r="4">'.$text('A4', 'FY- '.self::year($month), 1).$text('G4', 'CENTRAL- TRANSACTION OTHER THAN YOUR STATE', 2).'</row>'
            .'<row r="5">'.$text('A5', 'CLIENT CODE', 1).$auto('B5', $clientCode, 0).$text('E5', 'SALE-'.$month->format('M-Y'), 1).'</row><row r="7">';
        foreach (self::HEADS as $i => $head) {
            $xml .= $text(chr(65 + $i).'7', $head, 3);
        }
        $xml .= '</row>';
        $currencies = ['INR'];
        foreach ($rows as $i => $row) {
            $r = $i + 8;
            if (! in_array($row['currency'], $currencies, true)) {
                $currencies[] = $row['currency'];
            }
            $xml .= "<row r=\"{$r}\" ht=\"21\" customHeight=\"1\">".$number("A{$r}", $i + 1, 4).$text("B{$r}", 'Sale', 5)
                .$number("C{$r}", (int) Carbon::parse('1899-12-30')->diffInDays(Carbon::parse($row['date'])), 6)
                .$auto("D{$r}", (string) $row['bill'], 7).$text("E{$r}", $row['state'], 8).$text("F{$r}", $row['name'], 9).$text("G{$r}", $row['gstin'], 4)
                .$number("H{$r}", $row['rate'] / 100, 10).$text("I{$r}", $row['sale'], 4)
                .$number("J{$r}", $row['taxable'], 11).$number("K{$r}", $row['igst'], 11).$number("L{$r}", $row['cgst'], 11).$number("M{$r}", $row['sgst'], 11)
                .$number("N{$r}", $row['total'], 12 + array_search($row['currency'], $currencies, true)).'</row>';
        }
        $last = max(8, count($rows) + 7);
        $cols = '';
        foreach (self::WIDTHS as $i => $width) {
            $n = $i + 1;
            $cols .= "<col min=\"{$n}\" max=\"{$n}\" width=\"{$width}\" customWidth=\"1\"/>";
        }
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';

        return self::zip([
            '[Content_Types].xml' => $head."<Types xmlns=\"{$package}/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/>"
                ."<Override PartName=\"/xl/workbook.xml\" ContentType=\"{$type}.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"{$type}.worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"{$type}.styles+xml\"/></Types>",
            '_rels/.rels' => $head."<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            'xl/workbook.xml' => $head."<workbook {$main} xmlns:r=\"{$office}\"><sheets><sheet name=\"SALE-{$month->format('M-Y')}\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>",
            'xl/_rels/workbook.xml.rels' => $head."<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"{$office}/styles\" Target=\"styles.xml\"/></Relationships>",
            'xl/styles.xml' => $head.self::styles($main, $currencies),
            'xl/worksheets/sheet1.xml' => $head."<worksheet {$main}><sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"7\" topLeftCell=\"A8\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews><cols>{$cols}</cols><sheetData>{$xml}</sheetData>"
                ."<dataValidations count=\"1\"><dataValidation type=\"list\" allowBlank=\"1\" sqref=\"I8:I{$last}\"><formula1>\"Central,Local\"</formula1></dataValidation></dataValidations></worksheet>",
        ]);
    }

    /** Cell styles by position: 0 plain, 1 bold, 2 red note, 3 head, 4 body, 5 centred, 6 date, 7 bill, 8 state, 9 name, 10 percent, 11 money, 12+ total per currency. */
    private static function styles(string $main, array $currencies): string
    {
        $formats = '<numFmt numFmtId="164" formatCode="d/mm/yyyy"/>';
        $totals = '';
        foreach ($currencies as $i => $code) {
            $id = 165 + $i;
            $formats .= "<numFmt numFmtId=\"{$id}\" formatCode=\"0.00&quot; ".self::xml($code)."&quot;\"/>";
            $totals .= "<xf numFmtId=\"{$id}\" fontId=\"5\" fillId=\"0\" borderId=\"1\" xfId=\"0\" applyNumberFormat=\"1\" applyAlignment=\"1\"><alignment horizontal=\"left\"/></xf>";
        }
        $font = fn (int $size, string $extra = '') => "<font>{$extra}<sz val=\"{$size}\"/><name val=\"Calibri\"/></font>";
        $xf = fn (int $format, int $font, int $fill, int $border, string $align) => "<xf numFmtId=\"{$format}\" fontId=\"{$font}\" fillId=\"{$fill}\" borderId=\"{$border}\" xfId=\"0\" applyNumberFormat=\"1\" applyFont=\"1\" applyFill=\"1\" applyBorder=\"1\" applyAlignment=\"1\"><alignment horizontal=\"{$align}\"/></xf>";
        $side = fn (string $name, string $style, string $colour) => "<{$name} style=\"{$style}\"><color rgb=\"{$colour}\"/></{$name}>";
        $box = fn (string $style, string $colour) => '<border>'.$side('left', $style, $colour).$side('right', $style, $colour).$side('top', $style, $colour).$side('bottom', $style, $colour).'<diagonal/></border>';

        return "<styleSheet {$main}><numFmts count=\"".(1 + count($currencies))."\">{$formats}</numFmts>"
            .'<fonts count="7">'.$font(10).$font(10, '<b/>').'<font><sz val="10"/><color rgb="FFFF0000"/><name val="Calibri"/></font>'.$font(8).$font(14).$font(11).$font(10).'</fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFD9D9D9"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="3"><border><left/><right/><top/><bottom/><diagonal/></border>'.$box('thin', 'FFD9D9D9').$box('thin', 'FF000000').'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="'.(12 + count($currencies)).'">'
            .$xf(0, 0, 0, 0, 'right').$xf(0, 1, 0, 0, 'left').$xf(0, 2, 0, 0, 'left').$xf(0, 1, 2, 2, 'center')
            .$xf(0, 0, 0, 1, 'general').$xf(0, 0, 0, 1, 'center').$xf(164, 0, 0, 1, 'right').$xf(0, 5, 0, 1, 'left').$xf(0, 3, 0, 1, 'left').$xf(0, 4, 0, 1, 'left')
            .$xf(9, 0, 0, 1, 'right').$xf(2, 0, 0, 1, 'right').$totals
            .'</cellXfs></styleSheet>';
    }

    /** Text from clients: XML escaped, control characters and broken UTF-8 dropped (either would make Excel refuse the file). */
    private static function xml(string $text): string
    {
        $text = preg_replace('/[^\x{9}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text, 'UTF-8'));

        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** @param array<string, string> $files name => contents */
    private static function zip(array $files): string
    {
        $body = $index = '';
        foreach ($files as $name => $contents) {
            $packed = gzdeflate($contents);
            // version, flags, deflate, time, date (1 Jan 2000), crc, sizes, name length, no extra field
            $info = pack('vvvvvVVVvv', 20, 0, 8, 0, (20 << 9) | (1 << 5) | 1, crc32($contents), strlen($packed), strlen($contents), strlen($name), 0);
            $index .= "PK\x01\x02".pack('v', 20).$info.pack('vvvVV', 0, 0, 0, 0, strlen($body)).$name;
            $body .= "PK\x03\x04".$info.$name.$packed;
        }

        return $body.$index."PK\x05\x06".pack('vvvvVVv', 0, 0, count($files), count($files), strlen($index), strlen($body), 0);
    }
}
