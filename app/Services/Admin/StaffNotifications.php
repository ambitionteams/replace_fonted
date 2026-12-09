<?php

namespace App\Services\Admin;

use App\Models\CronRun;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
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
    /** @return array{tickets:int, overdue:int, orders:int} sidebar counters (orders: pending orders, WHMCS-style) */
    public function badges(User $staff): array
    {
        return [
            'tickets' => $staff->hasPermission('tickets.view') ? Ticket::whereIn('status', ['open', 'customer_reply'])->count() : 0,
            'overdue' => $staff->hasPermission('invoices.view') ? Invoice::billable()->where('status', 'unpaid')->whereDate('due_at', '<', today())->count() : 0,
            'orders' => $staff->hasPermission('orders.view') ? Order::pendingReview()->count() : 0,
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
        // Paid orders nobody has accepted yet (Orders module: Accept runs the automation).
        if ($badges['orders'] && ($n = Order::where('status', 'paid')->count())) {
            $alerts->push(['icon' => 'shopping-cart', 'tone' => 'info', 'url' => route('admin.orders', ['status' => 'pending']),
                'text' => $n.' paid '.str('order')->plural($n).' waiting to be accepted']);
        }
        if ($badges['overdue']) {
            $alerts->push(['icon' => 'alarm-clock', 'tone' => 'warn', 'url' => route('admin.invoices', ['status' => 'overdue']),
                'text' => $badges['overdue'].' overdue '.str('invoice')->plural($badges['overdue'])]);
        }
        // Renewals that reached the due date unpaid (billing:process-overdue suspends the service and alerts staff).
        if ($staff->hasPermission('invoices.view')) {
            if ($n = Invoice::billable()->where('status', 'unpaid')->whereNotNull('overdue_alerted_at')->count()) {
                $alerts->push(['icon' => 'circle-alert', 'tone' => 'bad', 'url' => route('admin.services', ['status' => 'suspended']),
                    'text' => $n.' unpaid '.str('renewal')->plural($n).' reached the due date: services suspended, follow up with the clients']);
            }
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
            // Owner rule 2: clients asking for the transfer (EPP) code.
            if ($n = Domain::whereNotNull('epp_requested_at')->count()) {
                $alerts->push(['icon' => 'key-round', 'tone' => 'info', 'url' => route('admin.domains', ['epp' => 1]),
                    'text' => $n.' '.str('client')->plural($n).' waiting for an EPP code']);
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
