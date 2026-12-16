<?php

namespace App\Services\SaluteHost;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only figures from the SaluteHost database for /{admin}/salutehost (administrators only). Only SELECT queries.
 * SaluteHost keeps what was bought in orders.items (JSON, keyed by cart key): type domain (action register / renewal /
 * transfer, price, years), bundle (hosting plan_name + hosting_price, domain_action register / transfer / existing +
 * domain_price), hermes (VPS: name, region), hosting_renewal, hermes_renewal. A paid order has status completed / paid
 * or a payment_date. Each section survives a missing table or column (null = not available) so one change on the
 * SaluteHost side never breaks the page.
 */
class SaluteHostReport
{
    /** Item kinds, in the order they are shown: key => [label, product] */
    public const KINDS = [
        'domain_register' => ['Domain registrations', 'domains'],
        'domain_renew' => ['Domain renewals', 'domains'],
        'domain_transfer' => ['Domain transfers', 'domains'],
        'hosting_new' => ['New hosting', 'hosting'],
        'hosting_renew' => ['Hosting renewals', 'hosting'],
        'vps_new' => ['New VPS', 'vps'],
        'vps_renew' => ['VPS renewals', 'vps'],
    ];

    private Connection $db;

    public function __construct()
    {
        $this->db = DB::connection(SaluteHostSource::CONNECTION);
    }

    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $orders = $this->safe(fn () => $this->paidOrders($from->startOfDay(), $to->endOfDay()));
        $yearStart = CarbonImmutable::now()->startOfMonth()->subMonths(11);
        $year = $this->safe(fn () => $this->paidOrders($yearStart, CarbonImmutable::now()->endOfDay()));

        return [
            'sales' => $orders === null ? null : $this->summarise($orders),
            'months' => $year === null ? null : $this->months($year, $yearStart),
            'pending_orders' => $this->safe(fn () => $this->db->table('orders')->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
                ->where(fn ($q) => $q->whereNotIn('status', ['completed', 'paid'])->orWhereNull('status'))->whereNull('payment_date')->count()),
            'clients' => $this->safe(fn () => [
                'total' => $this->clients()->count(),
                'new' => $this->clients()->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->count(),
            ]),
            'domains' => $this->safe(fn () => [
                'by_status' => $this->countBy('domains', 'status'),
                'expiring' => $this->db->table('domains')->where('status', 'active')->whereBetween('expiry_date', [now(), now()->addDays(30)])->count(),
                'expiring_list' => $this->db->table('domains')->where('status', 'active')->whereBetween('expiry_date', [now(), now()->addDays(30)])
                    ->orderBy('expiry_date')->limit(15)->get(['domain_name', 'expiry_date']),
            ]),
            'hosting' => $this->safe(fn () => [
                'by_status' => $this->countBy('hosting_accounts', 'status'),
                'by_plan' => $this->db->table('hosting_accounts')->whereIn('status', ['active', 'suspended'])
                    ->selectRaw('plan_name, count(*) as total')->groupBy('plan_name')->orderByDesc('total')->limit(12)->pluck('total', 'plan_name'),
            ]),
            'vps' => $this->safe(fn () => [
                'by_status' => $this->countBy('hermes_instances', 'status'),
                'by_region' => $this->db->table('hermes_instances')->whereIn('status', ['active', 'suspended', 'provisioning'])
                    ->selectRaw('region, count(*) as total')->groupBy('region')->orderByDesc('total')->pluck('total', 'region'),
            ]),
            'servers' => $this->safe(fn () => $this->servers()),
            'wallet' => $this->safe(fn () => [
                'held' => (float) $this->db->table('wallets')->sum('balance'),
                'holders' => $this->db->table('wallets')->where('balance', '>', 0)->count(),
                'added' => (float) $this->db->table('wallet_transactions')->where('type', 'credit')
                    ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->sum('amount'),
            ]),
            'tickets' => $this->safe(fn () => $this->db->table('support_tickets')->whereNotIn('status', ['closed', 'resolved'])->count()),
            'recent' => $orders === null ? null : $this->recent($orders),
        ];
    }

    /** @return \Illuminate\Support\Collection<int, object> paid orders with their client email */
    private function paidOrders(CarbonImmutable $from, CarbonImmutable $to)
    {
        return $this->db->table('orders')
            ->leftJoin('users', 'users.id', '=', 'orders.user_id')
            ->whereBetween('orders.created_at', [$from, $to])
            ->where(fn ($q) => $q->whereIn('orders.status', ['completed', 'paid'])->orWhereNotNull('orders.payment_date'))
            ->whereNotIn('orders.status', ['cancelled', 'refunded', 'failed'])
            ->orderByDesc('orders.id')
            ->get(['orders.id', 'orders.items', 'orders.total_amount', 'orders.payment_method', 'orders.transaction_id', 'orders.created_at', 'users.email']);
    }

    /** @return list<array{kind: string, label: string, amount: float}> the lines of one order */
    public static function lines(mixed $items): array
    {
        $items = is_string($items) ? json_decode($items, true) : $items;
        $lines = [];
        foreach (is_array($items) ? $items : [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $price = (float) ($item['price'] ?? 0);
            switch ($item['type'] ?? 'domain') {
                case 'domain':
                    $action = (string) ($item['action'] ?? 'register');
                    $kind = in_array($action, ['renew', 'renewal'], true) ? 'domain_renew' : ($action === 'transfer' ? 'domain_transfer' : 'domain_register');
                    $lines[] = ['kind' => $kind, 'label' => (string) ($item['domain'] ?? $item['name'] ?? 'Domain'), 'amount' => $price];
                    break;
                case 'bundle':
                    $domainPrice = (float) ($item['domain_price'] ?? 0);
                    $action = (string) ($item['domain_action'] ?? 'existing');
                    $hosting = isset($item['hosting_price']) ? (float) $item['hosting_price'] : max(0, $price - $domainPrice);
                    $lines[] = ['kind' => 'hosting_new', 'label' => trim(($item['plan_name'] ?? 'Hosting').' · '.($item['domain_name'] ?? ''), ' ·'), 'amount' => $hosting];
                    if (in_array($action, ['register', 'transfer'], true)) {
                        $lines[] = ['kind' => $action === 'transfer' ? 'domain_transfer' : 'domain_register', 'label' => (string) ($item['domain_name'] ?? 'Domain'), 'amount' => $domainPrice];
                    }
                    break;
                case 'hosting_renewal':
                    $lines[] = ['kind' => 'hosting_renew', 'label' => (string) ($item['name'] ?? $item['label'] ?? 'Hosting renewal'), 'amount' => $price];
                    break;
                case 'hermes':
                    $lines[] = ['kind' => 'vps_new', 'label' => (string) ($item['name'] ?? 'VPS'), 'amount' => $price];
                    break;
                case 'hermes_renewal':
                    $lines[] = ['kind' => 'vps_renew', 'label' => (string) ($item['name'] ?? $item['label'] ?? 'VPS renewal'), 'amount' => $price];
                    break;
            }
        }

        return $lines;
    }

    private function summarise($orders): array
    {
        $kinds = collect(self::KINDS)->map(fn () => ['count' => 0, 'amount' => 0.0])->all();
        $tlds = [];
        foreach ($orders as $order) {
            foreach (self::lines($order->items) as $line) {
                $kinds[$line['kind']]['count']++;
                $kinds[$line['kind']]['amount'] += $line['amount'];
                if (str_starts_with($line['kind'], 'domain_') && str_contains($line['label'], '.')) {
                    $tld = '.'.\Illuminate\Support\Str::after(strtolower($line['label']), '.');
                    $tlds[$tld] = ($tlds[$tld] ?? 0) + 1;
                }
            }
        }
        arsort($tlds);

        return [
            'orders' => $orders->count(),
            'total' => round((float) $orders->sum(fn ($o) => (float) $o->total_amount), 2),
            'kinds' => $kinds,
            'tlds' => array_slice($tlds, 0, 12, true),
            'methods' => $orders->groupBy(fn ($o) => $o->payment_method ?: 'other')->map->count()->sortDesc()->all(),
        ];
    }

    /** Last 12 months, newest first: sales total and the count of each kind. */
    private function months($orders, CarbonImmutable $start): array
    {
        $months = [];
        for ($m = CarbonImmutable::now()->startOfMonth(); $m >= $start; $m = $m->subMonth()) {
            $months[$m->format('Y-m')] = ['label' => $m->format('M Y'), 'orders' => 0, 'total' => 0.0] + array_fill_keys(array_keys(self::KINDS), 0);
        }
        foreach ($orders as $order) {
            $key = CarbonImmutable::parse($order->created_at)->format('Y-m');
            if (! isset($months[$key])) {
                continue;
            }
            $months[$key]['orders']++;
            $months[$key]['total'] += (float) $order->total_amount;
            foreach (self::lines($order->items) as $line) {
                $months[$key][$line['kind']]++;
            }
        }

        return $months;
    }

    private function recent($orders): array
    {
        return $orders->take(25)->map(fn ($o) => [
            'id' => $o->id,
            'email' => $o->email,
            'date' => $o->created_at,
            'total' => (float) $o->total_amount,
            'method' => $o->payment_method,
            'reference' => $o->transaction_id,
            'lines' => collect(self::lines($o->items))->map(fn ($l) => self::KINDS[$l['kind']][0].': '.$l['label'])->implode(', '),
        ])->values()->all();
    }

    /** WHM servers with the hosting accounts placed on each (counted from SaluteHost's own records). */
    private function servers(): array
    {
        $counts = $this->db->table('hosting_accounts')->whereNotNull('server_id')
            ->selectRaw('server_id, status, count(*) as total')->groupBy('server_id', 'status')->get()
            ->groupBy('server_id')->map(fn ($rows) => $rows->pluck('total', 'status')->map(fn ($n) => (int) $n)->all());

        return $this->db->table('whm_servers')->orderBy('id')->get(['id', 'name', 'host', 'server_ip', 'max_accounts', 'status', 'is_default'])
            ->map(fn ($s) => [
                'name' => $s->name, 'host' => $s->host, 'ip' => $s->server_ip, 'status' => $s->status, 'default' => (bool) $s->is_default,
                'max' => (int) $s->max_accounts,
                'active' => $counts[$s->id]['active'] ?? 0,
                'suspended' => $counts[$s->id]['suspended'] ?? 0,
                'pending' => $counts[$s->id]['pending'] ?? 0,
                'cancelled' => $counts[$s->id]['cancelled'] ?? 0,
            ])->all();
    }

    private function clients()
    {
        return $this->db->table('users')->where(fn ($q) => $q->where('role', 'client')->orWhereNull('role'))->whereNull('deleted_at');
    }

    private function countBy(string $table, string $column): array
    {
        return $this->db->table($table)->selectRaw("$column as k, count(*) as total")->groupBy($column)->pluck('total', 'k')
            ->map(fn ($n) => (int) $n)->sortDesc()->all();
    }

    private function safe(callable $read): mixed
    {
        try {
            return $read();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
