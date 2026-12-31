<?php

use Illuminate\Support\Facades\Schedule;

/*
| Automation schedule. On the server add ONE cron entry:
|   * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
| withoutOverlapping(minutes): the lock ends by itself then, so a run killed by a reboot never blocks the next ones for a day.
| Each billing command records a heartbeat (cron_runs) shown on /admin.
*/

// Daily jobs run after 05:30 IST so the app's UTC date equals the Indian date (10/5/3-day reminders, suspend on the due date).
// Renewal invoices 10 days ahead (with reminder 1), reminders at 5 and 3 days, then suspension on the due date (config/billing.php).
Schedule::command('renewals:send-reminders')->dailyAt('10:00')->timezone('Asia/Kolkata')->withoutOverlapping(120);
Schedule::command('billing:process-overdue')->dailyAt('06:40')->timezone('Asia/Kolkata')->withoutOverlapping(120);
Schedule::command('billing:renewals-digest')->dailyAt('09:30')->timezone('Asia/Kolkata')->withoutOverlapping(120);
Schedule::command('domains:sync')->dailyAt('07:20')->timezone('Asia/Kolkata')->withoutOverlapping(120);
Schedule::command('domains:check-ns')->everyThirtyMinutes()->withoutOverlapping(60)->runInBackground();
// Telegram reminder for paid orders not active yet; each order at most once per interval set in admin settings (30 min).
// WHMCS live sync: does work only when switched on at /admin/migrate-whmcs and its interval has passed.
Schedule::command('whmcs:sync')->everyMinute()->withoutOverlapping(120)->runInBackground();
// USDT payments: reads the public chains only while one is open.
Schedule::command('usdt:check')->everyMinute()->withoutOverlapping(5);
Schedule::command('orders:remind-pending')->everyFiveMinutes()->withoutOverlapping(15);

// Paid orders whose plan was made Automatic later: build their account now (owner 2026-12-30).
Schedule::command('services:provision-paid')->everyMinute()->withoutOverlapping(15)->runInBackground();

// Provisioning and mail jobs. Hosts without a process supervisor can rely on this; with Supervisor, run queue:work there instead.
Schedule::command('queue:work --stop-when-empty --max-time=55 --timeout=900 --tries=1')->everyMinute()->withoutOverlapping(20);
Schedule::command('queue:prune-failed --hours=720')->daily();
