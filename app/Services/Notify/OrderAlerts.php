<?php

namespace App\Services\Notify;

use App\Mail\OrderReceived;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Service;
use App\Services\Pricing\PricingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tells the team about orders:
 *   - a new order (placed) and its payment: Telegram to the team chat, email to sales, and to the domain team
 *     (email + optional domain chat) when the order has a domain;
 *   - a reminder every NotifySettings::reminderMinutes() while a PAID order still has a service or domain that is not
 *     active (orders:remind-pending). Unpaid orders get the first alert only, never reminders.
 * Each alert is claimed with an atomic update on orders.alerted_at / paid_alerted_at, so it is sent once even when the
 * checkout and a webhook race. Never includes EPP codes or passwords. Never throws at the caller.
 */
class OrderAlerts
{
    public function __construct(
        private readonly Telegram $telegram,
        private readonly NotifySettings $settings,
        private readonly PricingService $pricing,
    ) {}

    /** OrderPlaced: the first alert. When the order is already paid (wallet checkout) it is also the payment alert. */
    public function placed(Order $order): void
    {
        if (! Order::whereKey($order->id)->whereNull('alerted_at')->update(['alerted_at' => now()])) {
            return;
        }
        $order->refresh();
        $paid = $this->isPaid($order) && Order::whereKey($order->id)->whereNull('paid_alerted_at')->update(['paid_alerted_at' => now()]) > 0;

        $this->announce($order, $paid ? 'paid' : 'new');
    }

    /** By its invoice: an automatic plan may already have made the order active when the alert goes out. */
    private function isPaid(Order $order): bool
    {
        return $order->status === 'paid' || in_array(Invoice::where('order_id', $order->id)->billable()->oldest('id')->value('status'), ['paid', 'partially_refunded'], true);
    }

    /** InvoicePaid: the payment alert for the first (tax) invoice of an order. */
    public function paid(Invoice $invoice): void
    {
        if (! $invoice->order_id || $invoice->isMassPay() || $invoice->type !== 'tax') {
            return;
        }
        $isOrderInvoice = $invoice->items()->whereIn('kind', ['new_service', 'new_domain'])->exists();
        // An order from WHMCS may be for hosting that was still Pending there and is not here: the team must hear of the money.
        $isOrderInvoice = $isOrderInvoice || $invoice->legacy_whmcs_invoice_id;
        if (! $isOrderInvoice || ! Order::whereKey($invoice->order_id)->whereNull('paid_alerted_at')->update(['paid_alerted_at' => now()])) {
            return;
        }
        // The new-order alert is folded into this one when it has not gone out yet.
        Order::whereKey($invoice->order_id)->whereNull('alerted_at')->update(['alerted_at' => now()]);

        $this->announce(Order::findOrFail($invoice->order_id), 'paid');
    }

    /**
     * Sends the "not active yet" reminders that are due. Returns [orders reminded, Telegram messages sent].
     *
     * @return array{0: int, 1: int}
     */
    public function remind(): array
    {
        if (! $this->telegram->configured()) {
            return [0, 0];
        }
        $cutoff = now()->subMinutes($this->settings->reminderMinutes());
        $due = $this->awaitingQuery()
            ->where(fn (Builder $q) => $q->where('last_reminded_at', '<=', $cutoff)
                ->orWhere(fn (Builder $q) => $q->whereNull('last_reminded_at')
                    ->where(fn (Builder $q) => $q->whereNull('paid_alerted_at')->orWhere('paid_alerted_at', '<=', $cutoff))))
            ->with('user')->oldest('id')->limit(200)->get();
        if ($due->isEmpty()) {
            return [0, 0];
        }

        $summaries = $due->map(fn (Order $order) => $this->summary($order) + ['reminder' => (int) $order->reminder_count + 1]);
        $sent = $this->sendReminders($summaries, fn ($html) => $this->telegram->toTeam($html));
        $domainOrders = $summaries->filter(fn ($s) => $s['pending_domains'] !== []);
        if ($domainOrders->isNotEmpty() && $this->settings->domainChatIds() !== []) {
            $sent += $this->sendReminders($domainOrders, fn ($html) => $this->telegram->toDomainTeam($html));
        }

        // Counted as reminded even when Telegram refused, so a broken chat does not retry every run (the failure is audited).
        Order::whereKey($due->modelKeys())->update(['last_reminded_at' => now(), 'reminder_count' => DB::raw('reminder_count + 1')]);

        return [$due->count(), $sent];
    }

    /** Paid orders with something not active yet, oldest first (admin dashboard list). */
    public function awaiting(int $limit = 6): Collection
    {
        return $this->awaitingQuery()->with('user')->oldest('id')->limit($limit)->get()
            ->map(fn (Order $order) => $this->summary($order));
    }

    public function awaitingCount(): int
    {
        return $this->awaitingQuery()->count();
    }

    /** Paid, recent orders that still have a pending / failed service or a domain waiting for the domain team. */
    private function awaitingQuery(): Builder
    {
        return Order::query()
            ->where('status', 'paid')
            ->where('created_at', '>=', now()->subDays((int) config('notify.reminder_max_days', 30)))
            ->when(! \App\Support\WhmcsSync::closed(), fn (Builder $q) => $q->whereNull('legacy_whmcs_order_id')) // WHMCS handles its own orders
            ->where(fn (Builder $q) => $q
                ->whereExists(fn (QueryBuilder $s) => $this->pendingServices($s->selectRaw('1')->from('services')->whereColumn('services.order_id', 'orders.id')))
                ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('domains')->whereColumn('domains.order_id', 'orders.id')
                    ->whereIn('domains.status', (array) config('notify.pending_domain_statuses'))));
    }

    /** A service is not active yet while pending, after a failed control-panel setup, or (VPS) before it is linked to a node. */
    private function pendingServices(QueryBuilder|Builder $q): QueryBuilder|Builder
    {
        return $q->where(fn ($w) => $w->where('services.status', 'pending')
            ->orWhere(fn ($x) => $x->where('services.status', 'active')->where(fn ($y) => $y->whereNotNull('services.provisioning_error')
                ->when(config('notify.vps_needs_node', true), fn ($z) => $z->orWhere(fn ($v) => $v
                    ->whereIn('services.group', Service::SERVER_GROUPS)->whereNull('services.vps_node_id')->whereNull('services.server_id'))))));
    }

    /** Plain data about an order for Telegram, mail and the dashboard. No secrets. */
    public function summary(Order $order): array
    {
        $order->loadMissing('user');
        $invoice = Invoice::where('order_id', $order->id)->billable()->oldest('id')->with('items')->first();
        $items = $invoice?->items ?? collect();
        $domainMeta = $items->where('kind', 'new_domain')->keyBy('domain_id');
        $serviceLines = $items->where('kind', 'new_service')->reject(fn ($i) => ($i->meta['setup'] ?? false))->keyBy('service_id');

        $domains = Domain::where('order_id', $order->id)->orderBy('id')->get(['id', 'name', 'status'])
            ->map(fn (Domain $d) => [
                'name' => $d->name,
                'action' => $domainMeta->get($d->id)?->meta['action'] ?? 'register',
                'years' => (int) ($domainMeta->get($d->id)?->meta['years'] ?? 1),
                'status' => $d->status,
            ]);

        $pendingServices = $this->pendingServices(Service::where('order_id', $order->id))->orderBy('id')
            ->get(['id', 'plan_slug', 'group', 'domain', 'status', 'provisioning_error', 'vps_node_id'])
            ->map(fn (Service $s) => ($serviceLines->get($s->id)?->description ?? $s->plan_slug).': '.match (true) {
                filled($s->provisioning_error) => 'setup failed ('.Str::limit((string) $s->provisioning_error, 120).')',
                $s->status === 'pending' => 'waiting to be set up',
                default => 'server not linked to a VPS node yet',
            })->all();

        $pendingDomains = $domains->whereIn('status', (array) config('notify.pending_domain_statuses'))
            ->map(fn ($d) => $d['name'].': '.$d['action'].', '.$d['years'].' '.Str::plural('year', $d['years'])
                .($d['status'] === 'pending_transfer' ? ' (transfer in progress)' : ''))->values()->all();

        return [
            'id' => $order->id,
            'number' => $order->number,
            'client' => (string) $order->user?->name,
            'email' => (string) $order->user?->email,
            'company' => (string) ($order->user?->company ?? ''),
            'placed_by' => $order->placed_by_id ? (string) ($order->placedBy?->name ?? 'staff') : null, // admin "Add new order"
            'paid' => $this->isPaid($order),
            'total' => $this->pricing->format((float) ($invoice?->total ?? $order->total), $order->currency, 2),
            'items' => $items->reject(fn ($i) => $i->kind === 'discount' || ($i->meta['setup'] ?? false))->pluck('description')->values()->all(),
            'discount' => $items->firstWhere('kind', 'discount')?->description,
            'domains' => $domains->all(),
            'pending_services' => $pendingServices,
            'pending_domains' => $pendingDomains,
            'placed_at' => $order->created_at,
            // Fraud check: null when not checked (staff orders, older orders).
            'risk' => $order->risk_score === null ? null : ['score' => (int) $order->risk_score, 'level' => $order->riskLevel(), 'reasons' => (array) ($order->risk_reasons ?? [])],
            'link' => $this->link($order, $invoice),
        ];
    }

    private function link(Order $order, ?Invoice $invoice): ?string
    {
        try {
            return match (true) {
                Route::has('admin.orders.show') => route('admin.orders.show', $order),
                $invoice !== null => route('admin.invoices.show', $invoice),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
    }

    /** $kind: new (unpaid) or paid. */
    private function announce(Order $order, string $kind): void
    {
        try {
            $summary = $this->summary($order);
            $hasDomain = $summary['domains'] !== [];

            $html = $this->orderMessage($summary, $kind);
            $this->telegram->toTeam($html);
            if ($hasDomain) {
                $this->telegram->toDomainTeam($html);
            }

            $this->mail($this->settings->salesEmails(), new OrderReceived($summary, $kind, 'sales'));
            if ($hasDomain) {
                $this->mail(array_diff($this->settings->domainEmails(), $this->settings->salesEmails()), new OrderReceived($summary, $kind, 'domains'));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function mail(array $to, OrderReceived $mail): void
    {
        if ($to === []) {
            return;
        }
        try {
            Mail::to(array_values($to))->queue($mail);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function orderMessage(array $s, string $kind): string
    {
        $e = fn ($v) => Telegram::e((string) $v);
        $lines = [
            '<b>'.($kind === 'paid' ? 'Order paid' : 'New order').': '.$e($s['number']).'</b> · '.($s['paid'] ? 'Paid' : 'Unpaid'),
            'Client: '.$e($s['client']).($s['company'] ? ' ('.$e($s['company']).')' : '').' · '.$e($s['email']),
        ];
        if (! empty($s['placed_by'])) {
            $lines[] = 'Placed by staff: '.$e($s['placed_by']);
        }
        $lines[] = '';
        foreach ($s['items'] as $item) {
            $lines[] = '• '.$e($item);
        }
        if ($s['discount']) {
            $lines[] = '• '.$e($s['discount']);
        }
        $lines[] = '';
        $lines[] = 'Total: <b>'.$e($s['total']).'</b>';
        if (! empty($s['risk'])) {
            $risk = $s['risk'];
            $lines[] = ($risk['level'] === 'high' ? '⚠️ ' : '').'Fraud check: <b>'.ucfirst($risk['level']).' risk ('.$risk['score'].'/100)</b>'
                .($risk['reasons'] ? ': '.$e(implode('; ', $risk['reasons'])) : '');
        }
        if ($s['domains'] !== []) {
            $lines[] = 'Domain team: '.collect($s['domains'])->map(fn ($d) => $e($d['name']).' ('.$e($d['action']).', '.$d['years'].' '.Str::plural('yr', $d['years']).')')->implode(', ');
        }
        if (! $s['paid']) {
            $lines[] = '<i>Not paid yet: activate after payment.</i>';
        }
        if ($s['link']) {
            $lines[] = '<a href="'.$e($s['link']).'">Open in admin</a>';
        }

        return implode("\n", $lines);
    }

    /** One message per order, or one combined message when more than notify.reminder_batch are due. */
    private function sendReminders(Collection $summaries, callable $send): int
    {
        $e = fn ($v) => Telegram::e((string) $v);
        $pending = fn ($s) => array_merge($s['pending_services'], $s['pending_domains']);

        if ($summaries->count() > (int) config('notify.reminder_batch', 3)) {
            $lines = ['<b>'.$summaries->count().' paid orders are waiting for activation</b>', ''];
            foreach ($summaries->take(40) as $s) {
                $lines[] = '• '.($s['link'] ? '<a href="'.$e($s['link']).'">'.$e($s['number']).'</a>' : $e($s['number']))
                    .' · '.$e($s['client']).' · '.$e(Str::limit(implode('; ', $pending($s)), 160)).' · '.$this->age($s['placed_at']);
            }
            if ($summaries->count() > 40) {
                $lines[] = '…and '.($summaries->count() - 40).' more.';
            }

            return (int) $send(implode("\n", $lines));
        }

        $sent = 0;
        foreach ($summaries as $s) {
            $lines = [
                '<b>Reminder: '.$e($s['number']).' is paid but not active</b> · '.$this->age($s['placed_at']).' · reminder #'.$s['reminder'],
                'Client: '.$e($s['client']).' · '.$e($s['email']),
                '',
            ];
            foreach ($pending($s) as $line) {
                $lines[] = '• '.$e($line);
            }
            if ($s['link']) {
                $lines[] = '<a href="'.$e($s['link']).'">Open in admin</a>';
            }
            $sent += (int) $send(implode("\n", $lines));
        }

        return $sent;
    }

    private function age(mixed $at): string
    {
        return $at ? 'ordered '.Carbon::parse($at)->diffForHumans() : '';
    }
}
