<?php

namespace App\Services\Reports;

use App\Models\Domain;
use App\Models\Service;
use App\Models\User;
use App\Services\Pricing\PricingService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Plan-wise sales (blueprint §6) and the client/service status report for the admin dashboard and /{admin}/reports/sales.
 * Sales come from paid GST invoices only (invoices.type = tax, the same rule as Invoice::billable(), so a "Pay all"
 * combined payment never counts twice) and are kept per currency: INR, USD and EUR are never added together.
 * Amounts are the taxable value of each invoice line (before GST); promo discounts are reported as their own line.
 * One grouped query per report, portable across SQLite and MySQL.
 */
class SalesReport
{
    /** key => [label, days] */
    public const PERIODS = [
        '7d' => ['Last 7 days', 7],
        '30d' => ['Last 30 days', 30],
        '1y' => ['Last 12 months', 365],
    ];

    public const DEFAULT_PERIOD = '30d';

    /** Invoice item kinds that are a sale; "discount" is read alongside them. */
    public const KINDS = ['new_service', 'renew_service', 'upgrade_service', 'new_domain', 'renew_domain'];

    public function __construct(private readonly PricingService $pricing) {}

    public static function period(?string $key): string
    {
        return array_key_exists((string) $key, self::PERIODS) ? (string) $key : self::DEFAULT_PERIOD;
    }

    public static function since(string $period): CarbonInterface
    {
        return $period === '1y' ? now()->subYear() : now()->subDays(self::PERIODS[self::period($period)][1]);
    }

    /**
     * @return array<string, array{rows: list<array<string, mixed>>, totals: array<string, float|int>}> currency => report.
     *         Row: type (plan|tld), key, label, group, new_units, new_revenue, renewals, renewal_revenue, upgrades,
     *         upgrade_revenue, total. Rows are sorted by total, biggest first.
     */
    public function sales(string $period): array
    {
        $lines = DB::table('invoice_items as ii')
            ->join('invoices as i', 'i.id', '=', 'ii.invoice_id')
            ->leftJoin('services as s', 's.id', '=', 'ii.service_id')
            ->leftJoin('domains as d', 'd.id', '=', 'ii.domain_id')
            ->where('i.type', 'tax')
            ->where('i.status', 'paid')
            ->where('i.paid_at', '>=', self::since($period))
            ->whereIn('ii.kind', [...self::KINDS, 'discount'])
            ->select('i.currency', 'ii.kind', 's.group as plan_group', 's.plan_slug', 'd.tld')
            ->selectRaw('count(*) as line_count, count(distinct ii.service_id) as service_count, count(distinct ii.domain_id) as domain_count, sum(ii.amount) as revenue')
            ->groupBy('i.currency', 'ii.kind', 's.group', 's.plan_slug', 'd.tld')
            ->get();

        $report = [];
        foreach (array_keys($this->pricing->currencies()) as $code) {
            $report[$code] = ['rows' => [], 'totals' => $this->blankTotals()];
        }

        foreach ($lines as $line) {
            $code = strtoupper((string) $line->currency);
            $report[$code] ??= ['rows' => [], 'totals' => $this->blankTotals()];
            $revenue = round((float) $line->revenue, 2);

            if ($line->kind === 'discount') {
                $report[$code]['totals']['discounts'] += $revenue;
                $report[$code]['totals']['total'] += $revenue;

                continue;
            }

            $isDomain = str_ends_with($line->kind, '_domain');
            $key = $isDomain ? 'tld:'.($line->tld ?? '') : 'plan:'.($line->plan_slug ?? '');
            $row = &$report[$code]['rows'][$key];
            $row ??= $isDomain ? $this->domainRow($line->tld) : $this->planRow($line->plan_slug, $line->plan_group);

            // New sales count each service / domain once (a one-time setup fee is a second line on the same service);
            // renewals and upgrades count every paid line.
            [$count, $sum] = match ($line->kind) {
                'new_service' => ['new_units', 'new_revenue'],
                'new_domain' => ['new_units', 'new_revenue'],
                'upgrade_service' => ['upgrades', 'upgrade_revenue'],
                default => ['renewals', 'renewal_revenue'],
            };
            $row[$count] += (int) match ($line->kind) {
                'new_service' => $line->service_count,
                'new_domain' => $line->domain_count,
                default => $line->line_count,
            };
            $row[$sum] += $revenue;
            $row['total'] += $revenue;
            unset($row);
        }

        foreach ($report as $code => $data) {
            $rows = array_values($data['rows']);
            usort($rows, fn ($a, $b) => [$b['total'], $b['new_units']] <=> [$a['total'], $a['new_units']]);
            foreach ($rows as $row) {
                foreach (['new_units', 'new_revenue', 'renewals', 'renewal_revenue', 'upgrades', 'upgrade_revenue', 'total'] as $field) {
                    $data['totals'][$field] += $row[$field];
                }
            }
            $data['totals'] = array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $data['totals']);
            $report[$code] = ['rows' => $rows, 'totals' => $data['totals']];
        }

        return $report;
    }

    /**
     * Status report: active clients and services, services near renewal (10 / 30 days), suspended services.
     *
     * @return array<string, mixed>
     */
    public function status(int $listSize = 6): array
    {
        $now = now();
        $in10 = $now->copy()->addDays(10);
        $in30 = $now->copy()->addDays(30);
        $active = Service::where('status', 'active');

        return [
            'client_accounts' => User::where('role', 'client')->where('status', 'active')->count(),
            'active_clients' => (clone $active)->distinct()->count('user_id'),
            'active_services' => (clone $active)->count(),
            'renewing_10' => (clone $active)->whereBetween('next_due_at', [$now, $in10])->count(),
            'renewing_30' => (clone $active)->whereBetween('next_due_at', [$now, $in30])->count(),
            'renewing' => (clone $active)->with('user')->whereBetween('next_due_at', [$now, $in30])->orderBy('next_due_at')->limit($listSize)->get(),
            'suspended_count' => Service::where('status', 'suspended')->count(),
            'suspended' => Service::with('user')->where('status', 'suspended')->orderByDesc('suspended_at')->orderByDesc('id')->limit($listSize)->get(),
            'domains_expiring_30' => Domain::where('status', 'active')->whereBetween('expires_at', [$now, $in30])->count(),
        ];
    }

    /** @return list<list<string|int>> CSV rows (header first) for one period, every currency. */
    public function csv(string $period): array
    {
        $out = [['Currency', 'Type', 'Group', 'Item', 'New units', 'New revenue', 'Renewals', 'Renewal revenue', 'Upgrades', 'Upgrade revenue', 'Total (before tax)']];
        foreach ($this->sales($period) as $code => $data) {
            foreach ($data['rows'] as $row) {
                $out[] = [$code, $row['type'] === 'tld' ? 'Domain' : 'Plan', self::cell($row['group']), self::cell($row['label']), $row['new_units'],
                    self::money($row['new_revenue']), $row['renewals'], self::money($row['renewal_revenue']), $row['upgrades'],
                    self::money($row['upgrade_revenue']), self::money($row['total'])];
            }
            if ($data['totals']['discounts'] != 0) {
                $out[] = [$code, 'Discount', '', 'Promo codes and wallet price', '', '', '', '', '', '', self::money($data['totals']['discounts'])];
            }
            if ($data['rows']) {
                $t = $data['totals'];
                $out[] = [$code, 'Total', '', '', $t['new_units'], self::money($t['new_revenue']), $t['renewals'], self::money($t['renewal_revenue']),
                    $t['upgrades'], self::money($t['upgrade_revenue']), self::money($t['total'])];
            }
        }

        return $out;
    }

    private function planRow(?string $slug, ?string $group): array
    {
        $plan = $slug ? $this->pricing->plan($slug) : null;
        $groupName = $group ? ($this->pricing->group($group)['name'] ?? ucfirst($group)) : 'Removed service';

        return $this->row('plan', (string) $slug, $plan['name'] ?? ($slug ?: 'Unknown plan'), $groupName);
    }

    private function domainRow(?string $tld): array
    {
        return $this->row('tld', (string) $tld, $tld ? '.'.ltrim($tld, '.') : 'Removed domain', 'Domains');
    }

    private function row(string $type, string $key, string $label, string $group): array
    {
        return ['type' => $type, 'key' => $key, 'label' => $label, 'group' => $group, 'new_units' => 0, 'new_revenue' => 0.0,
            'renewals' => 0, 'renewal_revenue' => 0.0, 'upgrades' => 0, 'upgrade_revenue' => 0.0, 'total' => 0.0];
    }

    private function blankTotals(): array
    {
        return ['new_units' => 0, 'new_revenue' => 0.0, 'renewals' => 0, 'renewal_revenue' => 0.0, 'upgrades' => 0,
            'upgrade_revenue' => 0.0, 'discounts' => 0.0, 'total' => 0.0];
    }

    private static function money(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }

    /** Spreadsheet formula injection guard for text cells. */
    private static function cell(string $text): string
    {
        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }
}
