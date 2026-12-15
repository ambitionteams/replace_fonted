<?php

namespace App\Services\Notify;

use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Throwable;

/**
 * While WHMCS still runs (owner, 2026-12-15): what the live sync brought in that is NEW in WHMCS (a client who signed up
 * there, an order, a ticket, a client's reply on a ticket) goes to the team Telegram chat, one message per kind per
 * sync pass. Only rows from the last 2 days are sent (WhmcsImporter::fresh()), so a catch-up pass stays quiet.
 * Never throws at the caller.
 */
class WhmcsSyncAlerts
{
    /** Rows listed per kind in one pass; the rest are counted. */
    private const LIST = 25;

    public function __construct(private readonly Telegram $telegram, private readonly PricingService $pricing) {}

    /** @param array<string, list<array>> $fresh  kind (clients | orders | tickets | replies) => rows */
    public function send(array $fresh): void
    {
        if (! $this->telegram->configured()) {
            return;
        }
        try {
            foreach (['orders', 'clients', 'tickets', 'replies'] as $kind) {
                $rows = $fresh[$kind] ?? [];
                if ($rows !== []) {
                    $this->telegram->toTeam($this->message($kind, $rows));
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function message(string $kind, array $rows): string
    {
        $e = fn ($v) => Telegram::e((string) $v);
        $n = count($rows);
        $head = match ($kind) {
            'orders' => '🛒 '.$n.' new '.Str::plural('order', $n),
            'clients' => '👤 '.$n.' new '.Str::plural('client', $n).' signed up',
            'tickets' => '🎫 '.$n.' new '.Str::plural('ticket', $n),
            default => '💬 '.$n.' new client '.Str::plural('reply', $n).' on tickets',
        };
        $lines = ['<b>'.$e($head).' on the old site (WHMCS)</b>', ''];

        foreach (array_slice($rows, 0, self::LIST) as $r) {
            $lines[] = match ($kind) {
                'orders' => '• '.$this->link('admin.orders.show', $r['order_id'], 'Order '.$r['number'])
                    .' · '.$e($this->money($r['total'], $r['currency'])).' · '.($r['paid'] ? 'Paid' : 'Unpaid').($r['status'] === 'fraud' ? ' · Fraud' : '')
                    ."\n   ".$e($r['name']).' · '.$e($r['email'])
                    .($r['items'] ? "\n   ".$e(Str::limit(implode(', ', $r['items']), 160)) : ''),
                'clients' => '• '.$this->link('admin.clients.show', $r['user_id'], 'Client #'.$r['number'].' '.$r['name'])
                    .' · '.$e($r['email']).($r['company'] ? ' · '.$e($r['company']) : '').' · '.$e($r['country']),
                'tickets' => '• '.$this->link('admin.tickets.show', $r['ticket_id'], '#'.$r['number'].' '.Str::limit((string) $r['subject'], 60))
                    ."\n   ".$e($r['name']).' · '.$e($r['email']).' · '.$e($r['department']).($r['priority'] === 'high' ? ' · High' : ''),
                default => '• '.$this->link('admin.tickets.show', $r['ticket_id'], '#'.$r['number'].' '.Str::limit((string) $r['subject'], 60))
                    .' · '.$e($r['name']).' · '.$e($r['email']),
            };
        }
        if ($n > self::LIST) {
            $lines[] = '…and '.($n - self::LIST).' more.';
        }
        $lines[] = '';
        $lines[] = 'Handle it in WHMCS while it is still open.';

        return implode("\n", $lines);
    }

    private function money(float $amount, ?string $currency): string
    {
        try {
            return $this->pricing->format($amount, (string) $currency, 2);
        } catch (Throwable) {
            return number_format($amount, 2).' '.$currency;
        }
    }

    private function link(string $route, mixed $id, string $text): string
    {
        $label = Telegram::e($text);
        try {
            if ($id && Route::has($route)) {
                return '<a href="'.Telegram::e(route($route, $id)).'">'.$label.'</a>';
            }
        } catch (Throwable) {
        }

        return $label;
    }
}
