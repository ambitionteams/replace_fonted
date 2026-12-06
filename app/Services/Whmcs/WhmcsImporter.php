<?php

namespace App\Services\Whmcs;

use App\Enums\BillingCycle;
use App\Models\Currency;
use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\ImportRun;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Registrar;
use App\Models\Server;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Rules\Gstin;
use App\Services\Billing\TaxCalculator;
use App\Services\Pricing\PricingService;
use App\Support\Audit;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

/**
 * Copies a WHMCS database into this app: clients (with their WHMCS password hashes and currency), servers, services,
 * domains, invoices + items, payments and tickets + replies.
 *
 * - Idempotent: every row is matched on its legacy_whmcs_* id, so a re-run updates instead of duplicating.
 * - Chunked: source tables are read in id order, `$chunk` rows at a time, each chunk in its own transaction.
 *   A failure rolls back that chunk only; fix the cause and run again.
 * - Dry run: everything runs inside one transaction that is rolled back; the counts show what would happen.
 * - Read-only on the WHMCS side. Encrypted WHMCS secrets (server passwords, service passwords) cannot be
 *   decrypted outside WHMCS and are not copied: re-enter server API tokens at /admin/servers.
 */
class WhmcsImporter
{
    public const STEPS = ['currencies', 'clients', 'servers', 'services', 'domains', 'invoices', 'payments', 'tickets'];

    private const CYCLES = [
        'monthly' => 'monthly', 'quarterly' => 'quarterly', 'semi-annually' => 'semiannually', 'annually' => 'annually',
        'biennially' => 'biennially', 'triennially' => 'triennially',
    ];

    private array $counts = [];

    private array $log = [];

    /** @var array<int, string> WHMCS currency id => our code */
    private array $currencies = [];

    /** @var callable|null fn(string $step, int $done, int $total) */
    private $progress = null;

    private ?string $unusablePassword = null;

    public function __construct(private readonly PricingService $pricing, private readonly TaxCalculator $tax) {}

    public function source(): ConnectionInterface
    {
        return DB::connection(config('whmcs.connection'));
    }

    /** Connection test + row counts of the source tables, for /admin/migrate-whmcs. */
    public function check(): array
    {
        try {
            $db = $this->source();
            $tables = ['tblclients', 'tblhosting', 'tbldomains', 'tblinvoices', 'tblinvoiceitems', 'tblaccounts', 'tbltickets', 'tblticketreplies'];

            return ['ok' => true, 'counts' => collect($tables)->mapWithKeys(fn ($t) => [$t => $db->getSchemaBuilder()->hasTable($t) ? $db->table($t)->count() : null])->all()];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => Str::limit(preg_replace('/\s*\(Connection: .*$/s', '', $e->getMessage()), 300)];
        }
    }

    /**
     * @param  list<string>  $steps
     */
    public function run(array $steps = self::STEPS, int $chunk = 500, bool $dryRun = false, ?callable $progress = null, ?int $userId = null): ImportRun
    {
        $steps = array_values(array_intersect(self::STEPS, $steps));
        if (! in_array('currencies', $steps, true)) {
            array_unshift($steps, 'currencies'); // every later step needs the currency map
        }
        $this->progress = $progress;
        $this->counts = $this->log = [];
        $chunk = max(10, min(5000, $chunk));

        $run = ImportRun::create([
            'user_id' => $userId, 'status' => 'running', 'dry_run' => $dryRun,
            'options' => ['steps' => $steps, 'chunk' => $chunk], 'started_at' => now(),
        ]);

        if ($dryRun) {
            DB::beginTransaction();
        }
        $status = $dryRun ? 'rolled_back' : 'completed';
        try {
            foreach ($steps as $step) {
                $this->{$step}($chunk);
            }
        } catch (Throwable $e) {
            $status = 'failed';
            $this->note('error', 'Stopped: '.$e->getMessage().' (earlier chunks are kept; fix the cause and run again, nothing will duplicate)');
            report($e);
        } finally {
            if ($dryRun) {
                DB::rollBack();
            }
        }

        $run->update(['status' => $status, 'counts' => $this->counts, 'log' => implode("\n", $this->log), 'finished_at' => now()]);
        Audit::log('whmcs.import', $run, ['status' => $status, 'dry_run' => $dryRun, 'counts' => $this->counts], $userId);

        return $run;
    }

    // ---------------------------------------------------------------- steps

    private function currencies(int $chunk): void
    {
        $ours = Currency::pluck('code')->all();
        $default = $this->pricing->defaultCurrency();
        foreach ($this->source()->table('tblcurrencies')->get(['id', 'code']) as $row) {
            $code = strtoupper(trim((string) $row->code));
            $this->currencies[(int) $row->id] = in_array($code, $ours, true) ? $code : $default;
            if (! in_array($code, $ours, true)) {
                $this->note('warn', "WHMCS currency {$code} has no match here; its clients are billed in {$default}.");
            }
            $this->count('currencies', 'skipped');
        }
    }

    private function clients(int $chunk): void
    {
        $src = $this->source();
        $hasUsers = $src->getSchemaBuilder()->hasTable('tblusers_clients') && $src->getSchemaBuilder()->hasTable('tblusers');
        $hasTaxId = $src->getSchemaBuilder()->hasColumn('tblclients', 'tax_id');
        $total = $src->table('tblclients')->count();
        $done = 0;

        $src->table('tblclients')->orderBy('id')->chunkById($chunk, function (Collection $rows) use ($src, $hasUsers, $hasTaxId, $total, &$done) {
            // WHMCS 8 keeps logins in tblusers (the owner of each client account); older versions in tblclients.password.
            $ownerPasswords = $hasUsers
                ? $src->table('tblusers_clients as uc')->join('tblusers as u', 'u.id', '=', 'uc.auth_user_id')
                    ->where('uc.owner', 1)->whereIn('uc.client_id', $rows->pluck('id'))->pluck('u.password', 'uc.client_id')->all()
                : [];

            DB::transaction(function () use ($rows, $ownerPasswords, $hasTaxId) {
                $byLegacy = User::whereIn('legacy_whmcs_client_id', $rows->pluck('id'))->get()->keyBy('legacy_whmcs_client_id');
                $byEmail = User::whereIn('email', $rows->map(fn ($r) => strtolower(trim((string) $r->email))))->get()->keyBy('email');

                foreach ($rows as $row) {
                    $email = strtolower(trim((string) $row->email));
                    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $this->skip('clients', "Client {$row->id}: invalid email \"{$email}\".");

                        continue;
                    }
                    $user = $byLegacy[$row->id] ?? null;
                    if (! $user && ($existing = $byEmail[$email] ?? null)) {
                        if ($existing->legacy_whmcs_client_id) {
                            $this->skip('clients', "Client {$row->id}: {$email} already belongs to WHMCS client {$existing->legacy_whmcs_client_id}.");

                            continue;
                        }
                        $user = $existing; // an account created here before the import: link it
                        $this->note('info', "Client {$row->id}: linked to the existing account {$email}.");
                    }
                    $isNew = ! $user;
                    $user ??= new User;

                    $country = strtoupper(substr((string) $row->country, 0, 2)) ?: 'IN';
                    $gstin = $hasTaxId ? strtoupper(preg_replace('/\s/', '', (string) $row->tax_id)) : '';
                    $legacyPassword = $ownerPasswords[$row->id] ?? $row->password ?? null;

                    $user->forceFill([
                        'name' => Str::limit(trim("{$row->firstname} {$row->lastname}") ?: ($row->companyname ?: Str::before($email, '@')), 120, ''),
                        'email' => $email,
                        'company' => Str::limit((string) $row->companyname, 120, '') ?: null,
                        'gstin' => preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin) && Gstin::checksumOk($gstin) ? $gstin : null,
                        'phone' => Str::limit(preg_replace('/[^\d+]/', '', (string) $row->phonenumber), 20, '') ?: null,
                        'address_line1' => Str::limit((string) $row->address1, 160, '') ?: null,
                        'address_line2' => Str::limit((string) $row->address2, 160, '') ?: null,
                        'city' => Str::limit((string) $row->city, 80, '') ?: null,
                        'state' => $country === 'IN' ? $this->stateCode((string) $row->state) : (Str::limit((string) $row->state, 80, '') ?: null),
                        'postcode' => Str::limit((string) $row->postcode, 12, '') ?: null,
                        'country' => $country,
                        'currency' => $this->currencies[(int) $row->currency] ?? null,
                        'status' => in_array(strtolower((string) $row->status), ['active', 'inactive', 'closed'], true) ? strtolower($row->status) : 'active',
                        'legacy_whmcs_client_id' => $row->id,
                    ]);
                    if ($isNew) {
                        $user->forceFill([
                            'password' => $this->unusablePassword(),
                            'legacy_password' => $legacyPassword ?: null,
                            'created_at' => $this->date($row->datecreated) ?? now(),
                            'email_verified_at' => now(),
                        ]);
                    } elseif ($user->legacy_password !== null && $legacyPassword) {
                        $user->legacy_password = $legacyPassword; // still not logged in here: keep following WHMCS
                    }
                    $user->save();
                    $this->count('clients', $isNew ? 'created' : 'updated');
                }
            });
            $this->tick('clients', $done += $rows->count(), $total);
        });
    }

    private function servers(int $chunk): void
    {
        foreach ($this->source()->table('tblservers')->orderBy('id')->get() as $row) {
            $module = strtolower((string) $row->type);
            if (! isset(Server::MODULES[$module])) {
                $this->skip('servers', "Server {$row->id} ({$row->name}): module \"{$row->type}\" is not supported here.");

                continue;
            }
            $server = Server::firstOrNew(['legacy_whmcs_server_id' => $row->id]);
            $isNew = ! $server->exists;
            $server->fill([
                'name' => Str::limit((string) $row->name, 80, '') ?: ($row->hostname ?: "Server {$row->id}"),
                'module' => $module,
                'hostname' => $row->hostname ?: $row->ipaddress,
                'ip_address' => filter_var($row->ipaddress, FILTER_VALIDATE_IP) ? $row->ipaddress : null,
                'username' => $row->username ?: 'root',
                'max_accounts' => (int) ($row->maxaccounts ?? 0) ?: null,
            ]);
            if ($isNew) {
                // WHMCS encrypts server secrets with its own key: they cannot be copied. Inactive until a token is entered.
                $server->fill(['credentials' => '', 'is_active' => false, 'verify_tls' => true]);
                $this->note('info', "Server {$server->name}: enter its API token at /admin/servers, then mark it active.");
            }
            $server->save();
            $this->count('servers', $isNew ? 'created' : 'updated');
        }
    }

    private function services(int $chunk): void
    {
        $src = $this->source();
        $products = $src->table('tblproducts')->get(['id', 'name'])->keyBy('id');
        $planByPid = HostingPlan::whereNotNull('legacy_whmcs_pid')->pluck('slug', 'legacy_whmcs_pid')->all() + config('whmcs.products', []);
        $servers = Server::whereNotNull('legacy_whmcs_server_id')->pluck('id', 'legacy_whmcs_server_id')->all();
        $total = $src->table('tblhosting')->count();
        $done = 0;
        $unmapped = [];

        $src->table('tblhosting')->orderBy('id')->chunkById($chunk, function (Collection $rows) use ($products, $planByPid, $servers, $total, &$done, &$unmapped) {
            DB::transaction(function () use ($rows, $products, $planByPid, $servers, &$unmapped) {
                $users = $this->usersFor($rows->pluck('userid'));
                $existing = Service::whereIn('legacy_whmcs_service_id', $rows->pluck('id'))->get()->keyBy('legacy_whmcs_service_id');

                foreach ($rows as $row) {
                    $user = $users[$row->userid] ?? null;
                    $slug = $planByPid[$row->packageid] ?? null;
                    $plan = $slug ? $this->pricing->plan($slug) : null;
                    $cycle = self::CYCLES[strtolower((string) $row->billingcycle)] ?? null;

                    if (! $user) {
                        $this->skip('services', "Service {$row->id}: client {$row->userid} was not imported.");

                        continue;
                    }
                    if (! $plan) {
                        $unmapped[$row->packageid] = ($products[$row->packageid]->name ?? 'unknown')." (pid {$row->packageid})";
                        $this->count('services', 'skipped');

                        continue;
                    }
                    if (! $cycle) {
                        $this->skip('services', "Service {$row->id}: billing cycle \"{$row->billingcycle}\" is not renewable here.");

                        continue;
                    }

                    $service = $existing[$row->id] ?? new Service;
                    $isNew = ! $service->exists;
                    $service->forceFill([
                        'user_id' => $user->id,
                        'plan_slug' => $slug,
                        'group' => $plan['group'],
                        'cycle' => $cycle,
                        'domain' => strtolower(trim((string) $row->domain)) ?: null,
                        'status' => match (strtolower((string) $row->domainstatus)) {
                            'active' => 'active', 'suspended' => 'suspended', 'pending' => 'pending',
                            'terminated', 'completed' => 'terminated', default => 'cancelled',
                        },
                        'currency' => $user->currency ?? $this->tax->currencyFor($user->country),
                        'recurring_amount' => round((float) $row->amount, 2),
                        'activated_at' => $this->date($row->regdate),
                        'next_due_at' => $this->date($row->nextduedate),
                        'server_id' => $servers[$row->server] ?? null,
                        'username' => Str::limit((string) $row->username, 32, '') ?: null,
                        'suspension_reason' => Str::limit((string) ($row->suspendreason ?? ''), 160, '') ?: null,
                        'legacy_whmcs_service_id' => $row->id,
                    ]);
                    if ($isNew) {
                        $service->created_at = $this->date($row->regdate) ?? now();
                    }
                    $service->save();
                    $this->count('services', $isNew ? 'created' : 'updated');
                }
            });
            $this->tick('services', $done += $rows->count(), $total);
        });

        foreach ($unmapped as $label) {
            $this->note('warn', "Product {$label} is not mapped to a plan: set hosting_plans.legacy_whmcs_pid or WHMCS_PRODUCT_MAP, then run --only=services again.");
        }
    }

    private function domains(int $chunk): void
    {
        $src = $this->source();
        $registrars = Registrar::pluck('id', 'module')->all();
        $moduleMap = config('whmcs.registrars', []);
        $total = $src->table('tbldomains')->count();
        $done = 0;

        $src->table('tbldomains')->orderBy('id')->chunkById($chunk, function (Collection $rows) use ($registrars, $moduleMap, $total, &$done) {
            DB::transaction(function () use ($rows, $registrars, $moduleMap) {
                $users = $this->usersFor($rows->pluck('userid'));
                $existing = Domain::whereIn('legacy_whmcs_domain_id', $rows->pluck('id'))->get()->keyBy('legacy_whmcs_domain_id');

                foreach ($rows as $row) {
                    $user = $users[$row->userid] ?? null;
                    $name = strtolower(trim((string) $row->domain));
                    if (! $user || ! str_contains($name, '.')) {
                        $this->skip('domains', "Domain {$row->id} ({$name}): ".(! $user ? "client {$row->userid} was not imported." : 'not a domain name.'));

                        continue;
                    }
                    $module = $moduleMap[strtolower((string) $row->registrar)] ?? null;
                    $domain = $existing[$row->id] ?? new Domain;
                    $isNew = ! $domain->exists;
                    $domain->forceFill([
                        'user_id' => $user->id,
                        'name' => $name,
                        'tld' => substr($name, strpos($name, '.') + 1),
                        'status' => match (strtolower((string) $row->status)) {
                            'active' => 'active', 'pending transfer' => 'pending_transfer',
                            'pending', 'pending registration' => 'pending',
                            'grace', 'redemption', 'expired' => 'expired', default => 'cancelled',
                        },
                        'currency' => $user->currency ?? $this->tax->currencyFor($user->country),
                        'recurring_amount' => round((float) $row->recurringamount / max(1, (int) $row->registrationperiod), 2),
                        'auto_renew' => ! (bool) $row->donotrenew,
                        'registered_at' => $this->date($row->registrationdate),
                        'expires_at' => $this->date($row->expirydate) ?? $this->date($row->nextduedate),
                        'registrar_id' => $module ? ($registrars[$module] ?? null) : null,
                        'legacy_whmcs_domain_id' => $row->id,
                    ]);
                    $domain->save();
                    $this->count('domains', $isNew ? 'created' : 'updated');
                }
            });
            $this->tick('domains', $done += $rows->count(), $total);
        });
    }

    private function invoices(int $chunk): void
    {
        $src = $this->source();
        $total = $src->table('tblinvoices')->count();
        $done = 0;

        $src->table('tblinvoices')->orderBy('id')->chunkById($chunk, function (Collection $rows) use ($src, $total, &$done) {
            $items = $src->table('tblinvoiceitems')->whereIn('invoiceid', $rows->pluck('id'))->orderBy('id')->get()->groupBy('invoiceid');

            DB::transaction(function () use ($rows, $items) {
                $users = $this->usersFor($rows->pluck('userid'));
                $existing = Invoice::whereIn('legacy_whmcs_invoice_id', $rows->pluck('id'))->get()->keyBy('legacy_whmcs_invoice_id');
                $relIds = $items->flatten(1)->pluck('relid')->filter()->unique();
                $services = Service::whereIn('legacy_whmcs_service_id', $relIds)->get()->keyBy('legacy_whmcs_service_id');
                $domains = Domain::whereIn('legacy_whmcs_domain_id', $relIds)->get()->keyBy('legacy_whmcs_domain_id');
                $existingItems = InvoiceItem::whereIn('legacy_whmcs_item_id', $items->flatten(1)->pluck('id'))->get()->keyBy('legacy_whmcs_item_id');

                foreach ($rows as $row) {
                    $user = $users[$row->userid] ?? null;
                    if (! $user) {
                        $this->skip('invoices', "Invoice {$row->id}: client {$row->userid} was not imported.");

                        continue;
                    }
                    $status = match (strtolower((string) $row->status)) {
                        'paid' => 'paid', 'cancelled' => 'cancelled', 'refunded' => 'refunded',
                        default => 'unpaid', // Unpaid, Payment Pending, Collections, Draft
                    };
                    $invoice = $existing[$row->id] ?? new Invoice;
                    $isNew = ! $invoice->exists;
                    $invoice->forceFill($this->invoiceAttributes($row, $user, $status, $invoice))->save();
                    $this->count('invoices', $isNew ? 'created' : 'updated');

                    foreach ($items[$row->id] ?? [] as $line) {
                        $type = strtolower((string) $line->type);
                        $service = str_contains($type, 'hosting') || $type === 'upgrade' ? ($services[$line->relid] ?? null) : null;
                        $domain = str_starts_with($type, 'domain') ? ($domains[$line->relid] ?? null) : null;
                        $kind = match (true) {
                            $service !== null && $service->status === 'pending' => 'new_service',
                            $service !== null && $type === 'hosting' => 'renew_service',
                            $domain !== null => 'renew_domain',
                            default => 'other',
                        };
                        $item = $existingItems[$line->id] ?? new InvoiceItem;
                        $item->forceFill([
                            'invoice_id' => $invoice->id,
                            'kind' => $kind,
                            'service_id' => $service?->id,
                            'domain_id' => $domain?->id,
                            'description' => Str::limit(trim(strip_tags(html_entity_decode((string) $line->description))), 250, '') ?: 'Item',
                            'sac' => config('billing.sac'),
                            'amount' => round((float) $line->amount, 2),
                            'meta' => array_filter([
                                'legacy_type' => $line->type,
                                'months' => $kind === 'renew_service' ? BillingCycle::from($service->cycle)->months() : null,
                                'years' => $kind === 'renew_domain' ? 1 : null,
                            ]),
                            'legacy_whmcs_item_id' => $line->id,
                        ])->save();
                    }
                }
            });
            $this->tick('invoices', $done += $rows->count(), $total);
        });
    }

    private function payments(int $chunk): void
    {
        $src = $this->source();
        $query = $src->table('tblaccounts')->where('invoiceid', '>', 0)->where('amountin', '>', 0);
        $total = (clone $query)->count();
        $done = 0;

        $query->orderBy('id')->chunkById($chunk, function (Collection $rows) use ($total, &$done) {
            DB::transaction(function () use ($rows) {
                $invoices = Invoice::whereIn('legacy_whmcs_invoice_id', $rows->pluck('invoiceid'))->get()->keyBy('legacy_whmcs_invoice_id');
                $existing = Payment::whereIn('gateway_payment_id', $rows->map(fn ($r) => "whmcs-{$r->id}"))->pluck('gateway_payment_id')->flip();

                foreach ($rows as $row) {
                    $invoice = $invoices[$row->invoiceid] ?? null;
                    if (! $invoice) {
                        $this->skip('payments', "Payment {$row->id}: invoice {$row->invoiceid} was not imported.");

                        continue;
                    }
                    if (isset($existing["whmcs-{$row->id}"])) {
                        $this->count('payments', 'skipped');

                        continue;
                    }
                    $payment = new Payment([
                        'invoice_id' => $invoice->id, 'gateway' => 'whmcs', 'gateway_payment_id' => "whmcs-{$row->id}",
                        'currency' => $invoice->currency, 'amount' => round((float) $row->amountin, 2), 'status' => 'captured',
                        'payload' => ['whmcs_gateway' => $row->gateway, 'transaction_id' => $row->transid],
                    ]);
                    $payment->created_at = $this->date($row->date) ?? now();
                    $payment->save();
                    $this->count('payments', 'created');
                }
            });
            $this->tick('payments', $done += $rows->count(), $total);
        });
    }

    private function tickets(int $chunk): void
    {
        $src = $this->source();
        $departments = $src->getSchemaBuilder()->hasTable('tblticketdepartments')
            ? $src->table('tblticketdepartments')->pluck('name', 'id')->map(fn ($name) => $this->department((string) $name))->all()
            : [];
        $query = $src->table('tbltickets');
        if ($src->getSchemaBuilder()->hasColumn('tbltickets', 'merged_ticket_id')) {
            $query->where('merged_ticket_id', 0);
        }
        $total = (clone $query)->count();
        $done = 0;

        $query->orderBy('id')->chunkById($chunk, function (Collection $rows) use ($src, $departments, $total, &$done) {
            $replies = $src->table('tblticketreplies')->whereIn('tid', $rows->pluck('id'))->orderBy('id')->get()->groupBy('tid');

            DB::transaction(function () use ($rows, $replies, $departments) {
                $users = $this->usersFor($rows->pluck('userid'));
                $existing = Ticket::whereIn('legacy_whmcs_ticket_id', $rows->pluck('id'))->get()->keyBy('legacy_whmcs_ticket_id');
                $serviceRefs = $rows->pluck('service')->filter(fn ($s) => preg_match('/^S\d+$/', (string) $s))->map(fn ($s) => (int) substr($s, 1));
                $services = Service::whereIn('legacy_whmcs_service_id', $serviceRefs)->pluck('id', 'legacy_whmcs_service_id');
                $knownReplies = TicketMessage::whereIn('legacy_whmcs_reply_id', $replies->flatten(1)->pluck('id'))->pluck('legacy_whmcs_reply_id')->flip();

                foreach ($rows as $row) {
                    $user = $users[$row->userid] ?? null;
                    if (! $user) {
                        $this->skip('tickets', "Ticket {$row->tid}: from a guest or a client that was not imported.");

                        continue;
                    }
                    $ticket = $existing[$row->id] ?? new Ticket;
                    $isNew = ! $ticket->exists;
                    $number = Str::limit(preg_replace('/[^A-Za-z0-9-]/', '', (string) $row->tid), 16, '') ?: "W{$row->id}";
                    if ($isNew && Ticket::where('number', $number)->exists()) {
                        $number = Str::limit("W{$row->id}", 16, '');
                    }
                    $ticket->forceFill([
                        'user_id' => $user->id,
                        'service_id' => preg_match('/^S(\d+)$/', (string) $row->service, $m) ? ($services[(int) $m[1]] ?? null) : null,
                        'department' => $departments[$row->did] ?? 'support',
                        'subject' => Str::limit(html_entity_decode((string) $row->title), 160, '') ?: 'Support request',
                        'priority' => match (strtolower((string) $row->urgency)) { 'low' => 'low', 'high' => 'high', default => 'normal' },
                        'status' => match (strtolower((string) $row->status)) {
                            'answered' => 'answered', 'customer-reply' => 'customer_reply', 'closed' => 'closed', default => 'open',
                        },
                        'last_reply_at' => $this->date($row->lastreply) ?? $this->date($row->date),
                        'legacy_whmcs_ticket_id' => $row->id,
                    ] + ($isNew ? ['number' => $number, 'created_at' => $this->date($row->date) ?? now()] : []));
                    $ticket->save();

                    if ($isNew) {
                        $this->message($ticket, $user, false, $user->name, (string) $row->message, $row->date, null);
                    }
                    foreach ($replies[$row->id] ?? [] as $reply) {
                        if (isset($knownReplies[$reply->id])) {
                            continue;
                        }
                        $staff = trim((string) $reply->admin) !== '';
                        $this->message($ticket, $staff ? null : $user, $staff, $staff ? $reply->admin : ($reply->name ?: $user->name), (string) $reply->message, $reply->date, $reply->id);
                    }
                    $this->count('tickets', $isNew ? 'created' : 'updated');
                }
            });
            $this->tick('tickets', $done += $rows->count(), $total);
        });
    }

    // ---------------------------------------------------------------- helpers

    private function invoiceAttributes(object $row, User $user, string $status, Invoice $invoice): array
    {
        $tax1 = round((float) $row->tax, 2);
        $tax2 = round((float) $row->tax2, 2);
        $country = $user->country ?: 'IN';
        // WHMCS has two generic tax levels. Indian setups use level 1 + 2 as CGST + SGST, or level 1 alone as IGST.
        [$type, $cgst, $sgst, $igst, $rate] = match (true) {
            $tax2 > 0 => ['intra', $tax1, $tax2, 0.0, (float) $row->taxrate + (float) $row->taxrate2],
            $tax1 > 0 => ['inter', 0.0, 0.0, $tax1, (float) $row->taxrate],
            $country !== 'IN' => ['export', 0.0, 0.0, 0.0, 0.0],
            default => ['none', 0.0, 0.0, 0.0, 0.0],
        };
        $states = config('billing.states');
        $number = null;
        if ($status === 'paid' || $invoice->number) {
            $number = $invoice->number ?? (trim((string) $row->invoicenum) ?: (string) $row->id);
            if (! $invoice->number && Invoice::where('number', $number)->exists()) {
                $number = "WHMCS-{$number}";
            }
        }

        return [
            'user_id' => $user->id,
            'number' => $number,
            'status' => $status,
            'currency' => $user->currency ?? $this->tax->currencyFor($country),
            'tax_type' => $type,
            'tax_rate' => round($rate, 2),
            'subtotal' => round((float) $row->subtotal, 2),
            'cgst' => $cgst,
            'sgst' => $sgst,
            'igst' => $igst,
            'total' => round((float) $row->total, 2),
            'place_of_supply' => $country !== 'IN'
                ? '96 - Other Country ('.(config('countries')[$country] ?? $country).')'
                : (isset($states[$user->state]) ? "{$user->state} - {$states[$user->state]}" : 'India'),
            'billing' => $invoice->billing ?? $user->billingSnapshot(),
            'due_at' => $this->date($row->duedate) ?? $this->date($row->date) ?? now(),
            'paid_at' => $status === 'paid' ? ($this->date($row->datepaid) ?? $this->date($row->date)) : null,
            'legacy_whmcs_invoice_id' => $row->id,
            'created_at' => $invoice->created_at ?? $this->date($row->date) ?? now(),
        ];
    }

    private function message(Ticket $ticket, ?User $author, bool $staff, string $name, string $body, ?string $date, ?int $legacyId): void
    {
        $message = new TicketMessage([
            'ticket_id' => $ticket->id, 'user_id' => $author?->id, 'is_staff' => $staff,
            'author_name' => Str::limit($name, 120, '') ?: 'Support',
            'body' => trim(html_entity_decode(strip_tags(str_ireplace(['<br>', '<br/>', '<br />', '</p>'], "\n", $body)))) ?: '(empty message)',
        ]);
        $message->forceFill(['legacy_whmcs_reply_id' => $legacyId, 'created_at' => $this->date($date) ?? now()])->save();
    }

    /** @return Collection<int, User> keyed by WHMCS client id */
    private function usersFor(Collection $legacyIds): Collection
    {
        return User::whereIn('legacy_whmcs_client_id', $legacyIds->filter()->unique())->get()->keyBy('legacy_whmcs_client_id');
    }

    /** Indian state name (or code) from WHMCS -> GST state code. */
    private function stateCode(string $state): ?string
    {
        $normal = fn (string $s) => preg_replace('/[^a-z]/', '', strtolower($s));
        $state = trim($state);
        if ($state === '') {
            return null;
        }
        $states = config('billing.states');
        if (isset($states[$state])) {
            return $state;
        }
        $aliases = ['orissa' => 'odisha', 'pondicherry' => 'puducherry', 'uttaranchal' => 'uttarakhand', 'newdelhi' => 'delhi',
            'nctofdelhi' => 'delhi', 'jammukashmir' => 'jammuandkashmir', 'andamannicobar' => 'andamanandnicobarislands',
            'damananddiu' => 'dadraandnagarhavelianddamananddiu', 'dadraandnagarhaveli' => 'dadraandnagarhavelianddamananddiu'];
        $key = $normal($state);
        $key = $aliases[$key] ?? $key;
        foreach ($states as $code => $name) {
            if ($normal($name) === $key) {
                return (string) $code;
            }
        }

        return null;
    }

    private function department(string $name): string
    {
        $name = strtolower($name);
        foreach (config('whmcs.departments') as $key => $words) {
            foreach ($words as $word) {
                if (str_contains($name, $word)) {
                    return $key;
                }
            }
        }

        return 'support';
    }

    private function date(mixed $value): ?Carbon
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }
        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /** One bcrypt hash of a random secret shared by imported accounts (they sign in through legacy_password). */
    private function unusablePassword(): string
    {
        return $this->unusablePassword ??= Hash::make(Str::random(48));
    }

    private function count(string $step, string $what): void
    {
        $this->counts[$step][$what] = ($this->counts[$step][$what] ?? 0) + 1;
    }

    private function skip(string $step, string $reason): void
    {
        $this->count($step, 'skipped');
        $this->note('skip', $reason);
    }

    private function note(string $level, string $message): void
    {
        if (count($this->log) < 5000) {
            $this->log[] = '['.$level.'] '.$message;
        }
    }

    private function tick(string $step, int $done, int $total): void
    {
        if ($this->progress) {
            ($this->progress)($step, $done, $total);
        }
    }
}
