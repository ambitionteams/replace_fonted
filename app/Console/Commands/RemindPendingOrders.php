<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RecordsHeartbeat;
use App\Services\Notify\OrderAlerts;
use App\Services\Notify\Telegram;
use Illuminate\Console\Command;

/**
 * Telegram reminder for every PAID order that still has a service or domain not active (pending, failed setup,
 * VPS not linked, domain waiting for the domain team), at most once per reminder interval (admin settings, default
 * 30 minutes) per order. Stops by itself once everything in the order is active, cancelled or terminated.
 * Unpaid orders are never reminded about: they only get the first "new order" alert.
 */
class RemindPendingOrders extends Command
{
    use RecordsHeartbeat;

    protected $signature = 'orders:remind-pending';

    protected $description = 'Telegram reminders for paid orders that are not active yet';

    public function handle(OrderAlerts $alerts, Telegram $telegram): int
    {
        return $this->withHeartbeat(function () use ($alerts, $telegram) {
            if (! $telegram->configured()) {
                return 'Telegram is not set up (bot token + chat ID in admin settings): nothing sent.';
            }
            [$orders, $messages] = $alerts->remind();

            return "{$orders} orders reminded in {$messages} messages.";
        });
    }
}
