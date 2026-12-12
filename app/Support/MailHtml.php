<?php

namespace App\Support;

/**
 * Turns the plain-text body of any outgoing email into a tidy, branded HTML version (owner, 2026-12-12), so every
 * mail (codes, welcome, orders, invoices, tickets, alerts, admin-edited templates) looks organised without a
 * separate HTML view per mail. Inline styles only (email clients drop <style>); light theme colours.
 *
 * The text layout conventions it understands, block by block (blocks are separated by a blank line):
 *  - a line that is only a 4–8 digit code          -> a large code box, easy to select and copy
 *  - lines that all start with "- "                -> a list
 *  - lines that all look like "Label: value"       -> a details table
 *  - a block starting with "--", or a short last block ending with the brand ("Regards,\nBrand") -> the signature
 *  - anything else                                  -> a paragraph (line breaks kept)
 *
 * No links (owner rule): it never writes <a> tags, and web addresses are removed from the text first (stripUrls()).
 * Everything is escaped, so a ticket reply or a staff-written mass mail cannot inject HTML.
 */
class MailHtml
{
    private const INK = '#0F172A';

    private const BODY = '#475569';

    private const COBALT = '#2563EB';

    private const LINE = '#DBEAFE';

    private const CLOUD = '#F4F7FE';

    private const TINT = '#EFF6FF';

    private const FONT = "-apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif";

    /** Removes web addresses (owner: no links in any email). Email addresses are kept. */
    public static function stripUrls(string $text): string
    {
        $lines = array_map(function (string $line) {
            $clean = preg_replace('~\(?\s*\b(?:https?://|www\.)[^\s<>()]+\)?~i', '', $line, -1, $n) ?? $line;
            if (! $n) {
                return $line;
            }
            // Tidy what the address leaves behind ("Pay online: " -> "Pay online.").
            $clean = rtrim($clean);

            return str_ends_with($clean, ':') ? substr($clean, 0, -1).'.' : $clean;
        }, explode("\n", str_replace("\r\n", "\n", $text)));

        return preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)) ?? $text;
    }

    public static function fromText(string $text, string $subject = ''): string
    {
        $brand = (string) config('ambition.brand');
        $blocks = preg_split('/\n\s*\n/', trim(str_replace("\r\n", "\n", $text))) ?: [];
        $html = '';
        $signature = '';

        foreach ($blocks as $i => $block) {
            $lines = array_values(array_filter(array_map('rtrim', explode("\n", trim($block))), fn ($l) => $l !== ''));
            if (! $lines) {
                continue;
            }
            $last = end($lines);
            if ($lines[0] === '--' || ($i === count($blocks) - 1 && count($lines) <= 3 && $brand !== '' && str_contains($last, $brand) && mb_strlen($last) < 60)) {
                $signature = implode("\n", array_filter($lines, fn ($l) => $l !== '--'));

                continue;
            }
            $html .= self::block($lines, $i === 0);
        }

        return self::layout($html, $signature ?: $brand, $subject);
    }

    /** @param  list<string>  $lines */
    private static function block(array $lines, bool $first): string
    {
        $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

        if (count($lines) === 1 && preg_match('/^\s*(\d{4,8})\s*$/', $lines[0], $m)) {
            return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0 22px"><tr><td align="center" '
                .'style="background:'.self::TINT.';border:2px dashed '.self::COBALT.';border-radius:14px;padding:20px 12px">'
                .'<div style="font-family:\'SFMono-Regular\',Consolas,\'Liberation Mono\',Menlo,monospace;font-size:34px;line-height:40px;font-weight:700;letter-spacing:8px;color:'.self::INK.';-webkit-user-select:all;user-select:all">'.$e($m[1]).'</div>'
                .'<div style="margin-top:8px;font-size:12px;color:'.self::BODY.'">Tap and hold, or double-click, to copy the code</div>'
                .'</td></tr></table>';
        }

        if (count(array_filter($lines, fn ($l) => str_starts_with(ltrim($l), '- '))) === count($lines)) {
            $items = '';
            foreach ($lines as $l) {
                $items .= '<tr><td width="18" valign="top" style="padding:7px 0;color:'.self::COBALT.';font-size:16px;line-height:22px">&#8226;</td>'
                    .'<td style="padding:7px 0;font-size:15px;line-height:22px;color:'.self::INK.';border-bottom:1px solid '.self::LINE.'">'.$e(substr(ltrim($l), 2)).'</td></tr>';
            }

            return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px">'.$items.'</table>';
        }

        $pairs = [];
        foreach ($lines as $l) {
            if (! preg_match('/^([A-Za-z][^:]{0,34}):\s+(\S.*)$/u', $l, $m) || str_contains($m[1], '.')) {
                $pairs = null;
                break;
            }
            $pairs[] = [trim($m[1]), trim($m[2])];
        }
        if ($pairs && (count($pairs) > 1 || mb_strlen($pairs[0][1]) < 60)) {
            $rows = '';
            foreach ($pairs as $n => [$label, $value]) {
                $rows .= '<tr style="background:'.($n % 2 ? '#FFFFFF' : self::CLOUD).'">'
                    .'<td style="padding:10px 14px;font-size:14px;color:'.self::BODY.';width:40%">'.$e($label).'</td>'
                    .'<td style="padding:10px 14px;font-size:14px;font-weight:600;color:'.self::INK.'">'.$e($value).'</td></tr>';
            }

            return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px;border:1px solid '.self::LINE.';border-radius:10px;border-collapse:separate;overflow:hidden">'.$rows.'</table>';
        }

        $text = implode('<br>', array_map($e, $lines));
        $style = $first && preg_match('/^(Hello|Hi|Dear)\b/i', $lines[0])
            ? 'margin:0 0 16px;font-size:17px;line-height:26px;font-weight:600;color:'.self::INK
            : 'margin:0 0 16px;font-size:15px;line-height:24px;color:'.self::BODY;

        return '<p style="'.$style.'">'.$text.'</p>';
    }

    private static function layout(string $content, string $signature, string $subject): string
    {
        $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $brand = (string) config('ambition.brand');
        $support = (string) config('ambition.contact.support_email');
        $legal = (string) (config('ambition.legal_name') ?: $brand);

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<meta name="color-scheme" content="light"><title>'.$e($subject).'</title></head>'
            .'<body style="margin:0;padding:0;background:'.self::CLOUD.';font-family:'.self::FONT.'">'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:'.self::CLOUD.'"><tr><td align="center" style="padding:28px 12px">'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px">'
            // Header: brand name as text (no logo image, no link).
            .'<tr><td style="padding:0 4px 14px;font-size:22px;font-weight:800;letter-spacing:-0.3px;color:'.self::INK.'">'.$e($brand).'</td></tr>'
            .'<tr><td style="height:4px;background:'.self::COBALT.';background-image:linear-gradient(90deg,#2563EB,#4F46E5,#7C3AED);border-radius:4px 4px 0 0;font-size:0;line-height:0">&nbsp;</td></tr>'
            .'<tr><td style="background:#FFFFFF;border:1px solid '.self::LINE.';border-top:0;border-radius:0 0 14px 14px;padding:30px 28px 24px">'
            .$content
            .'<p style="margin:20px 0 0;padding-top:16px;border-top:1px solid '.self::LINE.';font-size:14px;line-height:22px;color:'.self::BODY.'">'.nl2br($e($signature)).'</p>'
            .'</td></tr>'
            .'<tr><td style="padding:16px 8px 0;font-size:12px;line-height:18px;color:'.self::BODY.';text-align:center">'
            .$e($legal).($support ? ' · Support: '.$e($support) : '').'<br>'
            .'This email was sent by '.$e($brand).'. Our team will never ask you for your password or a login code.'
            .'</td></tr>'
            .'</table></td></tr></table></body></html>';
    }
}
