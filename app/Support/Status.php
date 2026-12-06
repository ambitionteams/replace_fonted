<?php

namespace App\Support;

/** One place that maps a record status to its label and light-theme pill class (CLAUDE.md §6 status pills). */
final class Status
{
    private const MAP = [
        'active' => ['Active', 'pill-good'],
        'paid' => ['Paid', 'pill-good'],
        'captured' => ['Paid', 'pill-good'],
        'answered' => ['Answered', 'pill-good'],
        'pending' => ['Pending', 'pill-warn'],
        'unpaid' => ['Unpaid', 'pill-warn'],
        'pending_transfer' => ['Transfer in progress', 'pill-info'],
        'open' => ['Open', 'pill-info'],
        'customer_reply' => ['Awaiting our reply', 'pill-warn'],
        'suspended' => ['Suspended', 'pill-bad'],
        'expired' => ['Expired', 'pill-bad'],
        'failed' => ['Failed', 'pill-bad'],
        'cancelled' => ['Cancelled', 'pill-muted'],
        'closed' => ['Closed', 'pill-muted'],
        'created' => ['Not completed', 'pill-muted'],
        'refund_due' => ['Refund due', 'pill-warn'],
    ];

    /** @return array{0: string, 1: string} [label, pill class] */
    public static function pill(string $status): array
    {
        return self::MAP[$status] ?? [ucfirst(str_replace('_', ' ', $status)), 'pill-muted'];
    }
}
