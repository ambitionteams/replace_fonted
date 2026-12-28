<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RecordsHeartbeat;
use App\Models\Domain;
use App\Models\ExpiryReminder;
use App\Services\Billing\ExpiryReminders;
use Illuminate\Console\Command;

/** Daily expiry emails for domains and services; running it again the same day sends nothing twice. */
class SendExpiryReminders extends Command
{
    use RecordsHeartbeat;

    protected $signature = 'renewals:send-reminders {--dry-run : List the emails due without sending them}';

    protected $description = 'Email clients whose domains and services are about to expire or have expired';

    public function handle(ExpiryReminders $reminders): int
    {
        return $this->withHeartbeat(function () use ($reminders) {
            if (! $reminders->enabled()) {
                return 'Expiry emails are switched off in the admin.';
            }
            $dry = (bool) $this->option('dry-run');
            if ($dry) {
                foreach ($reminders->due() as $row) {
                    $item = $row['item'];
                    $this->line("{$row['type']} #{$item->id} ".($item instanceof Domain ? $item->name : $item->domain).', '.$row['date']->toDateString().', '.ExpiryReminder::stageLabel($row['stage']));
                }
            }
            $n = $reminders->sendDue($dry);

            return ($dry ? 'Dry run: would send ' : 'Sent ')."{$n['domain']} domain and {$n['service']} service emails".($n['failed'] ? ", {$n['failed']} not sent" : '').'.';
        });
    }
}
