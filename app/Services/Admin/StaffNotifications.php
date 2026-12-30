<?php

namespace App\Services\Admin;

use App\Models\CronRun;
use App\Models\Order;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What needs a staff member's attention, filtered by permission (staff roles) (bell menu + sidebar badges in layouts/admin).
 * Every alert links to a page that role can open.
 *
 * Counts are aggregated into 6 compact queries and cached for 20s in production so high-traffic admin navigation
 * never runs repeated full-table counts on every click.
 */
class StaffNotifications
{
    public const CACHE_KEY = 'admin.staff_notifications.v1';

    private const CACHE_TTL_SECONDS = 20;

    /** @var array<string, int>|null */
    private ?array $memo = null;

    public function flush(): void
    {
        $this->memo = null;
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array{tickets:int, overdue:int, orders:int} sidebar counters (orders: pending orders, WHMCS-style) */
    public function badges(User $staff): array
    {
        $counts = $this->counts();

        return [
            'tickets' => $staff->hasPermission('tickets.view') ? $counts['tickets'] : 0,
            'overdue' => $staff->hasPermission('invoices.view') ? $counts['overdue'] : 0,
            'orders' => $staff->hasPermission('orders.view') ? $counts['orders'] : 0,
            'transfers' => $staff->hasPermission('clients.edit') ? ($counts['transfers'] ?? 0) : 0,
        ];
    }

    /** @return Collection<int, array{icon:string, tone:string, text:string, url:string}> */
    public function for(User $staff): Collection
    {
        $counts = $this->counts();
        $alerts = collect();

        if ($staff->hasPermission('tickets.view') && ($n = $counts['tickets'])) {
            $alerts->push(['icon' => 'life-buoy', 'tone' => 'info', 'url' => route('admin.tickets'),
                'text' => $n.' '.str('ticket')->plural($n).' waiting for a reply']);
        }
        // Paid orders nobody has accepted yet (Orders module: Accept runs the automation).
        if ($staff->hasPermission('orders.view') && $counts['orders'] && ($n = $counts['paid_orders'])) {
            $alerts->push(['icon' => 'shopping-cart', 'tone' => 'info', 'url' => route('admin.orders', ['status' => 'pending']),
                'text' => $n.' paid '.str('order')->plural($n).' waiting to be accepted']);
        }
        if ($staff->hasPermission('invoices.view') && ($n = $counts['overdue'])) {
            $alerts->push(['icon' => 'alarm-clock', 'tone' => 'warn', 'url' => route('admin.invoices', ['status' => 'overdue']),
                'text' => $n.' overdue '.str('invoice')->plural($n)]);
        }
        if ($staff->hasPermission('invoices.view') && ($n = $counts['refund_due'] ?? 0)) {
            $alerts->push(['icon' => 'rotate-ccw', 'tone' => 'bad', 'url' => route('admin.invoices', ['status' => 'refund_due']),
                'text' => $n.' '.str('payment')->plural($n).' to refund: the invoice was closed or had another amount left']);
        }
        // Renewals that reached the due date unpaid (billing:process-overdue alerts staff).
        if ($staff->hasPermission('invoices.view') && ($n = $counts['overdue_alerted'])) {
            $alerts->push(['icon' => 'circle-alert', 'tone' => 'bad', 'url' => route('admin.invoices', ['status' => 'overdue']),
                'text' => $n.' unpaid '.str('renewal')->plural($n).' reached the due date: follow up with the clients']);
        }
        if ($staff->hasPermission('services.manage') && ($n = $counts['service_errors'])) {
            $alerts->push(['icon' => 'server-crash', 'tone' => 'bad', 'url' => route('admin.services', ['errors' => 1]),
                'text' => $n.' '.str('service')->plural($n).' failed to provision or change']);
        }
        // Domain team (and billing): domains waiting to be activated or renewed by hand, registrar errors.
        if ($staff->hasPermission('domains.manage')) {
            if ($n = $counts['domain_tasks']) {
                $alerts->push(['icon' => 'globe', 'tone' => 'warn', 'url' => route('admin.domains', ['tasks' => 1]),
                    'text' => $n.' '.str('domain')->plural($n).' waiting for staff at the registrar']);
            }
            // Owner rule 2: clients asking for the transfer (EPP) code.
            if ($n = $counts['domain_epp']) {
                $alerts->push(['icon' => 'key-round', 'tone' => 'info', 'url' => route('admin.domains', ['epp' => 1]),
                    'text' => $n.' '.str('client')->plural($n).' waiting for an EPP code']);
            }
            if ($n = $counts['domain_errors']) {
                $alerts->push(['icon' => 'globe-lock', 'tone' => 'bad', 'url' => route('admin.domains', ['errors' => 1]),
                    'text' => $n.' '.str('domain')->plural($n).' with a registrar error']);
            }
        }
        // Transfers between currencies: the recipient accepted, staff set the new renewal price and complete them.
        if ($staff->hasPermission('clients.edit') && ($n = $counts['transfers'] ?? 0)) {
            $alerts->push(['icon' => 'arrow-right-left', 'tone' => 'info', 'url' => route('admin.transfers', ['status' => 'awaiting_admin']),
                'text' => $n.' '.str('transfer')->plural($n).' waiting for staff (currency change)']);
        }
        if ($staff->hasRole('admin') && ($late = $counts['cron_late'])) {
            $alerts->push(['icon' => 'timer-off', 'tone' => 'warn', 'url' => route('admin.dashboard').'#automation',
                'text' => $late.' scheduled '.str('task')->plural($late).' not run recently']);
        }

        return $alerts;
    }

    /**
     * Plain array of scalar ints (safe with cache.serializable_classes = false).
     *
     * @return array{tickets:int, overdue:int, overdue_alerted:int, orders:int, paid_orders:int, service_errors:int, domain_tasks:int, domain_epp:int, domain_errors:int, cron_late:int}
     */
    private function counts(): array
    {
        if (app()->runningUnitTests()) {
            return $this->queryCounts();
        }

        if ($this->memo !== null) {
            return $this->memo;
        }

        return $this->memo = Cache::remember(
            self::CACHE_KEY,
            self::CACHE_TTL_SECONDS,
            fn () => $this->queryCounts()
        );
    }

    /** @return array{tickets:int, overdue:int, overdue_alerted:int, orders:int, paid_orders:int, service_errors:int, domain_tasks:int, domain_epp:int, domain_errors:int, cron_late:int} */
    private function queryCounts(): array
    {
        $today = today()->toDateString();

        $inv = DB::table('invoices')
            ->where('type', 'tax')
            ->where('status', 'unpaid')
            ->selectRaw('SUM(CASE WHEN due_at < ? THEN 1 ELSE 0 END) as overdue, SUM(CASE WHEN overdue_alerted_at IS NOT NULL THEN 1 ELSE 0 END) as overdue_alerted', [$today])
            ->first();

        $ord = DB::table('orders')
            ->whereIn('status', Order::FILTERS['pending'])
            ->when(! \App\Support\WhmcsSync::closed(), fn ($q) => $q->whereNull('legacy_whmcs_order_id')) // WHMCS orders are handled in WHMCS
            ->selectRaw("COUNT(*) as pending_review, SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid_pending")
            ->first();

        $dom = DB::table('domains')
            ->where(function ($q) {
                $q->whereNotNull('pending_action')
                    ->orWhereNotNull('manual_task')
                    ->orWhereNotNull('epp_requested_at')
                    ->orWhereNotNull('sync_error');
            })
            ->selectRaw('SUM(CASE WHEN pending_action IS NOT NULL OR manual_task IS NOT NULL THEN 1 ELSE 0 END) as tasks, SUM(CASE WHEN epp_requested_at IS NOT NULL THEN 1 ELSE 0 END) as epp, SUM(CASE WHEN sync_error IS NOT NULL THEN 1 ELSE 0 END) as errors')
            ->first();

        $commands = array_values((array) config('admin.monitored_commands'));
        $stale = now()->subHours((int) config('admin.cron_stale_hours'));
        $ran = empty($commands) ? 0 : (int) CronRun::whereIn('command', $commands)
            ->where('status', 'ok')
            ->where('started_at', '>', $stale)
            ->distinct('command')
            ->count('command');

        return [
            'tickets' => (int) Ticket::whereIn('status', ['open', 'customer_reply'])->count(),
            'overdue' => (int) ($inv->overdue ?? 0),
            'refund_due' => (int) DB::table('payments')->where('status', 'refund_due')->count(),
            'overdue_alerted' => (int) ($inv->overdue_alerted ?? 0),
            'orders' => (int) ($ord->pending_review ?? 0),
            'paid_orders' => (int) ($ord->paid_pending ?? 0),
            'service_errors' => (int) Service::whereNotNull('provisioning_error')->count(),
            'domain_tasks' => (int) ($dom->tasks ?? 0),
            'domain_epp' => (int) ($dom->epp ?? 0),
            'domain_errors' => (int) ($dom->errors ?? 0),
            'cron_late' => max(0, count($commands) - $ran),
            'transfers' => (int) \App\Models\ServiceTransfer::where('status', 'awaiting_admin')->count(),
        ];
    }
}
