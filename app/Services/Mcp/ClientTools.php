<?php

namespace App\Services\Mcp;

use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Domains\DomainAvailability;

/**
 * The client MCP tools (owner 2026-12-18). READ-ONLY and scoped to ONE client: every query starts from the signed-in
 * client's own relation ($user->services(), ->domains(), ...), so an id that belongs to another account is simply
 * "not found". Never returned: passwords, EPP codes, support PIN, 2FA data, tokens, staff notes or web addresses
 * hidden from the client's invoice. Lines that look like a password in ticket text are masked.
 */
class ClientTools
{
    private const LIMIT = 50;

    public function __construct(private readonly User $user) {}

    /** @return array<int, array<string, mixed>> MCP tool definitions (tools/list). */
    public static function definitions(): array
    {
        $id = fn (string $what) => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'description' => "The {$what} id from the list tool."]], 'required' => ['id'], 'additionalProperties' => false];
        $status = fn (array $values) => ['type' => 'object', 'properties' => ['status' => ['type' => 'string', 'enum' => $values, 'description' => 'Optional filter.']], 'additionalProperties' => false];
        $none = ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false];
        $ro = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];

        return [
            ['name' => 'get_account', 'title' => 'My account', 'description' => 'Your account details: name, email, company, client number, billing country, currency and wallet balance.', 'inputSchema' => $none, 'annotations' => $ro],
            ['name' => 'list_services', 'title' => 'My services', 'description' => 'Your hosting, VPS and email services with status, price and next due date.', 'inputSchema' => $status(['pending', 'active', 'suspended', 'terminated', 'cancelled']), 'annotations' => $ro],
            ['name' => 'get_service', 'title' => 'Service details', 'description' => 'One of your services: plan, domain, status, billing, server name and IP.', 'inputSchema' => $id('service'), 'annotations' => $ro],
            ['name' => 'list_domains', 'title' => 'My domains', 'description' => 'Your domains with status and expiry date.', 'inputSchema' => $status(['active', 'pending', 'pending_transfer', 'expired', 'cancelled']), 'annotations' => $ro],
            ['name' => 'get_domain', 'title' => 'Domain details', 'description' => 'One of your domains: dates, renewal price, nameservers, lock and DNS records.', 'inputSchema' => $id('domain'), 'annotations' => $ro],
            ['name' => 'list_invoices', 'title' => 'My invoices', 'description' => 'Your invoices (newest first) with status, total and due date.', 'inputSchema' => $status(['unpaid', 'paid', 'cancelled', 'refunded']), 'annotations' => $ro],
            ['name' => 'get_invoice', 'title' => 'Invoice details', 'description' => 'One of your invoices: lines, tax, total and payments.', 'inputSchema' => $id('invoice'), 'annotations' => $ro],
            ['name' => 'list_orders', 'title' => 'My orders', 'description' => 'Your orders (newest first) with status and total.', 'inputSchema' => $none, 'annotations' => $ro],
            ['name' => 'list_tickets', 'title' => 'My support tickets', 'description' => 'Your support tickets (newest first).', 'inputSchema' => $status(['open', 'answered', 'customer_reply', 'closed']), 'annotations' => $ro],
            ['name' => 'get_ticket', 'title' => 'Ticket conversation', 'description' => 'One of your support tickets with its messages.', 'inputSchema' => $id('ticket'), 'annotations' => $ro],
            ['name' => 'get_wallet', 'title' => 'My wallet', 'description' => 'Your wallet balance and latest wallet transactions.', 'inputSchema' => $none, 'annotations' => $ro],
            ['name' => 'check_domain_availability', 'title' => 'Check a domain name', 'description' => 'Check whether a domain name is available to register.', 'inputSchema' => ['type' => 'object', 'properties' => ['domain' => ['type' => 'string', 'description' => 'For example mybrand.com', 'maxLength' => 253]], 'required' => ['domain'], 'additionalProperties' => false], 'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true]],
        ];
    }

    public static function exists(string $name): bool
    {
        return in_array($name, array_column(self::definitions(), 'name'), true);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ToolError when the arguments are wrong or the record is not the client's
     */
    public function call(string $name, array $args): array
    {
        return match ($name) {
            'get_account' => $this->account(),
            'list_services' => ['services' => $this->filtered($this->user->services(), $args)->latest('id')->limit(self::LIMIT)->get()->map(fn (Service $s) => $this->serviceRow($s))->all()],
            'get_service' => $this->service($this->id($args)),
            'list_domains' => ['domains' => $this->filtered($this->user->domains(), $args)->orderBy('name')->limit(self::LIMIT)->get()->map(fn (Domain $d) => $this->domainRow($d))->all()],
            'get_domain' => $this->domain($this->id($args)),
            'list_invoices' => ['invoices' => $this->filtered($this->user->invoices(), $args)->latest('id')->limit(self::LIMIT)->get()->map(fn (Invoice $i) => $this->invoiceRow($i))->all()],
            'get_invoice' => $this->invoice($this->id($args)),
            'list_orders' => ['orders' => $this->user->orders()->latest('id')->limit(self::LIMIT)->get()->map(fn ($o) => [
                'id' => $o->id, 'number' => $o->number, 'status' => $o->status, 'total' => (float) $o->total, 'currency' => $o->currency, 'date' => $o->created_at?->toDateString(),
            ])->all()],
            'list_tickets' => ['tickets' => $this->filtered($this->user->tickets(), $args)->latest('id')->limit(self::LIMIT)->get()->map(fn (Ticket $t) => $this->ticketRow($t))->all()],
            'get_ticket' => $this->ticket($this->id($args)),
            'get_wallet' => $this->wallet(),
            'check_domain_availability' => $this->availability($args),
            default => throw new ToolError('Unknown tool.'),
        };
    }

    private function account(): array
    {
        $u = $this->user;

        return [
            'name' => $u->name, 'email' => $u->email, 'company' => $u->company ?: null, 'account_type' => $u->account_type,
            'client_number' => $u->client_number, 'country' => $u->country, 'currency' => app(\App\Services\Billing\BillingService::class)->currencyFor($u),
            'wallet_balance' => (float) $u->wallet_balance, 'wallet_currency' => $u->wallet_currency,
            'member_since' => $u->created_at?->toDateString(),
            'counts' => [
                'active_services' => $u->services()->where('status', 'active')->count(),
                'active_domains' => $u->domains()->where('status', 'active')->count(),
                'unpaid_invoices' => $u->invoices()->where('status', 'unpaid')->count(),
                'open_tickets' => $u->tickets()->where('status', '!=', 'closed')->count(),
            ],
        ];
    }

    private function serviceRow(Service $s): array
    {
        return [
            'id' => $s->id, 'product' => $s->name(), 'domain' => $s->domain, 'status' => $s->status, 'billing_cycle' => $s->cycleLabel(),
            'recurring_amount' => (float) $s->recurring_amount, 'currency' => $s->currency, 'next_due_date' => $s->next_due_at?->toDateString(),
        ];
    }

    private function service(int $id): array
    {
        $s = $this->user->services()->whereKey($id)->first() ?? throw new ToolError('No service with that id on your account.');

        return $this->serviceRow($s) + [
            'username' => $s->username, 'server' => $s->server?->hostname, 'ip_address' => $s->ip_address,
            'registered' => $s->created_at?->toDateString(), 'suspension_reason' => $s->status === 'suspended' ? $s->suspension_reason : null,
        ];
    }

    private function domainRow(Domain $d): array
    {
        return ['id' => $d->id, 'name' => $d->name, 'status' => $d->status, 'expires' => $d->expires_at?->toDateString()];
    }

    private function domain(int $id): array
    {
        $d = $this->user->domains()->whereKey($id)->first() ?? throw new ToolError('No domain with that id on your account.');

        return $this->domainRow($d) + [
            'registered' => $d->registered_at?->toDateString(), 'renewal_price_per_year' => (float) $d->recurring_amount, 'currency' => $d->currency,
            'nameservers' => array_values((array) ($d->nameservers ?: $d->expectedNameservers())), 'registrar_lock' => (bool) $d->registrar_lock,
            'dns_records' => $d->dnsRecords()->limit(200)->get(['type', 'name', 'content', 'ttl', 'priority'])->map->only(['type', 'name', 'content', 'ttl', 'priority'])->all(),
        ];
    }

    private function invoiceRow(Invoice $i): array
    {
        return [
            'id' => $i->id, 'number' => $i->displayNumber(), 'status' => $i->status, 'total' => (float) $i->total, 'currency' => $i->currency,
            'date' => $i->created_at?->toDateString(), 'due_date' => $i->due_at?->toDateString(), 'paid_date' => $i->paid_at?->toDateString(),
        ];
    }

    private function invoice(int $id): array
    {
        $i = $this->user->invoices()->whereKey($id)->first() ?? throw new ToolError('No invoice with that id on your account.');

        return $this->invoiceRow($i) + [
            'lines' => $i->billedItems()->map(fn ($item) => ['description' => $item->publicDescription(), 'amount' => (float) $item->amount])->values()->all(),
            'subtotal' => (float) $i->subtotal, 'tax' => round((float) $i->cgst + (float) $i->sgst + (float) $i->igst, 2),
            'payments' => $i->payments()->get()->map(fn ($p) => ['method' => $p->methodLabel(), 'amount' => (float) $p->amount, 'date' => $p->created_at?->toDateString()])->all(),
        ];
    }

    private function ticketRow(Ticket $t): array
    {
        return ['id' => $t->id, 'number' => $t->number, 'subject' => $t->subject, 'department' => $t->department, 'status' => $t->status, 'last_reply' => $t->last_reply_at?->toDateTimeString()];
    }

    private function ticket(int $id): array
    {
        $t = $this->user->tickets()->whereKey($id)->first() ?? throw new ToolError('No ticket with that id on your account.');

        return $this->ticketRow($t) + [
            'messages' => $t->messages()->oldest('id')->limit(100)->get()->map(fn ($m) => [
                'from' => $m->is_staff ? 'Support team' : 'You', 'date' => $m->created_at?->toDateTimeString(), 'text' => self::maskSecrets((string) $m->body),
            ])->all(),
        ];
    }

    private function wallet(): array
    {
        return [
            'balance' => (float) $this->user->wallet_balance, 'currency' => $this->user->wallet_currency,
            'transactions' => $this->user->walletTransactions()->latest('id')->limit(20)->get()->map(fn ($w) => [
                'date' => $w->created_at?->toDateString(), 'type' => $w->type, 'source' => $w->source, 'amount' => (float) $w->amount,
                'currency' => $w->currency, 'balance_after' => (float) $w->balance_after,
            ])->all(),
        ];
    }

    private function availability(array $args): array
    {
        $domain = strtolower(trim((string) ($args['domain'] ?? '')));
        if (! preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) {
            throw new ToolError('Give a domain name such as mybrand.com.');
        }
        $row = app(DomainAvailability::class)->check($domain);

        return ['domain' => $domain, 'status' => $row['status'] ?? 'unknown'];
    }

    /** Masks "Password: ..." style lines (e.g. the VPS login ticket), so secrets never reach an AI provider. */
    public static function maskSecrets(string $text): string
    {
        return (string) preg_replace('/^(\s*[^\n:]{0,40}(?:password|passwd|pass|secret|token|api key|pin)[^\n:]{0,20}:\s*).+$/imu', '$1[hidden: open the ticket in your client area]', $text);
    }

    private function filtered($query, array $args)
    {
        $status = $args['status'] ?? null;
        if ($status !== null) {
            if (! is_string($status) || ! preg_match('/^[a-z_]{2,20}$/', $status)) {
                throw new ToolError('Unknown status filter.');
            }
            $query->where('status', $status);
        }

        return $query;
    }

    private function id(array $args): int
    {
        $id = $args['id'] ?? null;
        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            throw new ToolError('Give the numeric id from the list tool.');
        }

        return (int) $id;
    }
}
