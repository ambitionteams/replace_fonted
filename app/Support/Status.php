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
        'awaiting_admin' => ['Waiting for our team', 'pill-info'],
        'open' => ['Open', 'pill-info'],
        'customer_reply' => ['Awaiting our reply', 'pill-warn'],
        'suspended' => ['Suspended', 'pill-bad'],
        'expired' => ['Expired', 'pill-bad'],
        'failed' => ['Failed', 'pill-bad'],
        'cancelled' => ['Cancelled', 'pill-muted'],
        'closed' => ['Closed', 'pill-muted'],
        'created' => ['Not completed', 'pill-muted'],
        'refund_due' => ['Refund due', 'pill-warn'],
        'partially_refunded' => ['Partially refunded', 'pill-warn'],
        'refunded' => ['Refunded', 'pill-muted'],
        'draft' => ['Draft', 'pill-muted'],
        'sent' => ['Sent', 'pill-info'],
        'accepted' => ['Accepted', 'pill-good'],
        'declined' => ['Declined', 'pill-bad'],
        'converted' => ['Converted', 'pill-good'],
        'terminated' => ['Terminated', 'pill-muted'],
        'inactive' => ['Inactive', 'pill-muted'],
        'overdue' => ['Overdue', 'pill-bad'],
        'fraud' => ['Fraud', 'pill-bad'],
        'running' => ['Running', 'pill-info'],
        'ok' => ['OK', 'pill-good'],
        'completed' => ['Completed', 'pill-good'],
        'rolled_back' => ['Dry run (rolled back)', 'pill-info'],
        'on' => ['On', 'pill-good'],
        'off' => ['Off', 'pill-muted'],
    ];

    /** @return array{0: string, 1: string} [label, pill class] */
    public static function pill(string $status): array
    {
        return self::MAP[$status] ?? [ucfirst(str_replace('_', ' ', $status)), 'pill-muted'];
    }
}
