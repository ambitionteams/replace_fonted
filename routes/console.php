<?php

use Illuminate\Support\Facades\Schedule;

/*
| Automation schedule. On the server add ONE cron entry:
|   * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
| Each billing command records a heartbeat (cron_runs) shown on /admin.
*/

Schedule::command('billing:generate-renewals')->dailyAt('02:10')->timezone('Asia/Kolkata')->withoutOverlapping();
Schedule::command('billing:process-overdue')->dailyAt('02:40')->timezone('Asia/Kolkata')->withoutOverlapping();
Schedule::command('domains:sync')->dailyAt('03:20')->timezone('Asia/Kolkata')->withoutOverlapping();
// Telegram reminder for paid orders not active yet; each order at most once per interval set in admin settings (30 min).
Schedule::command('orders:remind-pending')->everyFiveMinutes()->withoutOverlapping();

// Provisioning and mail jobs. Hosts without a process supervisor can rely on this; with Supervisor, run queue:work there instead.
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=1')->everyMinute()->withoutOverlapping();
Schedule::command('queue:prune-failed --hours=720')->daily();
