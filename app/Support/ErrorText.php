<?php

namespace App\Support;

use Throwable;

/**
 * The text of a connection error without web addresses. cURL ends its message with the full address it called, and some panels and
 * registrars take their API key (or a new account's password) in that address: it must never reach a record, the audit log or a page.
 */
class ErrorText
{
    public static function of(Throwable $e): string
    {
        $text = preg_replace('~\s*\(see https?://[^\s)]*\)~i', '', $e->getMessage()) ?? '';
        $text = preg_replace('~(?:\s+for)?\s*\b[a-z][a-z0-9+.-]*://\S+~i', '', $text) ?? '';

        return trim($text) !== '' ? trim($text) : class_basename($e);
    }
}
