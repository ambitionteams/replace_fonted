<?php

namespace App\Services\Mcp;

use App\Http\Requests\BillingDetailsRequest;
use App\Models\DnsProvider;
use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\McpToken;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\WalletService;
use App\Services\Dns\DnsManager;
use App\Services\Dns\RecordRules;
use App\Services\Domains\DomainAvailability;
use App\Services\Registrars\DomainOperations;
use App\Services\Support\TicketService;
use App\Services\Virtualization\VpsManager;
use App\Support\Audit;
use App\Support\Mcp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The client MCP tools (owner 2026-12-18), scoped to ONE client: every query starts from the signed-in client's own
 * relation ($user->services(), ->domains(), ...), so an id that belongs to another account is simply "not found".
 * Never returned: passwords, EPP codes, support PIN, 2FA data, tokens, staff notes or web addresses hidden from the
 * client's invoice. Lines that look like a password in ticket text are masked.
 *
 * Tool levels (`level`): read = always; manage = changes (nameservers, DNS add / edit, renewal invoices, tickets, VPS
 * power) while the admin keeps actions on; payments / details = only when the client ticked that right on connecting.
 * NEVER (Mcp::NEVER): auth (EPP) codes, deleting or cancelling anything, passwords. Every change runs the same rules as
 * the client area, is audited (`mcp.{tool}` with the app name) and rate limited per connection.
 */
class ClientTools
{
    private const LIMIT = 50;

    /** Changes per connection per hour, and wallet payments per client per hour. */
    public const WRITES_PER_HOUR = 30;

    public const PAYMENTS_PER_HOUR = 5;

    public function __construct(private readonly User $user, private readonly ?McpToken $token = null) {}

    /**
     * The tools a connection may use (tools/list), without the internal `level` key.
     *
     * @param  list<string>|null  $scopes  the connection's ticked rights; null = every level (internal use)
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(?array $scopes = null): array
    {
        return array_values(array_map(fn (array $tool) => array_diff_key($tool, ['level' => 1]),
            array_filter(self::all(), fn (array $tool) => self::allowed($tool['level'], $scopes))));
    }

    /** Whether a tool level is usable now with these rights (null = every level). */
    public static function allowed(string $level, ?array $scopes): bool
    {
        if ($level === 'read') {
            return true;
        }
        if (! Mcp::actionsEnabled()) {
            return false;
        }

        return $level === 'manage' || $scopes === null || in_array($level, $scopes, true);
    }

    public static function level(string $name): ?string
    {
        foreach (self::all() as $tool) {
            if ($tool['name'] === $name) {
                return $tool['level'];
            }
        }

        return null;
    }

    public static function exists(string $name, ?array $scopes = null): bool
    {
        $level = self::level($name);

        return $level !== null && self::allowed($level, $scopes);
    }

    /** @return array<int, array<string, mixed>> every tool with its level */
    private static function all(): array
    {
        $id = fn (string $what) => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'description' => "The {$what} id from the list tool."]], 'required' => ['id'], 'additionalProperties' => false];
        $status = fn (array $values) => ['type' => 'object', 'properties' => ['status' => ['type' => 'string', 'enum' => $values, 'description' => 'Optional filter.']], 'additionalProperties' => false];
        $none = ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false];
        $ro = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];

        $read = [
            ['name' => 'get_account', 'title' => 'My account', 'description' => 'Your account details: name, email, company, client number, billing address, currency and wallet balance.', 'inputSchema' => $none, 'annotations' => $ro],
            ['name' => 'list_services', 'title' => 'My services', 'description' => 'Your hosting, VPS and email services with status, price and next due date.', 'inputSchema' => $status(['pending', 'active', 'suspended', 'terminated', 'cancelled']), 'annotations' => $ro],
            ['name' => 'get_service', 'title' => 'Service details', 'description' => 'One of your services: plan, domain, status, billing, server name and IP.', 'inputSchema' => $id('service'), 'annotations' => $ro],
            ['name' => 'list_domains', 'title' => 'My domains', 'description' => 'Your domains with status and expiry date.', 'inputSchema' => $status(['active', 'pending', 'pending_transfer', 'expired', 'cancelled']), 'annotations' => $ro],
            ['name' => 'get_domain', 'title' => 'Domain details', 'description' => 'One of your domains: dates, renewal price, nameservers, lock and DNS records (with record ids).', 'inputSchema' => $id('domain'), 'annotations' => $ro],
            ['name' => 'list_invoices', 'title' => 'My invoices', 'description' => 'Your invoices (newest first) with status, total and due date.', 'inputSchema' => $status(['unpaid', 'paid', 'cancelled', 'refunded']), 'annotations' => $ro],
            ['name' => 'get_invoice', 'title' => 'Invoice details', 'description' => 'One of your invoices: lines, tax, total and payments.', 'inputSchema' => $id('invoice'), 'annotations' => $ro],
            ['name' => 'list_orders', 'title' => 'My orders', 'description' => 'Your orders (newest first) with status and total.', 'inputSchema' => $none, 'annotations' => $ro],
            ['name' => 'list_tickets', 'title' => 'My support tickets', 'description' => 'Your support tickets (newest first).', 'inputSchema' => $status(['open', 'answered', 'customer_reply', 'closed']), 'annotations' => $ro],
            ['name' => 'get_ticket', 'title' => 'Ticket conversation', 'description' => 'One of your support tickets with its messages.', 'inputSchema' => $id('ticket'), 'annotations' => $ro],
            ['name' => 'get_wallet', 'title' => 'My wallet', 'description' => 'Your wallet balance and latest wallet transactions.', 'inputSchema' => $none, 'annotations' => $ro],
            ['name' => 'check_domain_availability', 'title' => 'Check a domain name', 'description' => 'Check whether a domain name is available to register.', 'inputSchema' => ['type' => 'object', 'properties' => ['domain' => ['type' => 'string', 'description' => 'For example mybrand.com', 'maxLength' => 253]], 'required' => ['domain'], 'additionalProperties' => false], 'annotations' => ['openWorldHint' => true] + $ro],
        ];

        return [...array_map(fn (array $tool) => $tool + ['level' => 'read'], $read), ...self::actionDefinitions()];
    }

    /** Tools that change something. Descriptions tell the AI app to confirm with the client first. */
    private static function actionDefinitions(): array
    {
        $obj = fn (array $props, array $required) => ['type' => 'object', 'properties' => $props] + ($required ? ['required' => $required] : []) + ['additionalProperties' => false];
        $int = fn (string $text) => ['type' => 'integer', 'description' => $text];
        $str = fn (string $text, int $max = 255) => ['type' => 'string', 'description' => $text, 'maxLength' => $max];
        $confirm = ['type' => 'boolean', 'const' => true, 'description' => 'Set true only after the client has clearly said yes to this exact action.'];
        $change = ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
        $record = [
            'type' => ['type' => 'string', 'enum' => DnsRecord::TYPES],
            'name' => $str('@ for the domain itself, or a label such as www or mail.', 253),
            'content' => $str('IP address, hostname or text value.', 2048),
            'ttl' => ['type' => 'integer', 'enum' => array_keys(DnsRecord::TTLS), 'description' => 'Seconds. 3600 when unsure.'],
            'priority' => $int('MX and SRV only, for example 10.'),
        ];

        return [
            ['name' => 'update_nameservers', 'title' => 'Change nameservers', 'level' => 'manage', 'annotations' => $change,
                'description' => 'Change the nameservers of one of your active domains (2 to 4 hostnames). Confirm the new nameservers with the client first. Takes up to 24 hours to update worldwide.',
                'inputSchema' => $obj(['domain_id' => $int('The domain id from list_domains.'), 'nameservers' => ['type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 253], 'minItems' => 2, 'maxItems' => 4]], ['domain_id', 'nameservers'])],
            ['name' => 'add_dns_record', 'title' => 'Add a DNS record', 'level' => 'manage', 'annotations' => $change,
                'description' => 'Add a DNS record to one of your domains (only when its nameservers point to us). Records cannot be deleted through AI apps.',
                'inputSchema' => $obj(['domain_id' => $int('The domain id from list_domains.')] + $record, ['domain_id', 'type', 'content'])],
            ['name' => 'update_dns_record', 'title' => 'Edit a DNS record', 'level' => 'manage', 'annotations' => $change,
                'description' => 'Change an existing DNS record of one of your domains (record ids come from get_domain). Confirm the new value with the client first.',
                'inputSchema' => $obj(['domain_id' => $int('The domain id.'), 'record_id' => $int('The record id from get_domain.')] + $record, ['domain_id', 'record_id', 'type', 'content'])],
            ['name' => 'renew_domain', 'title' => 'Renew a domain (invoice)', 'level' => 'manage', 'annotations' => $change,
                'description' => 'Create the renewal invoice for one of your domains for 1 or more years. Nothing is charged: the client pays the invoice in the client area (or from the wallet with pay_invoice_with_wallet when allowed).',
                'inputSchema' => $obj(['domain_id' => $int('The domain id.'), 'years' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10]], ['domain_id', 'years'])],
            ['name' => 'renew_service', 'title' => 'Renew a service (invoice)', 'level' => 'manage', 'annotations' => $change,
                'description' => 'Create the renewal invoice for one of your active or suspended services. Nothing is charged until the invoice is paid.',
                'inputSchema' => $obj(['service_id' => $int('The service id from list_services.')], ['service_id'])],
            ['name' => 'open_ticket', 'title' => 'Open a support ticket', 'level' => 'manage', 'annotations' => $change,
                'description' => 'Open a support ticket with our team. Never put passwords in a ticket.',
                'inputSchema' => $obj([
                    'department' => ['type' => 'string', 'enum' => array_keys(TicketService::departments())],
                    'subject' => $str('Short subject.', 150), 'message' => $str('The message.', 10000),
                    'service_id' => $int('Optional: the service this is about.'),
                    'priority' => ['type' => 'string', 'enum' => array_keys(TicketService::PRIORITIES)],
                ], ['department', 'subject', 'message'])],
            ['name' => 'reply_ticket', 'title' => 'Reply to a ticket', 'level' => 'manage', 'annotations' => $change,
                'description' => 'Add your reply to one of your support tickets (reopens it if closed).',
                'inputSchema' => $obj(['ticket_id' => $int('The ticket id from list_tickets.'), 'message' => $str('The reply.', 10000)], ['ticket_id', 'message'])],
            ['name' => 'vps_power', 'title' => 'Start, stop or reboot a VPS', 'level' => 'manage', 'annotations' => ['destructiveHint' => true] + $change,
                'description' => 'Start, stop (shut down) or reboot one of your VPS servers. Stopping or rebooting interrupts the websites and apps on it: ask the client to confirm first.',
                'inputSchema' => $obj(['service_id' => $int('The VPS service id.'), 'action' => ['type' => 'string', 'enum' => ['start', 'stop', 'reboot']], 'confirm' => $confirm], ['service_id', 'action', 'confirm'])],
            ['name' => 'pay_invoice_with_wallet', 'title' => 'Pay an invoice from the wallet', 'level' => 'payments', 'annotations' => ['destructiveHint' => true] + $change,
                'description' => 'Pay one of your unpaid invoices in full from your wallet balance. Tell the client the invoice number and amount and get a clear yes first.',
                'inputSchema' => $obj(['invoice_id' => $int('The invoice id from list_invoices.'), 'confirm' => $confirm], ['invoice_id', 'confirm'])],
            ['name' => 'update_billing_details', 'title' => 'Change billing details', 'level' => 'details', 'annotations' => $change,
                'description' => 'Change your name, company, phone, GSTIN or billing address. Give only the fields to change. The login email cannot be changed here. New invoices use the new address.',
                'inputSchema' => $obj([
                    'name' => $str('Full name.', 120), 'company' => $str('Company name (empty to remove).', 120), 'phone' => $str('With country code, e.g. +91 98765 43210.', 20),
                    'gstin' => $str('Indian GSTIN (India only).', 15), 'address_line1' => $str('Address line 1.', 160), 'address_line2' => $str('Address line 2.', 190),
                    'city' => $str('City.', 80), 'state' => $str('State (India: the 2-digit GST state code, e.g. 27 for Maharashtra) or region.', 80), 'postcode' => $str('PIN / postal code.', 12),
                    'country' => $str('2-letter country code, e.g. IN.', 2),
                ], [])],
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ToolError when the arguments are wrong, the record is not the client's or the action is not allowed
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
            default => $this->act($name, $args),
        };
    }

    /** Runs a change tool: rights check, rate limit, the same rules as the client area, audit. */
    private function act(string $name, array $args): array
    {
        $level = self::level($name) ?? throw new ToolError('Unknown tool.');
        if ($level === 'read' || ! self::allowed($level, Mcp::cleanScopes($this->token?->scopes))) {
            throw new ToolError('This connection is not allowed to do that. Use the client area, or connect again and tick that right on the sign-in screen.');
        }
        $key = 'mcp-write:'.($this->token?->id ?? 'u'.$this->user->id);
        if (RateLimiter::tooManyAttempts($key, self::WRITES_PER_HOUR)) {
            throw new ToolError('Too many changes from this AI app in the last hour. Please try again later.');
        }
        RateLimiter::hit($key, 3600);

        try {
            [$result, $subject, $meta] = match ($name) {
                'update_nameservers' => $this->nameservers($args),
                'add_dns_record' => $this->dnsRecord($args, false),
                'update_dns_record' => $this->dnsRecord($args, true),
                'renew_domain' => $this->renewDomain($args),
                'renew_service' => $this->renewService($args),
                'open_ticket' => $this->openTicket($args),
                'reply_ticket' => $this->replyTicket($args),
                'vps_power' => $this->vpsPower($args),
                'pay_invoice_with_wallet' => $this->payWithWallet($args),
                'update_billing_details' => $this->billingDetails($args),
                default => throw new ToolError('Unknown tool.'),
            };
        } catch (ValidationException $e) {
            throw new ToolError(implode(' ', $e->validator->errors()->all()));
        }
        Audit::log('mcp.'.$name, $subject, $meta + ['via' => 'AI app', 'app' => $this->token?->name], $this->user->id);

        return $result;
    }

    private function account(): array
    {
        $u = $this->user;

        return [
            'name' => $u->name, 'email' => $u->email, 'company' => $u->company ?: null, 'account_type' => $u->account_type,
            'client_number' => $u->client_number, 'phone' => $u->phone, 'gstin' => $u->gstin ?: null,
            'billing_address' => array_filter($u->only(['address_line1', 'address_line2', 'city', 'state', 'postcode', 'country'])),
            'currency' => app(BillingService::class)->currencyFor($u),
            'wallet_balance' => (float) $u->wallet_balance, 'wallet_currency' => $u->wallet_currency,
            'member_since' => $u->created_at?->toDateString(),
            'counts' => [
                'active_services' => $u->services()->where('status', 'active')->count(),
                'active_domains' => $u->domains()->where('status', 'active')->count(),
                'unpaid_invoices' => $u->invoices()->where('status', 'unpaid')->count(),
                'open_tickets' => $u->tickets()->where('status', '!=', 'closed')->count(),
            ],
            'this_connection_can' => $this->can(),
        ];
    }

    /** What this connection may do, so the AI app can tell the client. */
    private function can(): array
    {
        $scopes = Mcp::cleanScopes($this->token?->scopes);

        return [
            'read' => true,
            'make_changes' => self::allowed('manage', $scopes),
            'make_payments' => self::allowed('payments', $scopes),
            'change_details' => self::allowed('details', $scopes),
            'never' => array_keys(Mcp::NEVER),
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
            'vps_power_control' => $s->hasVpsControl(),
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
            'dns_records' => $d->dnsRecords()->limit(200)->get(['id', 'type', 'name', 'content', 'ttl', 'priority'])->map->only(['id', 'type', 'name', 'content', 'ttl', 'priority'])->all(),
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

    private function nameservers(array $args): array
    {
        $domain = $this->ownDomain($args, active: true);
        $ops = app(DomainOperations::class);
        if (! $ops->clientCanChangeNameservers($domain)) {
            throw new ToolError('This domain stays on our nameservers. Manage its DNS records instead, or open a ticket for other nameservers.');
        }
        $data = Validator::make($args, [
            'nameservers' => ['required', 'array', 'min:2', 'max:4'],
            'nameservers.*' => ['required', 'string', 'max:253', 'regex:/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i'],
        ], ['nameservers.*.regex' => 'Each nameserver must be a hostname like ns1.example.com.'])->validate();
        $ns = array_values(array_unique(array_map('strtolower', $data['nameservers'])));
        if (count($ns) < 2) {
            throw new ToolError('Give at least two different nameservers.');
        }
        [$ok, $message] = $ops->setNameservers($domain, $ns);
        if (! $ok) {
            throw new ToolError($message);
        }
        $before = $domain->nameservers;
        $domain->forceFill(['nameservers' => $ns, 'ns_checked_at' => null])->save();
        $ops->settleNameserverRequest($domain); // an older request still waiting for the team must not undo this

        return [['domain' => $domain->name, 'nameservers' => $ns, 'message' => $ops->nameserverResult($domain, $ns, forClient: true)[1]],
            $domain, ['before' => $before, 'after' => $ns]];
    }

    private function dnsRecord(array $args, bool $update): array
    {
        $domain = $this->ownDomain($args, active: true);
        $dns = app(DnsManager::class);
        if ($dns->nameserverStatus($domain)['state'] !== 'ok') {
            throw new ToolError('DNS records can be changed once the domain\'s nameservers point to us. Check the nameservers first.');
        }
        $record = null;
        if ($update) {
            $record = $domain->dnsRecords()->whereKey($this->id($args, 'record_id'))->first() ?? throw new ToolError('No DNS record with that id on this domain.');
        } elseif ($domain->dnsRecords()->count() >= config('dns.max_records')) {
            throw new ToolError('This domain has the most DNS records allowed.');
        }
        $input = array_intersect_key($args, array_flip(['type', 'name', 'content', 'ttl', 'priority'])) + ['ttl' => 3600];
        $data = RecordRules::validate(Request::create('/', 'POST', $input), $domain, ignore: $record);
        $before = $record?->only(['type', 'name', 'content']);
        if ($record) {
            $record->update($data);
        } else {
            $record = $domain->dnsRecords()->create($data);
        }
        [$ok] = ! $domain->hasDnsZone() && DnsProvider::default() ? $dns->enable($domain) : $dns->push($domain);

        return [[
            'domain' => $domain->name, 'record' => $record->only(['id', 'type', 'name', 'content', 'ttl', 'priority']),
            'message' => $ok ? 'Saved. Changes can take up to an hour to show worldwide.' : 'Saved here; the DNS server did not accept it yet and our team has been alerted.',
        ], $domain, ['before' => $before, 'after' => $record->only(['type', 'name', 'content'])]];
    }

    private function renewDomain(array $args): array
    {
        $domain = $this->ownDomain($args);
        $renewal = $domain->renewal();
        if (! $renewal['open']) {
            throw new ToolError($renewal['reason']);
        }
        $years = (int) Validator::make($args, ['years' => ['required', 'integer', 'min:1', 'max:'.$renewal['max_years']]],
            ['years.max' => 'At most '.$renewal['max_years'].' years can be added to this domain now.'])->validate()['years'];
        $invoice = app(BillingService::class)->renewDomain($domain, $years);

        return [['domain' => $domain->name, 'years' => $years, 'invoice' => $this->invoiceRow($invoice),
            'message' => 'Renewal invoice ready. The domain is renewed once it is paid. After payment, please contact our support team. It is mandatory.'], $domain, ['years' => $years, 'invoice' => $invoice->id]];
    }

    private function renewService(array $args): array
    {
        $service = $this->ownService($args);
        if (! in_array($service->status, ['active', 'suspended'], true) || ! $service->isRecurring()) {
            throw new ToolError('This service cannot be renewed from here. Open a ticket and our team will help.');
        }
        if ($service->renewsThroughTeam()) {
            throw new ToolError('This service is renewed by our sales or support team: message them on WhatsApp or open a ticket.');
        }
        $invoice = app(BillingService::class)->renewService($service);

        return [['service' => $service->name(), 'invoice' => $this->invoiceRow($invoice), 'message' => 'Renewal invoice ready. Pay it to extend the service. After payment, please contact our support team. It is mandatory.'],
            $service, ['invoice' => $invoice->id]];
    }

    private function openTicket(array $args): array
    {
        $data = Validator::make($args, [
            'department' => ['required', Rule::in(array_keys(TicketService::departments()))],
            'service_id' => ['nullable', 'integer', Rule::exists('services', 'id')->where('user_id', $this->user->id)],
            'priority' => ['nullable', Rule::in(array_keys(TicketService::PRIORITIES))],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:10000'],
        ], [], ['service_id' => 'service'])->validate();
        $ticket = app(TicketService::class)->open($this->user, $data['department'], strip_tags($data['subject']), $data['message'], $data['service_id'] ?? null, $data['priority'] ?? 'normal');

        return [['ticket' => $this->ticketRow($ticket), 'message' => 'Ticket '.$ticket->number.' is open. Our team replies by email and in the client area.'],
            $ticket, ['subject' => $ticket->subject]];
    }

    private function replyTicket(array $args): array
    {
        $ticket = $this->user->tickets()->whereKey($this->id($args, 'ticket_id'))->first() ?? throw new ToolError('No ticket with that id on your account.');
        $body = Validator::make($args, ['message' => ['required', 'string', 'max:10000']])->validate()['message'];
        app(TicketService::class)->reply($ticket, $this->user, $body);

        return [['ticket' => $this->ticketRow($ticket->fresh()), 'message' => 'Reply sent.'], $ticket, []];
    }

    private function vpsPower(array $args): array
    {
        $this->confirmed($args);
        $service = $this->ownService($args);
        if (! $service->hasVpsControl() || ! $service->vpsNode?->is_active) {
            throw new ToolError('This service has no VPS power control here.');
        }
        if ($service->status !== 'active') {
            throw new ToolError('This server is suspended. Pay any overdue invoice or contact support.');
        }
        $action = Validator::make($args, ['action' => ['required', Rule::in(['start', 'stop', 'reboot'])]])->validate()['action'];
        [$ok, $message] = app(VpsManager::class)->power($service, $action);
        if (! $ok) {
            throw new ToolError($message);
        }

        return [['service' => $service->name(), 'action' => $action, 'message' => $message], $service, ['action' => $action]];
    }

    private function payWithWallet(array $args): array
    {
        $this->confirmed($args);
        $invoice = $this->user->invoices()->whereKey($this->id($args, 'invoice_id'))->first() ?? throw new ToolError('No invoice with that id on your account.');
        if ($invoice->status !== 'unpaid') {
            throw new ToolError('This invoice is not waiting for payment.');
        }
        $key = 'mcp-pay:'.$this->user->id;
        if (RateLimiter::tooManyAttempts($key, self::PAYMENTS_PER_HOUR)) {
            throw new ToolError('Too many payments from AI apps in the last hour. Please pay in the client area.');
        }
        $wallet = app(WalletService::class);
        if (! $wallet->canPay($this->user, $wallet->priceOf($invoice), $invoice->currency)) {
            throw new ToolError('Your wallet balance is not enough for this invoice. Pay it in the client area instead.');
        }
        RateLimiter::hit($key, 3600);
        $paid = $wallet->payInvoice($invoice);

        return [['invoice' => $this->invoiceRow($paid), 'wallet_balance' => (float) $this->user->fresh()->wallet_balance, 'message' => 'Paid from your wallet. Thank you.'],
            $paid, ['amount' => (float) $paid->total, 'currency' => $paid->currency]];
    }

    private function billingDetails(array $args): array
    {
        $fields = ['name', 'company', 'phone', 'gstin', 'address_line1', 'address_line2', 'city', 'state', 'postcode', 'country'];
        $given = array_intersect_key($args, array_flip($fields));
        if ($given === []) {
            throw new ToolError('Give at least one field to change.');
        }
        $u = $this->user;
        $input = array_merge($u->only($fields), $given);
        $input['country'] = strtoupper((string) ($input['country'] ?: 'IN'));
        $input['region'] = $input['state']; // outside India the form field is called region
        $request = BillingDetailsRequest::createFrom(Request::create('/', 'POST', $input));
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->validateResolved();
        $data = $request->billingDetails();
        $before = $u->only(array_keys($given));
        $u->update($data); // never the email: only staff change it

        return [['saved' => array_intersect_key($data, $given), 'message' => 'Details saved. New invoices use them; past invoices keep the address they were issued to.'],
            $u, ['fields' => array_keys($given), 'before' => $before]];
    }

    private function ownDomain(array $args, bool $active = false): Domain
    {
        $domain = $this->user->domains()->whereKey($this->id($args, 'domain_id'))->first() ?? throw new ToolError('No domain with that id on your account.');
        if ($active && $domain->status !== 'active') {
            throw new ToolError('This can be changed only while the domain is active.');
        }

        return $domain;
    }

    private function ownService(array $args): Service
    {
        return $this->user->services()->whereKey($this->id($args, 'service_id'))->first() ?? throw new ToolError('No service with that id on your account.');
    }

    private function confirmed(array $args): void
    {
        if (($args['confirm'] ?? null) !== true) {
            throw new ToolError('Ask the client to confirm this action, then call again with confirm: true.');
        }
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

    private function id(array $args, string $key = 'id'): int
    {
        $id = $args[$key] ?? null;
        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            throw new ToolError("Give the numeric {$key} from the list tool.");
        }

        return (int) $id;
    }
}
