<?php

namespace App\Listeners;

use App\Events\InvoicePaid;
use App\Events\OrderPlaced;
use App\Services\Notify\OrderAlerts;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * New order and order paid: Telegram to the team, email to sales (and the domain team for domain orders).
 * Queued so checkout never waits on Telegram or SMTP; OrderAlerts sends each alert once.
 */
class SendOrderAlerts implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 1;

    public function __construct(private readonly OrderAlerts $alerts) {}

    public function handleOrderPlaced(OrderPlaced $event): void
    {
        $this->alerts->placed($event->order);
    }

    public function handleInvoicePaid(InvoicePaid $event): void
    {
        $this->alerts->paid($event->invoice);
    }
}
