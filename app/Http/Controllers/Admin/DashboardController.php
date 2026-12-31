<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CronRun;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Reports\SalesReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Revenue, workload and automation health. Owner 2026-12-19: each revenue card shows ALL sales converted into its
 * currency (rates from Admin > Pricing, currencies.exchange_rate), with the amount actually billed in that currency below.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $currencies = array_keys(app(\App\Services\Pricing\PricingService::class)->currencies());
        // Months are Indian months; the database keeps UTC.
        $ist = now('Asia/Kolkata')->startOfMonth();
        $monthStart = $ist->copy()->utc();
        $paid = fn ($from, $to = null) => Invoice::billable()->whereIn('status', SalesReport::SOLD)->where('paid_at', '>=', $from)
            ->when($to, fn ($q) => $q->where('paid_at', '<', $to))
            ->selectRaw('currency, sum(total) as total, sum(subtotal) as net, count(*) as invoices')
            ->groupBy('currency')->get()->keyBy('currency');

        $stale = now()->subHours((int) config('admin.cron_stale_hours'));
        $cron = collect(config('admin.monitored_commands'))->mapWithKeys(function (string $command) use ($stale) {
            $last = CronRun::where('command', $command)->latest('started_at')->first();
            $lastOk = CronRun::where('command', $command)->where('status', 'ok')->latest('started_at')->first();

            return [$command => [
                'last' => $last,
                'healthy' => $lastOk && $lastOk->started_at->greaterThan($stale) && $last?->status !== 'failed',
            ]];
        });

        // Paid revenue per currency for the last six months (one query per month keeps it portable across SQLite and MySQL).
        $series = [];
        foreach (range(5, 0) as $back) {
            $start = $ist->copy()->subMonthsNoOverflow($back);
            $month = $paid($start->copy()->utc(), $start->copy()->addMonthNoOverflow()->utc());
            foreach ($currencies as $code) {
                $series[$code][] = ['label' => $start->format('M'), 'month' => $start->format('F Y'), 'total' => (float) ($month[$code]->total ?? 0), 'invoices' => (int) ($month[$code]->invoices ?? 0)];
            }
        }

        // Every currency's figures converted into each card's currency (amount / rate[from] * rate[to]).
        $rates = collect(app(\App\Services\Pricing\PricingService::class)->currencies())->map(fn ($m) => (float) ($m['exchange_rate'] ?? 1) ?: 1.0)->all();
        $thisMonth = $paid($monthStart);
        $lastMonth = $paid($ist->copy()->subMonthNoOverflow()->utc(), $monthStart);
        // Refunds are shown next to the sales, never taken off them (owner 2026-12-31).
        $refunds = collect(SalesReport::refunds($monthStart))->map(fn ($r) => (object) $r);
        $unpaid = Invoice::billable()->where('status', 'unpaid')->selectRaw('currency, sum(total) as total, count(*) as invoices')->groupBy('currency')->get()->keyBy('currency');
        // What is still open: part payments (WHMCS invoices) are taken off, like Invoice::balance().
        $part = \App\Models\Payment::where('payments.status', 'captured')->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->whereIn('payments.invoice_id', Invoice::billable()->where('status', 'unpaid')->select('id'))
            ->groupBy('invoices.currency')->selectRaw('invoices.currency as code, sum(payments.amount) as paid')->pluck('paid', 'code');
        $unpaid->each(fn ($row, $code) => $row->total = max(0, round((float) $row->total - (float) ($part[$code] ?? 0), 2)));
        $sum = function ($rows, string $field, string $to) use ($rates): float {
            $total = 0.0;
            foreach ($rows as $from => $row) {
                $total += (float) ($row->{$field} ?? 0) / ($rates[$from] ?? 1.0) * ($rates[$to] ?? 1.0);
            }

            return round($total, 2);
        };
        $combined = [];
        foreach ($currencies as $code) {
            $combined[$code] = [
                'now' => $sum($thisMonth, 'total', $code),
                'net' => $sum($thisMonth, 'net', $code),
                'refunds' => $sum($refunds, 'total', $code),
                'before' => $sum($lastMonth, 'total', $code),
                'unpaid' => $sum($unpaid, 'total', $code),
                'unpaid_count' => (int) $unpaid->sum('invoices'),
                'series' => array_map(function ($i) use ($series, $currencies, $rates, $code) {
                    $point = $series[$code][$i];
                    $point['total'] = round(array_sum(array_map(fn ($from) => $series[$from][$i]['total'] / ($rates[$from] ?? 1.0) * ($rates[$code] ?? 1.0), $currencies)), 2);
                    $point['invoices'] = array_sum(array_map(fn ($from) => $series[$from][$i]['invoices'], $currencies));

                    return $point;
                }, array_keys($series[$code])),
            ];
        }

        // Plan-wise sales + status report (blueprint §6), only for roles that see sales figures.
        $period = SalesReport::period($request->query('period'));
        $report = $request->user()->hasPermission('reports.view') ? app(SalesReport::class) : null;

        return view('admin.dashboard', [
            'period' => $period,
            'sales' => $report?->sales($period) ?? [],
            'salesStatus' => $report?->status() ?? [],
            'series' => $series,
            'newClients' => User::where('role', 'client')->where('created_at', '>=', $monthStart)->count(),
            'thisMonth' => $thisMonth,
            'lastMonth' => $lastMonth,
            'unpaid' => $unpaid,
            'combined' => $combined,
            'defaultCurrency' => app(\App\Services\Pricing\PricingService::class)->defaultCurrency(),
            'overdue' => Invoice::billable()->where('status', 'unpaid')->whereDate('due_at', '<', today())->count(),
            'counts' => [
                'clients' => User::where('role', 'client')->where('status', 'active')->count(),
                'services' => Service::where('status', 'active')->count(),
                'suspended' => Service::where('status', 'suspended')->count(),
                'domains' => Domain::where('status', 'active')->count(),
                'tickets' => Ticket::whereIn('status', ['open', 'customer_reply'])->count(),
            ],
            'provisioningErrors' => Service::whereNotNull('provisioning_error')->count(),
            'domainErrors' => Domain::whereNotNull('sync_error')->count(),
            'cron' => $cron,
            'currencies' => $currencies,
            'recent' => AuditLog::with('user')->latest('id')->limit(8)->get(),
            'waitingTickets' => Ticket::with('user')->whereIn('status', ['open', 'customer_reply'])->orderBy('last_reply_at')->limit(6)->get(),
            'awaiting' => app(\App\Services\Notify\OrderAlerts::class)->awaiting(6), // paid orders not active yet
        ]);
    }
}
