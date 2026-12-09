<?php

namespace App\Services\Admin;

use App\Models\CronRun;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What needs a staff member's attention, filtered by permission (staff roles) (bell menu + sidebar badges in layouts/admin).
 * Every alert links to a page that role can open.
 */
class StaffNotifications
{
    /** @return array{tickets:int, overdue:int} sidebar counters */
    public function badges(User $staff): array
    {
        return [
            'tickets' => $staff->hasPermission('tickets.view') ? Ticket::whereIn('status', ['open', 'customer_reply'])->count() : 0,
            'overdue' => $staff->hasPermission('invoices.view') ? Invoice::billable()->where('status', 'unpaid')->whereDate('due_at', '<', today())->count() : 0,
        ];
    }

    /** @return Collection<int, array{icon:string, tone:string, text:string, url:string}> */
    public function for(User $staff): Collection
    {
        $badges = $this->badges($staff);
        $alerts = collect();

        if ($badges['tickets']) {
            $alerts->push(['icon' => 'life-buoy', 'tone' => 'info', 'url' => route('admin.tickets'),
                'text' => $badges['tickets'].' '.str('ticket')->plural($badges['tickets']).' waiting for a reply']);
        }
        if ($badges['overdue']) {
            $alerts->push(['icon' => 'alarm-clock', 'tone' => 'warn', 'url' => route('admin.invoices', ['status' => 'overdue']),
                'text' => $badges['overdue'].' overdue '.str('invoice')->plural($badges['overdue'])]);
        }
        if ($staff->hasPermission('services.manage')) {
            if ($n = Service::whereNotNull('provisioning_error')->count()) {
                $alerts->push(['icon' => 'server-crash', 'tone' => 'bad', 'url' => route('admin.services', ['errors' => 1]),
                    'text' => $n.' '.str('service')->plural($n).' failed to provision or change']);
            }
        }
        // Domain team (and billing): domains waiting to be activated or renewed by hand, registrar errors.
        if ($staff->hasPermission('domains.manage')) {
            if ($n = Domain::where(fn ($q) => $q->whereNotNull('pending_action')->orWhereNotNull('manual_task'))->count()) {
                $alerts->push(['icon' => 'globe', 'tone' => 'warn', 'url' => route('admin.domains', ['tasks' => 1]),
                    'text' => $n.' '.str('domain')->plural($n).' waiting for staff at the registrar']);
            }
            if ($n = Domain::whereNotNull('sync_error')->count()) {
                $alerts->push(['icon' => 'globe-lock', 'tone' => 'bad', 'url' => route('admin.domains', ['errors' => 1]),
                    'text' => $n.' '.str('domain')->plural($n).' with a registrar error']);
            }
        }
        if ($staff->hasRole('admin')) {
            $stale = now()->subHours((int) config('admin.cron_stale_hours'));
            $late = collect(config('admin.monitored_commands'))->reject(fn (string $command) => CronRun::where('command', $command)
                ->where('status', 'ok')->where('started_at', '>', $stale)->exists())->count();
            if ($late) {
                $alerts->push(['icon' => 'timer-off', 'tone' => 'warn', 'url' => route('admin.dashboard').'#automation',
                    'text' => $late.' scheduled '.str('task')->plural($late).' not run recently']);
            }
        }

        return $alerts;
    }
}
