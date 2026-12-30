<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Quote;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Models\WalletTransaction;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The log of a client, or of all clients, like the WHMCS client log (owner 2026-12-28): emails and reminders sent, tickets and
 * replies, invoices, payments, orders, wallet, sign-ins and every change. Read from the tables that hold them, newest first,
 * so what happened before this page existed is there too.
 */
class ActivityLog
{
    public const TYPES = [
        '' => 'Everything',
        'reminders' => 'Reminders sent',
        'emails' => 'All emails',
        'tickets' => 'Tickets and replies',
        'invoices' => 'Invoices and payments',
        'services' => 'Orders and services',
        'domains' => 'Domains and DNS',
        'changes' => 'Client details changed',
        'logins' => 'Sign-ins',
    ];

    /** Emails that remind a client to pay or renew. */
    public const REMINDERS = ['ExpiryReminderMail', 'InvoiceReminder'];

    private const PER_PAGE = 50;

    /** Deep pages read everything before them; the filters reach older lines. */
    private const MAX_PAGE = 200;

    /** Audit actions per type (prefixes). */
    private const ACTIONS = [
        'tickets' => ['ticket.'],
        'invoices' => ['invoice.', 'quote.', 'usdt.'],
        'services' => ['order.', 'service.', 'vps.', 'server.', 'transfer.'],
        'domains' => ['domain.', 'dns.'],
        'changes' => ['client.details_changed', 'client.email_changed', 'client.support_pin', 'user.', 'two_factor.', 'account.', 'auth.password'],
        'logins' => ['login', 'client.login_as', 'mcp.app_authorized', 'mcp.token'],
    ];

    /** Audit lines that another source already shows with more detail. */
    private const HIDDEN = ['ticket.staff_reply', 'ticket.staff_opened', 'invoice.emailed', 'invoice.created_by_staff', 'order.created_by_staff', 'client.email_resent'];

    private const LABELS = [
        'login' => 'Signed in', 'client.login_as' => 'Staff signed in as this client', 'client.login_as_ended' => 'Staff left the client account',
        'client.details_changed' => 'Client details changed', 'service.changed' => 'Service changed', 'domain.changed' => 'Domain changed',
        'client.email_changed' => 'Login email changed', 'client.created' => 'Client account created', 'user.updated' => 'Account access changed',
        'domain.marked_active' => 'Domain marked active', 'domain.marked_renewed' => 'Domain marked renewed', 'invoice.marked_paid' => 'Payment recorded by staff',
    ];

    /** @param  User|EloquentBuilder|null  $clients  one client, a client search, or null = everybody */
    public function page(User|EloquentBuilder|null $clients, string $type, ?CarbonInterface $from, ?CarbonInterface $to): Paginator
    {
        $page = min(self::MAX_PAGE, Paginator::resolveCurrentPage());
        $limit = $page * self::PER_PAGE + 1;
        $union = null;
        foreach ($this->sources($type) as [$query, $at, $client]) {
            if ($clients instanceof User) {
                $query->where($client, $clients->id);
            } elseif ($clients) {
                $query->whereIn($client, (clone $clients)->select('users.id'));
            }
            $query->when($from, fn ($q) => $q->where($at, '>=', $from))->when($to, fn ($q) => $q->where($at, '<', $to))
                ->whereNotNull($at)->orderByDesc($at)->limit($limit); // each source gives at most what this page can need
            $part = DB::query()->fromSub($query, 's')->select('*');
            $union = $union ? $union->unionAll($part) : $part;
        }
        $rows = DB::query()->fromSub($union, 'log')->orderByDesc('at')->orderByDesc('id')->offset(($page - 1) * self::PER_PAGE)->limit(self::PER_PAGE + 1)->get();
        if ($page === self::MAX_PAGE) {
            $rows = $rows->take(self::PER_PAGE);
        }

        return (new Paginator($rows, self::PER_PAGE, $page, ['path' => Paginator::resolveCurrentPath()]))
            ->setCollection($this->entries($rows->take(self::PER_PAGE)))->withQueryString();
    }

    /** How often this client was reminded and written to, for the top of the log. */
    public function summary(User $client): array
    {
        $reminders = EmailLog::where('user_id', $client->id)->whereIn('mailable', self::REMINDERS);

        return [
            'reminders' => (clone $reminders)->count(),
            'last_reminder' => (clone $reminders)->latest('id')->value('created_at'),
            'emails' => EmailLog::where('user_id', $client->id)->count(),
            'tickets' => $client->tickets()->count(),
            'unpaid' => Invoice::billable()->where('user_id', $client->id)->where('status', 'unpaid')->count(),
        ];
    }

    /** @return list<array{0: Builder, 1: string, 2: string}> query (src, id, at), its date column and its client column */
    private function sources(string $type): array
    {
        $all = $type === '';
        $row = fn (string $src, string $table, string $at) => DB::table($table)->selectRaw("'{$src}' as src, {$table}.id as id, {$at} as at");
        $list = [];
        if ($all || $type === 'emails' || $type === 'reminders') {
            $list[] = [$row('email', 'email_logs', 'email_logs.created_at')->when($type === 'reminders', fn ($q) => $q->whereIn('mailable', self::REMINDERS)), 'email_logs.created_at', 'email_logs.user_id'];
        }
        if ($all || $type === 'tickets') {
            $list[] = [$row('ticket', 'ticket_messages', 'ticket_messages.created_at')->join('tickets', 'tickets.id', '=', 'ticket_messages.ticket_id'), 'ticket_messages.created_at', 'tickets.user_id'];
        }
        if ($all || $type === 'invoices') {
            $invoices = fn (string $src, string $at) => $row($src, 'invoices', $at)->where('invoices.type', 'tax');
            $list[] = [$invoices('invoice', 'invoices.created_at'), 'invoices.created_at', 'invoices.user_id'];
            $list[] = [$invoices('paid', 'invoices.paid_at'), 'invoices.paid_at', 'invoices.user_id'];
            $list[] = [$row('wallet', 'wallet_transactions', 'wallet_transactions.created_at'), 'wallet_transactions.created_at', 'wallet_transactions.user_id'];
        }
        if ($all || $type === 'services') {
            $list[] = [$row('order', 'orders', 'orders.created_at'), 'orders.created_at', 'orders.user_id'];
        }
        if ($all || isset(self::ACTIONS[$type])) {
            $list[] = [$row('audit', 'audit_logs', 'audit_logs.created_at')->whereNotNull('audit_logs.client_id')->whereNotIn('action', self::HIDDEN)
                ->where('action', 'not like', 'wallet.%') // the wallet lines themselves are listed
                ->when(! $all, fn ($q) => $q->where(function ($w) use ($type) {
                    foreach (self::ACTIONS[$type] as $prefix) {
                        $w->orWhere('action', 'like', $prefix.'%');
                    }
                })), 'audit_logs.created_at', 'audit_logs.client_id'];
        }

        return $list;
    }

    /** @return Collection<int, array{at: CarbonInterface, client: ?User, icon: string, title: string, detail: list<string>, body: ?string, by: string, ip: ?string, url: ?string}> */
    private function entries(Collection $rows): Collection
    {
        $ids = $rows->groupBy('src')->map(fn ($r) => $r->pluck('id')->all());
        $load = fn (string $src, EloquentBuilder $query) => isset($ids[$src]) ? $query->findMany($ids[$src])->keyBy('id') : collect();
        $messages = $load('ticket', TicketMessage::with('ticket.user'));
        $records = [
            'email' => $load('email', EmailLog::with('user', 'sentBy')),
            'ticket' => $messages,
            'invoice' => $load('invoice', Invoice::with('user', 'items')),
            'paid' => $load('paid', Invoice::with('user', 'payments')),
            'wallet' => $load('wallet', WalletTransaction::with('user', 'staff')),
            'order' => $load('order', Order::with('user')),
            'audit' => $load('audit', AuditLog::with('user', 'client', 'subject')),
        ];
        $first = $messages->isEmpty() ? collect() : TicketMessage::whereIn('ticket_id', $messages->pluck('ticket_id')->unique())->selectRaw('min(id) as id')->groupBy('ticket_id')->pluck('id')->flip();
        $madeBy = AuditLog::with('user')->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('action', 'invoice.created_by_staff')->whereIn('subject_id', $ids['invoice'] ?? [0]))
            ->orWhere(fn ($w) => $w->where('action', 'order.created_by_staff')->whereIn('subject_id', $ids['order'] ?? [0])))
            ->get()->keyBy(fn ($a) => Str::before($a->action, '.').$a->subject_id);

        return $rows->map(function ($row) use ($records, $first, $madeBy) {
            $record = $records[$row->src][$row->id] ?? null;
            if (! $record) {
                return null; // deleted a moment ago
            }
            $entry = match ($row->src) {
                'email' => $this->email($record),
                'ticket' => $this->ticket($record, isset($first[$record->id])),
                'invoice' => $this->invoice($record, $madeBy->get('invoice'.$record->id)?->user),
                'paid' => $this->paid($record),
                'wallet' => ['icon' => 'wallet', 'title' => 'Wallet: '.$record->label(), 'by' => $record->staff?->name ?? 'System', 'url' => null,
                    'detail' => [($record->type === 'debit' ? '-' : '+').$record->currency.' '.number_format((float) $record->amount, 2), (string) ($record->reference ?: $record->note)]],
                'order' => ['icon' => 'shopping-cart', 'title' => 'Order '.$record->number.' placed', 'detail' => [$record->currency.' '.number_format((float) $record->total, 2)],
                    'by' => $madeBy->get('order'.$record->id)?->user?->name ?? ($record->legacy_whmcs_order_id ? 'WHMCS' : 'Client'), 'url' => $this->url('orders.show', $record)],
                default => $this->audit($record),
            };
            $entry['detail'] = array_values(array_filter($entry['detail'], fn ($line) => $line !== ''));

            return $entry + ['at' => $row->src === 'paid' ? $record->paid_at : $record->created_at, 'body' => null, 'ip' => null,
                'client' => $row->src === 'ticket' ? $record->ticket?->user : ($row->src === 'audit' ? $record->client : $record->user)];
        })->filter()->values();
    }

    private function email(EmailLog $mail): array
    {
        $reminder = in_array($mail->mailable, self::REMINDERS, true);

        return ['icon' => $reminder ? 'calendar-clock' : 'mail', 'title' => ($reminder ? 'Reminder emailed: ' : 'Email sent: ').$mail->subject, 'detail' => ['To '.$mail->to_email],
            'body' => $mail->body, 'by' => $mail->sentBy?->name ?? 'System', 'url' => null];
    }

    private function ticket(TicketMessage $message, bool $first): array
    {
        $ticket = $message->ticket;

        return ['icon' => $first ? 'ticket' : 'reply', 'title' => 'Ticket #'.$ticket->number.($first ? ' opened' : ($message->is_staff ? ': staff replied' : ': client replied')),
            'detail' => [$ticket->subject], 'by' => $message->author_name.($message->is_staff ? '' : ' (client)'), 'url' => $this->url('tickets.show', $ticket)];
    }

    private function invoice(Invoice $invoice, ?User $staff): array
    {
        return ['icon' => 'receipt-indian-rupee', 'title' => $this->number($invoice).' created', 'url' => $this->url('invoices.show', $invoice),
            'detail' => [$this->total($invoice), $invoice->billedItems()->take(3)->map(fn ($i) => Str::limit($i->publicDescription(), 80))->implode('; ')],
            'by' => $staff?->name ?? ($invoice->legacy_whmcs_invoice_id ? 'WHMCS' : 'Client or system')];
    }

    private function paid(Invoice $invoice): array
    {
        $payment = $invoice->payments->where('status', 'captured')->last();

        return ['icon' => 'credit-card', 'title' => $this->number($invoice).' paid', 'url' => $this->url('invoices.show', $invoice),
            'detail' => [$this->total($invoice), $payment ? $payment->methodLabel().($payment->reference() !== '' ? ', transaction ID '.$payment->reference() : '') : ''],
            'by' => $invoice->legacy_whmcs_invoice_id ? 'WHMCS' : 'Payment'];
    }

    private function audit(AuditLog $line): array
    {
        $meta = (array) $line->meta;
        $subject = $line->subject;
        $detail = [match (true) {
            $subject instanceof Domain => $subject->name,
            $subject instanceof Service => $subject->name().($subject->domain ? ' ('.$subject->domain.')' : ''),
            $subject instanceof Invoice => $this->number($subject),
            $subject instanceof Ticket => 'Ticket #'.$subject->number,
            $subject instanceof Order, $subject instanceof Quote => class_basename($subject).' '.$subject->number,
            default => '',
        }];
        foreach ((array) ($meta['changes'] ?? []) as $label => $change) {
            $detail[] = "{$label}: ".($change['from'] ?? '').' → '.($change['to'] ?? '');
        }
        $by = $line->user?->name ?? ($meta['via'] ?? 'System');
        if (isset($meta['by_staff']) && is_int($meta['by_staff'])) {
            $by = (User::whereKey($meta['by_staff'])->value('name') ?? 'Staff').', signed in as the client';
        } elseif ($line->user_id && $line->user_id === $line->client_id) {
            $by .= ' (client)';
        }
        unset($meta['changes'], $meta['by_staff'], $meta['via'], $meta['client'], $meta['staff']);
        foreach ($meta as $key => $value) {
            if (is_scalar($value) && $value !== '') {
                $detail[] = Str::of((string) $key)->replace('_', ' ')->ucfirst().': '.(is_bool($value) ? ($value ? 'yes' : 'no') : Str::limit((string) $value, 160));
            }
        }

        return ['icon' => match (Str::before($line->action, '.')) {
            'login', 'admin' => 'log-in', 'domain', 'dns' => 'globe', 'service', 'vps', 'server' => 'server', 'invoice', 'quote', 'usdt' => 'receipt-indian-rupee',
            'client', 'user' => 'pencil', default => 'scroll-text',
        }, 'title' => self::LABELS[$line->action] ?? ucfirst(str_replace(['.', '_'], ' ', $line->action)), 'detail' => $detail, 'by' => $by, 'ip' => $line->ip_address,
            'url' => match (true) {
                $subject instanceof Domain => $this->url('domains.show', $subject),
                $subject instanceof Service => $this->url('services.show', $subject),
                $subject instanceof Invoice => $this->url('invoices.show', $subject),
                $subject instanceof Order => $this->url('orders.show', $subject),
                $subject instanceof Ticket => $this->url('tickets.show', $subject),
                default => null,
            }];
    }

    /** "Invoice AH/2026-27/00001", "Proforma P-000001". */
    private function number(Invoice $invoice): string
    {
        return Str::startsWith($number = $invoice->displayNumber(), 'Proforma') ? $number : 'Invoice '.$number;
    }

    private function total(Invoice $invoice): string
    {
        return $invoice->currency.' '.number_format((float) $invoice->total, 2);
    }

    private function url(string $route, mixed $record): string
    {
        return route('admin.'.$route, $record);
    }
}
