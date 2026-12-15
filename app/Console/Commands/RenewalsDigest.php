<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RecordsHeartbeat;
use App\Services\Notify\RenewalDigest;
use App\Services\Notify\Telegram;
use Illuminate\Console\Command;

/** Daily Telegram summary of today's renewals: unpaid invoices due, domains expiring, services due (team chat). */
class RenewalsDigest extends Command
{
    use RecordsHeartbeat;

    protected $signature = 'billing:renewals-digest';

    protected $description = "Telegram summary of today's renewals (invoices, domains, client emails)";

    public function handle(RenewalDigest $digest, Telegram $telegram): int
    {
        return $this->withHeartbeat(function () use ($digest, $telegram) {
            if (! $telegram->configured()) {
                return 'Telegram is not set up (bot token + chat ID in admin settings): nothing sent.';
            }
            $r = $digest->send();

            return "{$r['clients']} clients: {$r['invoices']} invoices, {$r['domains']} domains, {$r['services']} services due today; {$r['messages']} messages sent.";
        });
    }
}
