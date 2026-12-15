<?php

namespace App\Services\Notify;

use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Throwable;

/**
 * Daily renewal summary for the team Telegram chat (owner, 2026-12-15, billing:renewals-digest): today's unpaid invoices
 * (number, client, email, amount, the domains / services on it), domains expiring today and services due today that
 * have no unpaid invoice yet, how many clients that is, and a count for the next 7 days. WHMCS rows count too: while
 * WHMCS bills them the team still wants to know. Long lists go out in several messages.
 */
class RenewalDigest
{
    /** Stay under Telegram's 4096-character limit per message. */
    private const CHUNK = 3800;

    public function __construct(private readonly Telegram $telegram, private readonly PricingService $pricing) {}

    /** @return array{invoices:int, domains:int, services:int, clients:int, messages:int} */
    public function send(?Carbon $day = null): array
    {
        $day ??= now('Asia/Kolkata');
        $date = $day->toDateString();

        $invoices = Invoice::billable()->where('status', 'unpaid')->whereDate('due_at', $date)
            ->with(['user:id,name,email,client_number', 'items.domain:id,name', 'items.service:id,domain,plan_slug'])->orderBy('id')->get();
        $onInvoice = $invoices->flatMap->items;
        $domains = Domain::whereDate('expires_at', $date)->whereIn('status', ['active', 'expired'])
            ->whereNotIn('id', $onInvoice->pluck('domain_id')->filter()->all() ?: [0])->with('user:id,name,email')->orderBy('name')->get();
        $services = Service::whereDate('next_due_at', $date)->whereIn('status', ['active', 'suspended'])
            ->whereNotIn('id', $onInvoice->pluck('service_id')->filter()->all() ?: [0])->with('user:id,name,email')->orderBy('id')->get();
        $clients = $invoices->pluck('user_id')->merge($domains->pluck('user_id'))->merge($services->pluck('user_id'))->unique()->count();

        $e = fn ($v) => Telegram::e((string) $v);
        $lines = ['<b>📅 Renewals due today, '.$e($day->format('j M Y')).'</b>'];
        if ($clients === 0) {
            $lines[] = 'Nothing is due today.';
        } else {
            $lines[] = $clients.' '.Str::plural('client', $clients).' · '.$invoices->count().' unpaid '.Str::plural('invoice', $invoices->count())
                .($invoices->isNotEmpty() ? ' ('.$e($this->totals($invoices)).')' : '');
        }

        if ($invoices->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '<b>Unpaid invoices due today</b>';
            foreach ($invoices as $inv) {
                $what = $inv->items->map(fn ($i) => $i->domain?->name ?? $i->service?->domain ?? Str::limit((string) $i->description, 50))->filter()->unique()->take(4)->implode(', ');
                $lines[] = '• '.$this->link('admin.invoices.show', $inv->id, 'Invoice '.$inv->displayNumber())
                    .' · '.$e($this->pricing->format((float) $inv->total, $inv->currency, 2))
                    ."\n   ".$e($inv->user?->name).' · '.$e($inv->user?->email).($what !== '' ? "\n   ".$e($what) : '');
            }
        }
        if ($domains->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '<b>Domains expiring today (no unpaid invoice)</b>';
            foreach ($domains as $d) {
                $lines[] = '• '.$e($d->name).' · '.$e($d->user?->name).' · '.$e($d->user?->email).($d->auto_renew ? '' : ' · no renewal invoice');
            }
        }
        if ($services->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '<b>Services due today (no unpaid invoice)</b>';
            foreach ($services as $s) {
                $lines[] = '• '.$e($s->domain ?: $s->plan_slug).' · '.$e($s->user?->name).' · '.$e($s->user?->email);
            }
        }

        $to = $day->copy()->addDays(7)->toDateString();
        $next = $day->copy()->addDay()->toDateString();
        $lines[] = '';
        $lines[] = 'Next 7 days: '.Invoice::billable()->where('status', 'unpaid')->whereDate('due_at', '>=', $next)->whereDate('due_at', '<=', $to)->count().' invoices due, '
            .Domain::whereIn('status', ['active'])->whereDate('expires_at', '>=', $next)->whereDate('expires_at', '<=', $to)->count().' domains expire.';

        $messages = 0;
        foreach ($this->chunks($lines) as $html) {
            $messages += $this->telegram->toTeam($html) ? 1 : 0;
        }

        return ['invoices' => $invoices->count(), 'domains' => $domains->count(), 'services' => $services->count(), 'clients' => $clients, 'messages' => $messages];
    }

    private function totals($invoices): string
    {
        return $invoices->groupBy('currency')
            ->map(fn ($group, $currency) => $this->pricing->format((float) $group->sum('total'), (string) $currency, 2))->implode(' + ');
    }

    /** @return list<string> */
    private function chunks(array $lines): array
    {
        $chunks = [];
        $current = '';
        foreach ($lines as $line) {
            if ($current !== '' && mb_strlen($current) + mb_strlen($line) + 1 > self::CHUNK) {
                $chunks[] = rtrim($current);
                $current = '';
            }
            $current .= $line."\n";
        }
        if (trim($current) !== '') {
            $chunks[] = rtrim($current);
        }

        return $chunks;
    }

    private function link(string $route, mixed $id, string $text): string
    {
        $label = Telegram::e($text);
        try {
            if ($id && Route::has($route)) {
                return '<a href="'.Telegram::e(route($route, $id)).'">'.$label.'</a>';
            }
        } catch (Throwable) {
        }

        return $label;
    }
}
