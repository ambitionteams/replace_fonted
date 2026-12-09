<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RecordsHeartbeat;
use App\Services\Billing\RenewalReminders;
use Illuminate\Console\Command;

/**
 * Daily: emails clients about unpaid renewal invoices billing.reminder_days (10, 5, 3) before the due date. Idempotent
 * (each stage once per invoice) and catches up with the latest due reminder only. See App\Services\Billing\RenewalReminders.
 */
class SendInvoiceReminders extends Command
{
    use RecordsHeartbeat;

    protected $signature = 'billing:send-reminders {--dry-run : Count the reminders due without sending them}';

    protected $description = 'Email reminders for unpaid renewal invoices before their due date';

    public function handle(RenewalReminders $reminders): int
    {
        return $this->withHeartbeat(function () use ($reminders) {
            $dry = (bool) $this->option('dry-run');
            $sent = $reminders->sendDue($dry);

            return ($dry ? 'Dry run: would send ' : 'Sent ').$sent.' '.str('reminder')->plural($sent).'.';
        });
    }
}
