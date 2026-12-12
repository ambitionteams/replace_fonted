<?php

namespace App\Support;

/** Phone / WhatsApp numbers stored as digits with the country code (919876543210). */
final class Phone
{
    public static function digits(?string $number): string
    {
        return preg_replace('/\D+/', '', (string) $number);
    }

    /** "+91 9876543210" for Indian numbers, "+15551234567" otherwise. */
    public static function display(?string $number): string
    {
        $d = self::digits($number);
        if ($d === '') {
            return '';
        }

        return strlen($d) === 12 && str_starts_with($d, '91') ? '+91 '.substr($d, 2) : '+'.$d;
    }

    /** wa.me link, optionally with a first message. */
    public static function whatsapp(?string $number, ?string $text = null): ?string
    {
        $d = self::digits($number);

        return $d === '' ? null : 'https://wa.me/'.$d.($text ? '?text='.rawurlencode($text) : '');
    }
}
