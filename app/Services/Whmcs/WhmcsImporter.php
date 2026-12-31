<?php

namespace App\Services\Whmcs;

use App\Enums\BillingCycle;
use App\Models\Currency;
use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\ImportRun;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Registrar;
use App\Models\Server;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Rules\Gstin;
use App\Services\Billing\TaxCalculator;
use App\Services\Billing\WalletService;
use App\Services\Pricing\PricingService;
use App\Services\Provisioning\Provisioner;
use App\Observers\ClientChangeObserver;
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
 * - Per row: a row that fails is rolled back on its own (savepoint), counted under "errors" with the reason, and the
 *   run goes on. Every step reports created / updated / skipped / errors (ImportRun::counts) plus the reasons (log).
 * - Clients keep their WHMCS client id as users.client_number ("Client #1234") and get a support PIN; the WHMCS credit
 *   balance becomes an "imported" wallet line (WalletService::importCredit, reference WHMCS-CREDIT-{id}).
 * - Read-only on the WHMCS side. Server secrets are not copied (re-enter API tokens at /admin/servers). Service
 *   passwords are decrypted only when WHMCS_CC_ENCRYPTION_HASH is set (WhmcsCrypt), else left empty.
 */
class WhmcsImporter
{
    public const STEPS = ['currencies', 'clients', 'servers', 'services', 'domains', 'invoices', 'orders', 'payments', 'tickets'];

    private const CYCLES = [
        'monthly' => 'monthly', 'quarterly' => 'quarterly', 'semi-annually' => 'semiannually', 'semiannually' => 'semiannually',
        'annually' => 'annually', 'biennially' => 'biennially', 'triennially' => 'triennially',
        'one time' => 'onetime', 'onetime' => 'onetime', 'free account' => 'free', 'free' => 'free',
    ];

    /** WHMCS statuses brought over (owner, 2026-12-14). A row already here is always updated, so a later cancel follows. */
    public const SERVICE_STATUSES = ['active', 'suspended'];

    public const DOMAIN_STATUSES = ['active', 'pending', 'pending registration', 'pending transfer', 'grace', 'redemption'];

    /** Raised when rows already imported must be read again: the next live sync after the update then reads everything once. */
    public const VERSION = 4;

    /** Count keys shown in every report, in this order. */
    public const COUNT_KEYS = ['created', 'updated', 'skipped', 'errors'];

    private array $counts = [];

    /** Live sync: read only rows changed since this time (null = every row). */
    private ?Carbon $since = null;

    private array $log = [];

    /** @var array<int, string> WHMCS currency id => our code */
    private array $currencies = [];

    /** @var array<int, ?string> WHMCS client id => currency, for clients merged into another account */
    private array $mergedCurrency = [];

    /** @var callable|null fn(string $step, int $done, int $total) */
    private $progress = null;

    private ?string $unusablePassword = null;

    /** Live sync only: what is new in WHMCS this pass (clients, orders, tickets, client replies), for the team Telegram alert. */
    private array $fresh = [];

    private bool $alerting = false;

    private ?ImportRun $run = null;

    public function __construct(private readonly PricingService $pricing, private readonly TaxCalculator $tax) {}

    public function source(): ConnectionInterface
    {
        return DB::connection(config('whmcs.connection'));
    }

    /** Connection test + row counts of the source tables, for /admin/migrate-whmcs. */
    /** Cache keys of what the Migrate WHMCS page reads from WHMCS (owner 2026-12-21: big tables made every open slow). */
    public const PAGE_CACHE = ['whmcs.page.check', 'whmcs.page.products'];

    public const PAGE_CACHE_SECONDS = 600;

    /** check() for the admin page, kept 10 minutes when it worked ($fresh re-reads WHMCS). */
    public function cachedCheck(bool $fresh = false): array
    {
        if ($fresh) {
            \Illuminate\Support\Facades\Cache::forget(self::PAGE_CACHE[0]);
        }
        $check = \Illuminate\Support\Facades\Cache::get(self::PAGE_CACHE[0]);
        if (! is_array($check)) {
            $check = $this->check() + ['read_at' => now()->toDateTimeString()];
            if ($check['ok']) {
                \Illuminate\Support\Facades\Cache::put(self::PAGE_CACHE[0], $check, self::PAGE_CACHE_SECONDS);
            }
        }

        return $check;
    }

    /** products() with the WHMCS counts kept 10 minutes; the plan of each is always read fresh from the mapping here. */
    public function cachedProducts(bool $fresh = false): array
    {
        if ($fresh) {
            \Illuminate\Support\Facades\Cache::forget(self::PAGE_CACHE[1]);
        }
        $raw = \Illuminate\Support\Facades\Cache::remember(self::PAGE_CACHE[1], self::PAGE_CACHE_SECONDS, fn () => $this->productRows());
        $map = $this->productMap();

        return array_map(fn (array $p) => $p + ['plan' => isset($map[$p['pid']]) && $this->planInfo($map[$p['pid']]) ? $map[$p['pid']] : null], $raw);
    }

    /**
     * Services already imported from WHMCS product $pid move to plan $slug (and its group), e.g. Titan mail first mapped
     * to Google Workspace (owner 2026-12-21). The live sync reads only changed rows, so a new mapping is applied here.
     * Amounts, dates and logins stay as they are. Returns how many services changed.
     */
    public function remapServices(int $pid, string $slug): int
    {
        $plan = $this->planInfo($slug);
        if (! $plan) {
            return 0;
        }
        $changed = 0;
        foreach ($this->source()->table('tblhosting')->where('packageid', $pid)->pluck('id')->chunk(1000) as $ids) {
            $changed += Service::whereIn('legacy_whmcs_service_id', $ids->all())
                ->where(fn ($q) => $q->where('plan_slug', '!=', $slug)->orWhere('group', '!=', $plan['group']))
                ->update(['plan_slug' => $slug, 'group' => $plan['group']]);
        }

        return $changed;
    }

    public static function forgetPageCache(): void
    {
        foreach (self::PAGE_CACHE as $key) {
            \Illuminate\Support\Facades\Cache::forget($key);
        }
    }

    public function check(): array
    {
        try {
            $db = $this->source();
            $tables = ['tblcurrencies', 'tblclients', 'tblproducts', 'tblservers', 'tblhosting', 'tbldomains', 'tblinvoices', 'tblinvoiceitems', 'tblaccounts', 'tblticketdepartments', 'tbltickets', 'tblticketreplies'];

            return ['ok' => true, 'counts' => collect($tables)->mapWithKeys(fn ($t) => [$t => $db->getSchemaBuilder()->hasTable($t) ? $db->table($t)->count() : null])->all()];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => Str::limit(preg_replace('/\s*\(Connection: .*$/s', '', $e->getMessage()), 300)];
        }
    }

    /**
     * WHMCS products with their service count and the plan each maps to (null = not mapped), for the mapping step.
     *
     * @return list<array{pid: int, name: string, group: string, services: int, live: int, plan: ?string}>
     */
    public function products(): array
    {
        $map = $this->productMap();

        return array_map(fn (array $p) => $p + ['plan' => isset($map[$p['pid']]) && $this->planInfo($map[$p['pid']]) ? $map[$p['pid']] : null], $this->productRows());
    }

    /** @return list<array{pid: int, name: string, type: string, group: string, services: int, live: int}> read from WHMCS */
    private function productRows(): array
    {
        $src = $this->source();
        $groups = $src->getSchemaBuilder()->hasTable('tblproductgroups') ? $src->table('tblproductgroups')->pluck('name', 'id')->all() : [];
        $hasGid = $src->getSchemaBuilder()->hasColumn('tblproducts', 'gid');
        $services = $src->table('tblhosting')->selectRaw('packageid, count(*) as n')->groupBy('packageid')->pluck('n', 'packageid')->all();
        // "live" = the services an import brings over (active / suspended); the rest are left out anyway.
        $live = $src->table('tblhosting')->whereRaw('LOWER(domainstatus) IN (\''.implode("','", self::SERVICE_STATUSES).'\')')
            ->selectRaw('packageid, count(*) as n')->groupBy('packageid')->pluck('n', 'packageid')->all();

        return $src->table('tblproducts')->orderBy('id')->get()->map(fn ($p) => [
            'pid' => (int) $p->id,
            'name' => (string) $p->name,
            'type' => strtolower((string) ($p->type ?? '')), // hostingaccount, reselleraccount, server, other
            'group' => $hasGid ? (string) ($groups[$p->gid] ?? '') : '',
            'services' => (int) ($services[$p->id] ?? 0),
            'live' => (int) ($live[$p->id] ?? 0),
        ])->all();
    }

    /** @var array<string, array|null> */
    private array $planInfo = [];

    /**
     * A plan by slug: the live catalogue, else a plan kept only for imported services (not sold, e.g. a WHMCS product
     * kept under its own name, owner 2026-12-21). Null = no such plan.
     */
    public function planInfo(string $slug): ?array
    {
        return $this->planInfo[$slug] ??= $this->pricing->plan($slug)
            ?? HostingPlan::where('slug', $slug)->first(['slug', 'name', 'group'])?->only(['slug', 'name', 'group']);
    }

    /** @return array<int, string> WHMCS pid => plan slug (the mapping saved at Migrate WHMCS first, then hosting_plans.legacy_whmcs_pid). */
    public function productMap(): array
    {
        return array_filter((array) config('whmcs.products', [])) + HostingPlan::whereNotNull('legacy_whmcs_pid')->pluck('slug', 'legacy_whmcs_pid')->all();
    }

    /**
     * @param  list<string>  $steps
     */
    public function run(array $steps = self::STEPS, int $chunk = 500, bool $dryRun = false, ?callable $progress = null, ?int $userId = null, bool $sync = false, ?\DateTimeInterface $since = null): ImportRun
    {
        $this->since = $since ? Carbon::instance($since) : null;
        $steps = array_values(array_intersect(self::STEPS, $steps));
        if (! in_array('currencies', $steps, true)) {
            array_unshift($steps, 'currencies'); // every later step needs the currency map
        }
        $this->progress = $progress;
        $this->counts = $this->log = $this->fresh = [];
        $this->alerting = $sync && ! $dryRun;
        $chunk = max(10, min(5000, $chunk));

        // One at a time: two runs started in the same second would both find nothing running.
        $run = \Illuminate\Support\Facades\Cache::lock('whmcs-import-start', 10)->block(5, fn () => \App\Support\WhmcsSync::busy() ? null : ImportRun::create([
            'user_id' => $userId, 'status' => 'running', 'dry_run' => $dryRun,
            'options' => ['steps' => $steps, 'chunk' => $chunk, 'version' => self::VERSION] + ($sync ? ['sync' => true] : []) + ($this->since ? ['since' => $this->since->toDateTimeString()] : []), 'started_at' => now(),
        ]));
        if (! $run) {
            throw new \RuntimeException(\App\Support\WhmcsSync::busyMessage());
        }
        $this->run = $run;
        \App\Support\WhmcsSync::seen($run);

        if ($dryRun) {
            DB::beginTransaction();
        }
        $status = $dryRun ? 'rolled_back' : 'completed';
        ClientChangeObserver::$via = 'WHMCS';
        try {
            foreach ($steps as $step) {
                $this->{$step}($chunk);
            }
        } catch (Throwable $e) {
            $status = 'failed';
            $this->note('error', 'Stopped: '.$e->getMessage().' (earlier chunks are kept; fix the cause and run again, nothing will duplicate)');
            report($e);
        } finally {
            ClientChangeObserver::$via = null;
            if ($dryRun) {
                DB::rollBack();
            }
        }

        $run->update(['status' => $status, 'counts' => $this->counts, 'log' => implode("\n", $this->log), 'finished_at' => now()]);
        if ($this->alerting && $this->fresh !== []) {
            app(\App\Services\Notify\WhmcsSyncAlerts::class)->send($this->fresh);
        }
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
        $schema = $src->getSchemaBuilder();
        $hasUsers = $schema->hasTable('tblusers_clients') && $schema->hasTable('tblusers');
        $hasTaxId = $schema->hasColumn('tblclients', 'tax_id');
        $hasCredit = $schema->hasColumn('tblclients', 'credit');
        $total = $this->changed($src->table('tblclients'), 'tblclients')->count();
        // Accounts made here before the import that hold a WHMCS id as their client number move above every WHMCS id.
        $floor = max((int) $src->table('tblclients')->max('id'), (int) User::max('client_number'));
        $wallet = app(WalletService::class);
        $done = 0;

        $this->changed($src->table('tblclients'), 'tblclients')->orderBy('id')->chunkById($chunk, function (Collection $rows) use ($src, $hasUsers, $hasTaxId, $hasCredit, $wallet, $total, &$floor, &$done) {
            // WHMCS 8 keeps logins in tblusers (the owner of each client account); older versions in tblclients.password.
            $owners = $hasUsers
                ? $src->table('tblusers_clients as uc')->join('tblusers as u', 'u.id', '=', 'uc.auth_user_id')
                    ->where('uc.owner', 1)->whereIn('uc.client_id', $rows->pluck('id'))->get(['u.password', 'u.email', 'uc.client_id'])
                : collect();
            $ownerPasswords = $owners->pluck('password', 'client_id')->all();
            $logins = $owners->pluck('email', 'client_id');
            foreach ($rows as $row) {
                $login = strtolower(trim((string) ($logins[$row->id] ?? '')));
                if ($login !== '' && $login !== strtolower(trim((string) $row->email))) {
                    $this->note('warn', "Client {$row->id}: signs in to WHMCS as {$login}, but here the login is the profile email ".strtolower(trim((string) $row->email)).'. Tell the client.');
                }
            }

            DB::transaction(function () use ($rows, $ownerPasswords, $hasTaxId, $hasCredit, $wallet, &$floor) {
                $byLegacy = User::whereIn('legacy_whmcs_client_id', $rows->pluck('id'))->get()->keyBy('legacy_whmcs_client_id');

                foreach ($rows as $row) {
                    $this->attempt('clients', "Client {$row->id}", function () use ($row, $byLegacy, $ownerPasswords, $hasTaxId, $hasCredit, $wallet, &$floor) {
                        $email = strtolower(trim((string) $row->email));
                        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            return $this->skip('clients', "Client {$row->id}: invalid email \"{$email}\".");
                        }
                        $user = $byLegacy[$row->id] ?? null;
                        // Asked now, not for the whole batch at once: an account created earlier in this same batch may have this email (WHMCS
                        // has it twice, sometimes in another letter case), or one that had it may just have taken another.
                        if (! $user && ($existing = User::where('email', $email)->first())) {
                            if ($existing->legacy_whmcs_client_id) {
                                // Same inbox as another WHMCS client (often only the letter case differs): merge into that account,
                                // so this client's services, domains, invoices and tickets are not lost.
                                if ((int) $existing->legacy_whmcs_client_id !== (int) $row->id) {
                                    DB::table('whmcs_client_aliases')->updateOrInsert(['legacy_whmcs_client_id' => $row->id],
                                        ['user_id' => $existing->id, 'email' => Str::limit(trim((string) $row->email), 250, ''), 'updated_at' => now(), 'created_at' => now()]);
                                    $this->note('info', "Client {$row->id} (".trim((string) $row->email).") has the same email as WHMCS client {$existing->legacy_whmcs_client_id}: merged into that account (Client #{$existing->client_number}).");
                                }

                                if ($hasCredit) {
                                    $this->walletCredit($wallet, $existing, (float) $row->credit, (int) $row->id, $this->currencies[(int) $row->currency] ?? null);
                                }

                                return $this->count('clients', 'merged');
                            }
                            $user = $existing; // an account created here before the import: link it
                            $this->note('info', "Client {$row->id}: linked to the existing account {$email}.");
                        }
                        $isNew = ! $user;
                        // Someone signed up here with this email and never confirmed it: it may not be the client, so the account
                        // takes the WHMCS password like a new one before the client's services appear in it.
                        $unconfirmed = $user && ! $user->legacy_whmcs_client_id && ! $user->email_verified_at && ! $user->isStaff();
                        $user ??= new User;

                        // The WHMCS client id stays the client number. Someone else holding it (an account made here
                        // before the import) gets a new number above every WHMCS id.
                        $holder = User::where('client_number', $row->id)->when($user->exists, fn ($q) => $q->whereKeyNot($user->id))->first();
                        if ($holder) {
                            $holder->forceFill(['client_number' => ++$floor])->save();
                            $this->note('warn', "Client #{$row->id} was used by {$holder->email} (created here); that account is now Client #{$floor}.");
                        }

                        $country = strtoupper(substr((string) $row->country, 0, 2)) ?: 'IN';
                        $taxId = $hasTaxId ? strtoupper(preg_replace('/\s/', '', (string) $row->tax_id)) : '';
                        $gstin = preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $taxId) && Gstin::checksumOk($taxId) ? $taxId : null;
                        $legacyPassword = $ownerPasswords[$row->id] ?? $row->password ?? null;
                        $company = Str::limit($this->text($row->companyname), 120, '') ?: null;

                        $user->forceFill([
                            'name' => Str::limit($this->text("{$row->firstname} {$row->lastname}") ?: ($company ?: Str::before($email, '@')), 120, ''),
                            'email' => $email,
                            'company' => $company,
                            'account_type' => $company || $gstin ? 'business' : 'personal',
                            'gstin' => $gstin,
                            // A VAT / tax number from outside India (an invalid "GSTIN" from India is dropped).
                            'tax_id' => ! $gstin && $country !== 'IN' && $taxId !== '' ? Str::limit($taxId, 40, '') : null,
                            'phone' => Str::limit(preg_replace('/[^\d+]/', '', (string) $row->phonenumber), 20, '') ?: null,
                            'address_line1' => Str::limit($this->text($row->address1), 160, '') ?: null,
                            'address_line2' => Str::limit($this->text($row->address2), 160, '') ?: null,
                            'city' => Str::limit($this->text($row->city), 80, '') ?: null,
                            'state' => $country === 'IN' ? $this->stateCode($this->text($row->state)) : (Str::limit($this->text($row->state), 80, '') ?: null),
                            'postcode' => Str::limit((string) $row->postcode, 12, '') ?: null,
                            'country' => $country,
                            'currency' => $this->currencies[(int) $row->currency] ?? null,
                            'status' => in_array(strtolower((string) $row->status), ['active', 'inactive', 'closed'], true) ? strtolower($row->status) : 'active',
                            'legacy_whmcs_client_id' => $row->id,
                            'client_number' => $row->id,
                        ]);
                        if ($user->isStaff()) {
                            $user->status = $user->getOriginal('status'); // a closed client record never locks a staff member out
                        }
                        if ($unconfirmed) {
                            $user->forceFill(['password' => $this->unusablePassword(), 'legacy_password' => $legacyPassword ?: null,
                                'remember_token' => null, 'email_verified_at' => now()]);
                        }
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
                        if (blank($user->support_pin) && ! $user->isStaff()) {
                            $user->support_pin = User::newSupportPin(); // linked accounts made before PINs existed
                        }
                        $user->save();
                        $this->count('clients', $isNew ? 'created' : 'updated');
                        if ($isNew) {
                            $this->fresh('clients', $row->datecreated, ['name' => $user->name, 'email' => $user->email, 'number' => $user->client_number,
                                'company' => $user->company, 'country' => $user->country, 'user_id' => $user->id]);
                        }

                        if ($hasCredit) {
                            $this->walletCredit($wallet, $user, (float) $row->credit, (int) $row->id);
                        }
                    });
                }
            });
            $this->tick('clients', $done += $rows->count(), $total);
        });
    }

    /** WHMCS credit balance -> one "imported" wallet line (a re-run writes only a change). */
    private function walletCredit(WalletService $wallet, User $user, float $credit, int $clientId, ?string $merged = null): void
    {
        $reference = "WHMCS-CREDIT-{$clientId}";
        $currency = $user->wallet_currency ?: ($user->currency ?? $this->tax->currencyFor($user->country));
        $first = ! \App\Models\WalletTransaction::where('reference', $reference)->where('source', 'imported')->exists();
        if ($first && $credit <= 0) {
            return;
        }
        if ($merged !== null && $merged !== $currency) { // one currency per wallet
            $this->note('warn', "Client {$clientId}: wallet credit {$credit} {$merged} not added, because the account it was merged into has a {$currency} wallet. Add it by hand.");

            return;
        }
        try {
            if ($wallet->importCredit($user, $credit, $currency, $reference)) {
                $this->count('wallet', $first ? 'created' : 'updated');
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->count('wallet', 'errors');
            $this->note('error', "Client {$clientId}: wallet credit {$credit} {$currency} not imported: ".collect($e->errors())->flatten()->first());
        }
    }

    private function servers(int $chunk): void
    {
        // Owner 2026-12-16: only servers that still hold an Active / Suspended account (old, unused WHMCS servers stay behind).
        $live = $this->source()->table('tblhosting')->whereIn('domainstatus', ['Active', 'Suspended'])->where('server', '>', 0)
            ->distinct()->pluck('server')->map(fn ($id) => (int) $id)->flip();
        foreach ($this->source()->table('tblservers')->orderBy('id')->get() as $row) {
            if (! $live->has((int) $row->id) && ! Server::where('legacy_whmcs_server_id', $row->id)->exists()) {
                $this->skip('servers', "Server {$row->id} ({$row->name}): no active or suspended account in WHMCS, not imported.");

                continue;
            }
            $module = strtolower((string) $row->type);
            if (! isset(Server::MODULES[$module])) {
                $this->skip('servers', "Server {$row->id} ({$row->name}): module \"{$row->type}\" is not supported here.");

                continue;
            }
            $ip = filter_var($row->ipaddress, FILTER_VALIDATE_IP) ? $row->ipaddress : null;
            if (Server::where('legacy_whmcs_server_id', $row->id)->exists()) {
                // Already here: staff own its details now (token, hostname, packages), a re-run leaves it alone.
                $this->count('servers', 'kept');

                continue;
            }
            // A server staff already added here by hand (same hostname or IP) is linked, keeping its token and packages.
            $server = Server::whereNull('legacy_whmcs_server_id')->where('module', $module)
                ->where(fn ($q) => $q->when(filled($row->hostname), fn ($q) => $q->orWhere('hostname', $row->hostname))
                    ->when($ip, fn ($q) => $q->orWhere('hostname', $ip)->orWhere('ip_address', $ip)))
                ->when(blank($row->hostname) && ! $ip, fn ($q) => $q->whereRaw('1 = 0'))
                ->first();
            if ($server) {
                $server->forceFill(['legacy_whmcs_server_id' => $row->id])->save();
                $this->count('servers', 'linked');
                $this->note('info', "Server {$server->name}: linked to WHMCS server {$row->id} (kept the token you entered).");

                continue;
            }
            $server = new Server([
                'legacy_whmcs_server_id' => $row->id,
                'name' => Str::limit((string) $row->name, 80, '') ?: ($row->hostname ?: "Server {$row->id}"),
                'module' => $module,
                'hostname' => $row->hostname ?: $row->ipaddress,
                'ip_address' => $ip,
                'username' => $row->username ?: 'root',
                'max_accounts' => (int) ($row->maxaccounts ?? 0) ?: null,
            ]);
            // WHMCS encrypts server secrets with its own key: they cannot be copied. Inactive until a token is entered.
            $server->fill(['credentials' => '', 'is_active' => false, 'verify_tls' => true]);
            $this->note('info', "Server {$server->name}: enter its API token at /admin/servers, then mark it active.");
            $server->save();
            $this->count('servers', 'created');
        }
    }

    private function services(int $chunk): void
    {
        $src = $this->source();
        $schema = $src->getSchemaBuilder();
        $products = $src->table('tblproducts')->get(['id', 'name'])->keyBy('id');
        $planByPid = $this->productMap();
        $servers = Server::whereNotNull('legacy_whmcs_server_id')->pluck('id', 'legacy_whmcs_server_id')->all();
        $hasFirst = $schema->hasColumn('tblhosting', 'firstpaymentamount');
        $hasPassword = $schema->hasColumn('tblhosting', 'password');
        $hasIp = $schema->hasColumn('tblhosting', 'dedicatedip');
        $hasOrder = $schema->hasColumn('tblhosting', 'orderid');
        $crypt = filled(config('whmcs.cc_encryption_hash')) ? new WhmcsCrypt((string) config('whmcs.cc_encryption_hash')) : null;
        $total = $this->changed($src->table('tblhosting'), 'tblhosting')->count();
        $done = 0;
        $unmapped = [];
        $passwords = ['copied' => 0, 'unreadable' => 0, 'no_key' => 0];

        $this->changed($src->table('tblhosting'), 'tblhosting')->orderBy('id')->chunkById($chunk, function (Collection $rows) use ($products, $planByPid, $servers, $hasFirst, $hasPassword, $hasIp, $hasOrder, $crypt, $total, &$done, &$unmapped, &$passwords) {
            DB::transaction(function () use ($rows, $products, $planByPid, $servers, $hasFirst, $hasPassword, $hasIp, $hasOrder, $crypt, &$unmapped, &$passwords) {
                $users = $this->usersFor($rows->pluck('userid'));
                $orders = $hasOrder ? $this->ordersFor($rows->pluck('orderid')) : [];
                $existing = Service::whereIn('legacy_whmcs_service_id', $rows->pluck('id'))->get()->keyBy('legacy_whmcs_service_id');

                foreach ($rows as $row) {
                    $this->attempt('services', "Service {$row->id}", function () use ($row, $users, $orders, $existing, $products, $planByPid, $servers, $hasFirst, $hasPassword, $hasIp, $crypt, &$unmapped, &$passwords) {
                        $whmcsStatus = strtolower(trim((string) $row->domainstatus));
                        if (! isset($existing[$row->id]) && ! in_array($whmcsStatus, self::SERVICE_STATUSES, true)) {
                            return $this->count('services', 'left_out'); // owner: only active and suspended services come over
                        }
                        $user = $users[$row->userid] ?? null;
                        $slug = $planByPid[$row->packageid] ?? null;
                        $plan = $slug ? $this->planInfo($slug) : null;
                        $cycle = self::CYCLES[strtolower(trim((string) $row->billingcycle))] ?? null;

                        if (! $user) {
                            return $this->skip('services', "Service {$row->id}: client {$row->userid} was not imported.");
                        }
                        if (! $plan) {
                            $unmapped[$row->packageid] = ($products[$row->packageid]->name ?? 'unknown')." (pid {$row->packageid})";

                            return $this->count('services', 'skipped');
                        }
                        if (! $cycle) {
                            return $this->skip('services', "Service {$row->id}: billing cycle \"{$row->billingcycle}\" is not known here.");
                        }
                        // One-time and free services never renew: no next due date, no recurring amount.
                        $recurring = ! isset(Service::NON_RECURRING[$cycle]);
                        $amount = round((float) $row->amount, 2);

                        $service = $existing[$row->id] ?? new Service;
                        $isNew = ! $service->exists;
                        $service->forceFill([
                            'user_id' => $user->id,
                            'plan_slug' => $slug,
                            'group' => $plan['group'],
                            'cycle' => $cycle,
                            'domain' => strtolower(trim((string) $row->domain)) ?: null,
                            'status' => match ($whmcsStatus) {
                                'active' => 'active', 'suspended' => 'suspended', 'pending' => 'pending',
                                'terminated', 'completed' => 'terminated', default => 'cancelled', // Cancelled, Fraud
                            },
                            'currency' => $this->currencyOf((int) $row->userid, $user),
                            'recurring_amount' => $recurring ? $amount : 0,
                            'first_payment_amount' => $hasFirst ? round((float) $row->firstpaymentamount, 2) : $amount,
                            'activated_at' => $this->date($row->regdate),
                            'next_due_at' => $recurring ? $this->date($row->nextduedate) : null,
                            'server_id' => $servers[$row->server] ?? null,
                            'username' => Str::limit((string) $row->username, 190, '') ?: null,
                            // A VPS / server keeps its IP (WHMCS "Dedicated IP"), so its SSH details and control panel work.
                            'ip_address' => $hasIp && filter_var(trim((string) $row->dedicatedip), FILTER_VALIDATE_IP)
                                ? trim((string) $row->dedicatedip) : ($service->ip_address ?? null),
                            // Suspended for not paying: our own reason, so paying the renewal here lifts it.
                            'suspension_reason' => Provisioner::meansUnpaid((string) ($row->suspendreason ?? '')) ? Provisioner::OVERDUE_REASON
                                : (Str::limit((string) ($row->suspendreason ?? ''), 160, '') ?: null),
                            'order_id' => $orders[$row->orderid ?? 0] ?? $service->order_id,
                            'legacy_whmcs_service_id' => $row->id,
                        ]);
                        if ($hasPassword && filled($row->password)) {
                            $plain = $crypt?->decrypt((string) $row->password);
                            if ($plain !== null) {
                                $service->password = $plain;
                                $passwords['copied']++;
                            } else {
                                $passwords[$crypt ? 'unreadable' : 'no_key']++;
                            }
                        }
                        if ($isNew) {
                            $service->created_at = $this->date($row->regdate) ?? now();
                        }
                        $service->save();
                        $this->count('services', $isNew ? 'created' : 'updated');
                    });
                }
            });
            $this->tick('services', $done += $rows->count(), $total);
        });

        foreach ($unmapped as $label) {
            $this->note('warn', "Product {$label} is not mapped to a plan: map it under Product mapping (WHMCS import page), then run --only=services again.");
        }
        if ($passwords['no_key']) {
            $this->note('warn', "{$passwords['no_key']} service passwords were not copied: set WHMCS_CC_ENCRYPTION_HASH (from the WHMCS configuration.php) and run --only=services again.");
        }
        if ($passwords['unreadable']) {
            $this->note('warn', "{$passwords['unreadable']} service passwords could not be decrypted with WHMCS_CC_ENCRYPTION_HASH (wrong key, or stored another way): those clients reset the password in their control panel.");
        }
        if ($passwords['copied']) {
            $this->note('info', "{$passwords['copied']} service passwords copied (stored encrypted).");
        }
    }

    private function domains(int $chunk): void
    {
        $src = $this->source();
        $registrars = Registrar::pluck('id', 'module')->all();
        $moduleMap = config('whmcs.registrars', []);
        $hasFirst = $src->getSchemaBuilder()->hasColumn('tbldomains', 'firstpaymentamount');
        $hasOrder = $src->getSchemaBuilder()->hasColumn('tbldomains', 'orderid');
        $total = $this->changed($src->table('tbldomains'), 'tbldomains')->count();
        $done = 0;
        $unknown = [];

        $this->changed($src->table('tbldomains'), 'tbldomains')->orderBy('id')->chunkById($chunk, function (Collection $rows) use ($registrars, $moduleMap, $hasFirst, $hasOrder, $total, &$done, &$unknown) {
            DB::transaction(function () use ($rows, $registrars, $moduleMap, $hasFirst, $hasOrder, &$unknown) {
                $users = $this->usersFor($rows->pluck('userid'));
                $orders = $hasOrder ? $this->ordersFor($rows->pluck('orderid')) : [];
                $existing = Domain::whereIn('legacy_whmcs_domain_id', $rows->pluck('id'))->get()->keyBy('legacy_whmcs_domain_id');

                foreach ($rows as $row) {
                    $this->attempt('domains', "Domain {$row->id}", function () use ($row, $users, $orders, $existing, $registrars, $moduleMap, $hasFirst, &$unknown) {
                        if (! isset($existing[$row->id]) && ! in_array(strtolower(trim((string) $row->status)), self::DOMAIN_STATUSES, true)) {
                            return $this->count('domains', 'left_out'); // cancelled, expired, transferred away, fraud, unpaid
                        }
                        $user = $users[$row->userid] ?? null;
                        $name = strtolower(trim((string) $row->domain));
                        if (! $user || ! str_contains($name, '.')) {
                            return $this->skip('domains', "Domain {$row->id} ({$name}): ".(! $user ? "client {$row->userid} was not imported." : 'not a domain name.'));
                        }
                        $whmcsModule = strtolower(trim((string) $row->registrar));
                        $module = $moduleMap[$whmcsModule] ?? null;
                        $registrarId = $module ? ($registrars[$module] ?? null) : null;
                        if ($whmcsModule !== '' && ! $registrarId) {
                            $unknown[$whmcsModule] = ($unknown[$whmcsModule] ?? 0) + 1;
                        }
                        $years = max(1, (int) $row->registrationperiod);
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
                            'currency' => $this->currencyOf((int) $row->userid, $user),
                            'recurring_amount' => round((float) $row->recurringamount / $years, 2), // per year here
                            'first_payment_amount' => $hasFirst ? round((float) $row->firstpaymentamount, 2) : round((float) $row->recurringamount, 2),
                            'auto_renew' => ! (bool) $row->donotrenew,
                            'registered_at' => $this->date($row->registrationdate),
                            'expires_at' => $this->date($row->expirydate) ?? $this->date($row->nextduedate),
                            // Domain mapping here knows the exact account; WHMCS only the registrar's name.
                            'registrar_id' => $domain->mapped_at ? $domain->registrar_id : ($registrarId ?? $domain->registrar_id),
                            'order_id' => $orders[$row->orderid ?? 0] ?? $domain->order_id,
                            'legacy_whmcs_domain_id' => $row->id,
                        ]);
                        $domain->save();
                        $this->count('domains', $isNew ? 'created' : 'updated');
                    });
                }
            });
            $this->tick('domains', $done += $rows->count(), $total);
        });

        foreach ($unknown as $module => $n) {
            $this->note('warn', "{$n} domains use the WHMCS registrar \"{$module}\", which matches no registrar account here: add it at /admin/registrars (or map it in WHMCS_REGISTRAR_MAP) and run --only=domains again.");
        }
    }

    private function invoices(int $chunk): void
    {
        $src = $this->source();
        $total = $this->changed($src->table('tblinvoices'), 'tblinvoices')->count();
        $done = 0;
        $hasUpgrades = $src->getSchemaBuilder()->hasTable('tblupgrades');

        $this->changed($src->table('tblinvoices'), 'tblinvoices')->orderBy('id')->chunkById($chunk, function (Collection $rows) use ($src, $hasUpgrades, $total, &$done) {
            $items = $src->table('tblinvoiceitems')->whereIn('invoiceid', $rows->pluck('id'))->orderBy('id')->get()->groupBy('invoiceid');
            $rel = fn (string $type) => $items->flatten(1)->filter(fn ($l) => strtolower((string) $l->type) === $type)->pluck('relid')->filter()->unique();
            // A renewal line covers the years set on the domain; an upgrade line names the upgrade, which names the service.
            $years = $src->table('tbldomains')->whereIn('id', $rel('domain')->merge($rel('domainregister'))->merge($rel('domaintransfer')))->pluck('registrationperiod', 'id');
            $upgrades = $hasUpgrades ? $src->table('tblupgrades')->whereIn('id', $rel('upgrade'))->whereIn('type', ['package', 'configoptions'])->pluck('relid', 'id') : collect();

            DB::transaction(function () use ($rows, $items, $years, $upgrades) {
                $users = $this->usersFor($rows->pluck('userid'));
                $existing = Invoice::whereIn('legacy_whmcs_invoice_id', $rows->pluck('id'))->get()->keyBy('legacy_whmcs_invoice_id');
                $relIds = $items->flatten(1)->pluck('relid')->merge($upgrades->values())->filter()->unique();
                $services = Service::whereIn('legacy_whmcs_service_id', $relIds)->get()->keyBy('legacy_whmcs_service_id');
                $domains = Domain::whereIn('legacy_whmcs_domain_id', $relIds)->get()->keyBy('legacy_whmcs_domain_id');
                $existingItems = InvoiceItem::whereIn('legacy_whmcs_item_id', $items->flatten(1)->pluck('id'))->get()->keyBy('legacy_whmcs_item_id');

                foreach ($rows as $row) {
                    $this->attempt('invoices', "Invoice {$row->id}", function () use ($row, $users, $existing, $items, $services, $domains, $existingItems, $years, $upgrades) {
                        $user = $users[$row->userid] ?? null;
                        if (! $user) {
                            return $this->skip('invoices', "Invoice {$row->id}: client {$row->userid} was not imported.");
                        }
                        $whmcsStatus = strtolower((string) $row->status);
                        $types = ($items[$row->id] ?? collect())->map(fn ($l) => strtolower((string) $l->type))->unique()->values()->all();
                        // An open "pay all" would ask for its invoices twice, an open "add funds" is no debt: the wallet page and
                        // Pay all do both here. They come over once they are paid.
                        if (in_array($types, [['invoice'], ['addfunds']], true) && ! in_array($whmcsStatus, ['paid', 'refunded', 'cancelled', 'draft'], true)) {
                            $whmcsStatus = 'cancelled';
                        }
                        if (! isset($existing[$row->id]) && in_array($whmcsStatus, ['draft', 'cancelled'], true)) {
                            return $this->count('invoices', 'left_out'); // owner: paid, unpaid and refunded invoices come over
                        }
                        $status = match ($whmcsStatus) {
                            'paid' => 'paid', 'cancelled', 'draft' => 'cancelled', 'refunded' => 'refunded',
                            default => 'unpaid', // Unpaid, Payment Pending, Collections
                        };
                        // Paid here (wallet / gateway) while WHMCS still shows it unpaid: a sync never un-pays it.
                        if ($status === 'unpaid' && ($existing[$row->id]->status ?? null) === 'paid') {
                            $this->note('warn', "Invoice {$row->id}: paid here but unpaid in WHMCS; kept as paid. Mark it paid in WHMCS too.");
                            $status = 'paid';
                        }
                        $invoice = $existing[$row->id] ?? new Invoice;
                        $isNew = ! $invoice->exists;
                        $invoice->forceFill($this->invoiceAttributes($row, $user, $status, $invoice) + ($types === ['invoice'] ? ['type' => 'mass_pay'] : []))->save();
                        $this->count('invoices', $isNew ? 'created' : 'updated');

                        foreach ($items[$row->id] ?? [] as $line) {
                            $type = strtolower((string) $line->type);
                            $service = str_contains($type, 'hosting') ? ($services[$line->relid] ?? null)
                                : ($type === 'upgrade' ? ($services[$upgrades[$line->relid] ?? 0] ?? null) : null);
                            if ($type === 'upgrade' && $service?->user_id !== $user->id) {
                                $service = null;
                            }
                            $domain = str_starts_with($type, 'domain') ? ($domains[$line->relid] ?? null) : null;
                            $kind = match (true) {
                                $service !== null && $service->status === 'pending' => 'new_service',
                                $service !== null && $type === 'hosting' && $service->isRecurring() => 'renew_service',
                                $domain !== null && in_array($type, ['domainregister', 'domaintransfer'], true) && $domain->status === 'pending' => 'new_domain', // not bought yet
                                $domain !== null && in_array($type, ['domain', 'domainregister', 'domaintransfer'], true) => 'renew_domain', // not its add-ons and fees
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
                                    'months' => $kind === 'renew_service' ? BillingCycle::tryFrom($service->cycle)?->months() : null,
                                    'action' => $kind === 'new_domain' ? ($type === 'domaintransfer' ? 'transfer' : 'register') : null,
                                    'years' => in_array($kind, ['renew_domain', 'new_domain'], true) ? max(1, (int) ($years[$line->relid] ?? 1)) : null,
                                ]),
                                'legacy_whmcs_item_id' => $line->id,
                            ])->save();
                        }
                        // Lines taken off the invoice in WHMCS (or moved by "Merge") must not be renewed or bought here.
                        if ($lines = ($items[$row->id] ?? collect())->pluck('id')->all()) {
                            InvoiceItem::where('invoice_id', $invoice->id)->whereNotNull('legacy_whmcs_item_id')->whereNotIn('legacy_whmcs_item_id', $lines)->delete();
                        }
                    });
                }
            });
            $this->tick('invoices', $done += $rows->count(), $total);
        });
        $this->cancelInvoicesGoneInWhmcs();
    }

    /** An unpaid invoice that was merged into another or deleted in WHMCS is no longer owed: without this it would be asked twice. */
    private function cancelInvoicesGoneInWhmcs(): void
    {
        Invoice::whereNotNull('legacy_whmcs_invoice_id')->where('status', 'unpaid')->whereDoesntHave('payments', fn ($q) => $q->where('status', 'captured')->where('gateway', '!=', 'whmcs'))
            ->select(['id', 'legacy_whmcs_invoice_id'])->chunkById(500, function (Collection $ours) {
                $there = $this->source()->table('tblinvoices')->whereIn('id', $ours->pluck('legacy_whmcs_invoice_id'))->pluck('id')->flip();
                foreach ($ours->reject(fn ($i) => $there->has($i->legacy_whmcs_invoice_id)) as $gone) {
                    $gone->forceFill(['status' => 'cancelled'])->save();
                    $this->note('info', "Invoice {$gone->legacy_whmcs_invoice_id}: no longer in WHMCS (merged or deleted there), cancelled here.");
                }
            });
    }

    /**
     * WHMCS orders (tblorders), every status, so the Orders page shows the full history. The order's invoice, services and
     * domains are linked to it. Imported orders never send a new-order alert or a "not active yet" reminder.
     */
    private function orders(int $chunk): void
    {
        $src = $this->source();
        $schema = $src->getSchemaBuilder();
        if (! $schema->hasTable('tblorders')) {
            $this->note('info', 'WHMCS has no tblorders table: no orders imported.');

            return;
        }
        $hostingOrder = $schema->hasColumn('tblhosting', 'orderid');
        $domainOrder = $schema->hasColumn('tbldomains', 'orderid');
        $total = $this->changed($src->table('tblorders'), 'tblorders')->count();
        $done = 0;

        $this->changed($src->table('tblorders'), 'tblorders')->orderBy('id')->chunkById($chunk, function (Collection $rows) use ($src, $hostingOrder, $domainOrder, $total, &$done) {
            $ids = $rows->pluck('id');
            $hosting = $hostingOrder ? $src->table('tblhosting')->whereIn('orderid', $ids)->get(['id', 'orderid'])->groupBy('orderid') : collect();
            $domainRows = $domainOrder ? $src->table('tbldomains')->whereIn('orderid', $ids)->get(['id', 'orderid'])->groupBy('orderid') : collect();

            DB::transaction(function () use ($rows, $ids, $hosting, $domainRows) {
                $users = $this->usersFor($rows->pluck('userid'));
                $existing = Order::whereIn('legacy_whmcs_order_id', $ids)->get()->keyBy('legacy_whmcs_order_id');
                $invoices = Invoice::whereIn('legacy_whmcs_invoice_id', $rows->pluck('invoiceid')->filter())->get()->keyBy('legacy_whmcs_invoice_id');

                foreach ($rows as $row) {
                    $this->attempt('orders', "Order {$row->id}", function () use ($row, $users, $existing, $invoices, $hosting, $domainRows) {
                        $user = $users[$row->userid] ?? null;
                        if (! $user) {
                            return $this->skip('orders', "Order {$row->id}: client {$row->userid} was not imported.");
                        }
                        $invoice = $invoices[$row->invoiceid] ?? null;
                        $status = match (strtolower(trim((string) $row->status))) {
                            'active' => 'active', 'fraud' => 'fraud', 'cancelled' => 'cancelled',
                            default => $invoice?->status === 'paid' ? 'paid' : 'pending', // Pending (+ custom statuses)
                        };
                        $order = $existing[$row->id] ?? new Order;
                        $isNew = ! $order->exists;
                        $number = $order->number ?? (trim((string) ($row->ordernum ?? '')) ?: (string) $row->id);
                        if ($isNew && Order::where('number', $number)->exists()) {
                            $number = "WHMCS-{$number}";
                        }
                        $ip = trim((string) ($row->ipaddress ?? ''));
                        $order->forceFill([
                            'user_id' => $user->id,
                            'number' => $number,
                            'currency' => $invoice?->currency ?? $this->currencyOf((int) $row->userid, $user),
                            'status' => $status,
                            'total' => round((float) $row->amount, 2),
                            'ip_address' => filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null,
                            // Handled in WHMCS: never announced or reminded here.
                            'alerted_at' => $order->alerted_at ?? now(),
                            'paid_alerted_at' => $order->paid_alerted_at ?? now(),
                            'legacy_whmcs_order_id' => $row->id,
                        ]);
                        if ($isNew) {
                            $order->created_at = $this->date($row->date) ?? now();
                        }
                        $order->save();

                        if ($invoice && ! $invoice->order_id) {
                            Invoice::whereKey($invoice->id)->update(['order_id' => $order->id]);
                        }
                        if ($serviceIds = ($hosting[$row->id] ?? collect())->pluck('id')->all()) {
                            Service::whereIn('legacy_whmcs_service_id', $serviceIds)->whereNull('order_id')->update(['order_id' => $order->id]);
                        }
                        if ($domainIds = ($domainRows[$row->id] ?? collect())->pluck('id')->all()) {
                            Domain::whereIn('legacy_whmcs_domain_id', $domainIds)->whereNull('order_id')->update(['order_id' => $order->id]);
                        }
                        $this->count('orders', $isNew ? 'created' : 'updated');
                        if ($isNew) {
                            $this->fresh('orders', $row->date, ['number' => $order->number, 'name' => $user->name, 'email' => $user->email,
                                'total' => (float) $order->total, 'currency' => $order->currency, 'status' => $status, 'paid' => $invoice?->status === 'paid',
                                'items' => $invoice ? $invoice->items()->orderBy('id')->limit(4)->pluck('description')->all() : [], 'order_id' => $order->id]);
                        }
                    });
                }
            });
            $this->tick('orders', $done += $rows->count(), $total);
        });
    }

    /** WHMCS order id => order id here, for linking services and domains. */
    private function ordersFor(Collection $legacyIds): array
    {
        $ids = $legacyIds->filter()->unique()->values();

        return $ids->isEmpty() ? [] : Order::whereIn('legacy_whmcs_order_id', $ids)->pluck('id', 'legacy_whmcs_order_id')->all();
    }

    private function payments(int $chunk): void
    {
        $src = $this->source();
        $query = $this->changed($src->table('tblaccounts')->where('invoiceid', '>', 0)->where('amountin', '>', 0), 'tblaccounts');
        $total = (clone $query)->count();
        $done = 0;

        $query->orderBy('id')->chunkById($chunk, function (Collection $rows) use ($total, &$done) {
            DB::transaction(function () use ($rows) {
                $invoices = Invoice::whereIn('legacy_whmcs_invoice_id', $rows->pluck('invoiceid'))->get()->keyBy('legacy_whmcs_invoice_id');
                $existing = Payment::whereIn('gateway_payment_id', $rows->map(fn ($r) => "whmcs-{$r->id}"))->pluck('gateway_payment_id')->flip();

                foreach ($rows as $row) {
                    $this->attempt('payments', "Payment {$row->id}", function () use ($row, $invoices, $existing) {
                        $invoice = $invoices[$row->invoiceid] ?? null;
                        if (! $invoice) {
                            return $this->count('payments', 'left_out'); // its invoice was left out (cancelled, draft)
                        }
                        if (isset($existing["whmcs-{$row->id}"])) {
                            return $this->count('payments', 'updated'); // already here, nothing to change
                        }
                        $payment = new Payment([
                            'invoice_id' => $invoice->id, 'gateway' => 'whmcs', 'gateway_payment_id' => "whmcs-{$row->id}",
                            'currency' => $invoice->currency, 'amount' => round((float) $row->amountin, 2), 'status' => 'captured',
                            'payload' => ['whmcs_gateway' => $row->gateway, 'transaction_id' => $row->transid],
                        ]);
                        $payment->created_at = $this->date($row->date) ?? now();
                        $payment->save();
                        $this->count('payments', 'created');
                    });
                }
            });
            $this->tick('payments', $done += $rows->count(), $total);
        });
        $this->partPaymentsGivenBack();
    }

    /** A part payment that WHMCS gave back is owed again: on an open invoice only what WHMCS kept counts. */
    private function partPaymentsGivenBack(): void
    {
        if (! $this->source()->getSchemaBuilder()->hasColumn('tblaccounts', 'amountout')) {
            return;
        }
        Invoice::whereNotNull('legacy_whmcs_invoice_id')->where('status', 'unpaid')->whereHas('payments', fn ($q) => $q->where('gateway', 'whmcs'))
            ->select(['id', 'legacy_whmcs_invoice_id'])->chunkById(500, function (Collection $open) {
                $lines = $this->source()->table('tblaccounts')->whereIn('invoiceid', $open->pluck('legacy_whmcs_invoice_id'))->orderByDesc('id')
                    ->get(['id', 'invoiceid', 'amountin', 'amountout'])->groupBy('invoiceid');
                foreach ($lines as $rows) {
                    $back = round((float) $rows->sum('amountout'), 2);
                    if ($back <= 0) {
                        continue;
                    }
                    foreach ($rows->where('amountin', '>', 0) as $row) {
                        $in = round((float) $row->amountin, 2);
                        $taken = min($in, $back);
                        $back = round($back - $taken, 2);
                        Payment::where('gateway_payment_id', "whmcs-{$row->id}")->update($taken >= $in
                            ? ['amount' => $in, 'status' => 'refunded'] : ['amount' => round($in - $taken, 2), 'status' => 'captured']);
                    }
                }
            });
    }

    private function tickets(int $chunk): void
    {
        $src = $this->source();
        $departments = $src->getSchemaBuilder()->hasTable('tblticketdepartments')
            ? $src->table('tblticketdepartments')->pluck('name', 'id')->map(fn ($name) => $this->department((string) $name))->all()
            : [];
        $query = $this->changed($src->table('tbltickets'), 'tbltickets');
        if ($src->getSchemaBuilder()->hasColumn('tbltickets', 'merged_ticket_id')) {
            $query->where('merged_ticket_id', 0);
        }
        $total = (clone $query)->count();
        $done = 0;

        $query->orderBy('id')->chunkById($chunk, function (Collection $rows) use ($src, $departments, $total, &$done) {
            $replies = $src->table('tblticketreplies')->whereIn('tid', $rows->pluck('id'))->orderBy('id')->get()->groupBy('tid');

            DB::transaction(function () use ($rows, $replies, $departments) {
                $users = $this->usersFor($rows->pluck('userid'));
                // Guest tickets (no WHMCS client): a client here with the same email gets it, else it stays a guest ticket.
                $guestEmails = $rows->filter(fn ($r) => ! isset($users[$r->userid]))->map(fn ($r) => strtolower(trim((string) ($r->email ?? ''))))->filter()->unique()->values();
                $byEmail = $guestEmails->isEmpty() ? collect() : User::whereIn(DB::raw('lower(email)'), $guestEmails->all())->get()->keyBy(fn (User $u) => strtolower($u->email));
                $existing = Ticket::whereIn('legacy_whmcs_ticket_id', $rows->pluck('id'))->get()->keyBy('legacy_whmcs_ticket_id');
                $serviceRefs = $rows->pluck('service')->filter(fn ($s) => preg_match('/^S\d+$/', (string) $s))->map(fn ($s) => (int) substr($s, 1));
                $services = Service::whereIn('legacy_whmcs_service_id', $serviceRefs)->pluck('id', 'legacy_whmcs_service_id');
                $knownReplies = TicketMessage::whereIn('legacy_whmcs_reply_id', $replies->flatten(1)->pluck('id'))->pluck('legacy_whmcs_reply_id')->flip();

                foreach ($rows as $row) {
                    $this->attempt('tickets', "Ticket {$row->tid}", fn () => $this->ticket($row, $users, $existing, $services, $replies, $knownReplies, $departments, $byEmail));
                }
            });
            $this->tick('tickets', $done += $rows->count(), $total);
        });
    }

    private function ticket(object $row, Collection $users, Collection $existing, Collection $services, Collection $replies, Collection $knownReplies, array $departments, Collection $byEmail): void
    {
        $guestEmail = strtolower(trim((string) ($row->email ?? '')));
        $user = $users[$row->userid] ?? ($guestEmail !== '' ? ($byEmail[$guestEmail] ?? null) : null);
        $guestName = $this->text($row->name ?? '') ?: ($guestEmail ?: 'Guest');
        $senderName = $user?->name ?? $guestName;
        $senderEmail = $user?->email ?? $guestEmail;
        $ticket = $existing[$row->id] ?? new Ticket;
        $isNew = ! $ticket->exists;
        $number = Str::limit(preg_replace('/[^A-Za-z0-9-]/', '', (string) $row->tid), 16, '') ?: "W{$row->id}";
        if ($isNew && Ticket::where('number', $number)->exists()) {
            $number = Str::limit("W{$row->id}", 16, '');
        }
        $ticket->forceFill([
            'user_id' => $user?->id,
            'guest_name' => $user ? null : Str::limit($guestName, 120, ''),
            'guest_email' => $user ? null : (Str::limit($guestEmail, 190, '') ?: null),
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
            $this->message($ticket, $user, false, $senderName, (string) $row->message, $row->date, null);
            $this->fresh('tickets', $row->date, ['number' => $ticket->number, 'subject' => $ticket->subject, 'name' => $senderName, 'email' => $senderEmail,
                'department' => $ticket->departmentName(), 'priority' => $ticket->priority, 'ticket_id' => $ticket->id]);
        }
        foreach ($replies[$row->id] ?? [] as $reply) {
            if (isset($knownReplies[$reply->id])) {
                continue;
            }
            $staff = trim((string) $reply->admin) !== '';
            $this->message($ticket, $staff ? null : $user, $staff, $staff ? $reply->admin : ($reply->name ?: $senderName), (string) $reply->message, $reply->date, $reply->id);
            if (! $staff && ! $isNew) {
                $this->fresh('replies', $reply->date, ['number' => $ticket->number, 'subject' => $ticket->subject, 'name' => $senderName, 'email' => $senderEmail, 'ticket_id' => $ticket->id]);
            }
        }
        $this->count('tickets', $isNew ? 'created' : 'updated');
    }

    // ---------------------------------------------------------------- helpers

    /** Remembers a row that is new in WHMCS for the sync alert; only during live sync and only if it is from the last 2 days (a first catch-up pass stays quiet). */
    private function fresh(string $kind, mixed $date, array $data): void
    {
        $at = $this->date($date);
        if ($this->alerting && $at && $at->gte(now()->subDays(2))) {
            $this->fresh[$kind][] = $data + ['at' => $at?->toDateTimeString()];
        }
    }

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
        if (in_array($status, ['paid', 'refunded'], true) || $invoice->number) { // a refunded invoice was paid: keeps its number
            $number = $invoice->number ?? (trim((string) $row->invoicenum) ?: (string) $row->id);
            if (! $invoice->number && Invoice::where('number', $number)->exists()) {
                $number = "WHMCS-{$number}";
            }
        }

        return [
            'user_id' => $user->id,
            'number' => $number,
            'status' => $status,
            'currency' => $this->currencyOf((int) $row->userid, $user),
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
            'paid_at' => in_array($status, ['paid', 'refunded'], true) ? ($invoice->paid_at ?? $this->date($row->datepaid) ?? $this->date($row->date)) : null,
            'legacy_whmcs_invoice_id' => $row->id,
            'created_at' => $invoice->created_at ?? $this->date($row->date) ?? now(),
        ];
    }

    private function message(Ticket $ticket, ?User $author, bool $staff, string $name, string $body, ?string $date, ?int $legacyId): void
    {
        $message = new TicketMessage([
            'ticket_id' => $ticket->id, 'user_id' => $author?->id, 'is_staff' => $staff,
            'author_name' => Str::limit($this->text($name), 120, '') ?: 'Support',
            'body' => trim(html_entity_decode(strip_tags(str_ireplace(['<br>', '<br/>', '<br />', '</p>'], "\n", $body)))) ?: '(empty message)',
        ]);
        $message->forceFill(['legacy_whmcs_reply_id' => $legacyId, 'created_at' => $this->date($date) ?? now()])->save();
    }

    /** @return Collection<int, User> keyed by WHMCS client id */
    /**
     * Live sync reads only what changed in WHMCS since $this->since (already a safe margin back): new rows (WHMCS id above
     * the highest one here), rows with a newer updated_at, newly paid invoices, every unpaid invoice (here or there), new
     * payments and ticket replies. Tables without updated_at fall back to new rows (services: all, only ~10k rows).
     */
    private function changed(\Illuminate\Database\Query\Builder $query, string $table): \Illuminate\Database\Query\Builder
    {
        if (! $this->since) {
            return $query;
        }
        $since = $this->since->format('Y-m-d H:i:s');
        $schema = $this->source()->getSchemaBuilder();
        $has = fn (string $column) => $schema->hasColumn($table, $column);
        $max = fn (string $model, string $column) => (int) $model::max($column);

        return match ($table) {
            'tblclients' => $query->where(fn ($w) => $w->where('id', '>', $max(User::class, 'legacy_whmcs_client_id'))
                ->when($has('updated_at'), fn ($x) => $x->orWhere('updated_at', '>=', $since))),
            'tblhosting' => $has('updated_at')
                ? $query->where(fn ($w) => $w->where('id', '>', $max(Service::class, 'legacy_whmcs_service_id'))->orWhere('updated_at', '>=', $since)
                    ->orWhereIn('id', $this->missingLive('tblhosting', 'domainstatus', self::SERVICE_STATUSES, Service::class, 'legacy_whmcs_service_id')))
                : $query,
            'tbldomains' => $query->where(fn ($w) => $w->where('id', '>', $max(Domain::class, 'legacy_whmcs_domain_id'))
                ->when($has('updated_at'), fn ($x) => $x->orWhere('updated_at', '>=', $since))
                ->orWhereIn('id', $this->missingLive('tbldomains', 'status', self::DOMAIN_STATUSES, Domain::class, 'legacy_whmcs_domain_id'))),
            'tblinvoices' => $query->where(fn ($w) => $w->where('id', '>', $max(Invoice::class, 'legacy_whmcs_invoice_id'))
                ->when($has('updated_at'), fn ($x) => $x->orWhere('updated_at', '>=', $since))
                ->when($has('datepaid'), fn ($x) => $x->orWhere('datepaid', '>=', $since))
                ->orWhereRaw('LOWER(status) = ?', ['unpaid'])
                ->orWhereIn('id', Invoice::whereNotNull('legacy_whmcs_invoice_id')->where('status', 'unpaid')->pluck('legacy_whmcs_invoice_id')->all() ?: [0])),
            'tblaccounts' => $query->where('date', '>=', $since),
            // New orders, orders placed since, and recent orders still pending here (WHMCS may have accepted or cancelled them).
            'tblorders' => $query->where(fn ($w) => $w->where('id', '>', $max(Order::class, 'legacy_whmcs_order_id'))
                ->orWhere('date', '>=', $since)
                ->orWhereIn('id', Order::whereNotNull('legacy_whmcs_order_id')->whereIn('status', Order::FILTERS['pending'])
                    ->where('created_at', '>=', now()->subDays(90))->pluck('legacy_whmcs_order_id')->all() ?: [0])),
            'tbltickets' => $query->where(fn ($w) => $w->where('id', '>', $max(Ticket::class, 'legacy_whmcs_ticket_id'))
                ->when($has('date'), fn ($x) => $x->orWhere('date', '>=', $since))
                ->when($has('lastreply'), fn ($x) => $x->orWhere('lastreply', '>=', $since))),
            default => $query,
        };
    }

    /**
     * Ids of rows that are live in WHMCS but not here: a domain or service that was left out (Pending, Cancelled...) and
     * later made Active by staff in WHMCS keeps an old id, and WHMCS often changes the status without touching updated_at,
     * so the id / updated_at filters alone never read it again. Read these on every pass until they are here.
     *
     * @param  array<int, string>  $statuses
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     * @return array<int, int>
     */
    private function missingLive(string $table, string $column, array $statuses, string $model, string $legacyColumn): array
    {
        $live = $this->source()->table($table)
            ->whereRaw('LOWER('.$column.') IN ('.implode(',', array_fill(0, count($statuses), '?')).')', $statuses)
            ->pluck('id');
        $here = $model::whereNotNull($legacyColumn)->pluck($legacyColumn)->flip();

        return $live->reject(fn ($id) => isset($here[$id]))->values()->all() ?: [0];
    }

    private function usersFor(Collection $legacyIds): Collection
    {
        $ids = $legacyIds->filter()->unique();
        $users = User::whereIn('legacy_whmcs_client_id', $ids)->get()->keyBy('legacy_whmcs_client_id');
        // WHMCS clients merged into another account because they share its email (whmcs_client_aliases).
        $missing = $ids->reject(fn ($id) => isset($users[$id]))->values();
        if ($missing->isNotEmpty()) {
            $aliases = DB::table('whmcs_client_aliases')->whereIn('legacy_whmcs_client_id', $missing)->pluck('user_id', 'legacy_whmcs_client_id');
            $owners = User::whereIn('id', $aliases->unique())->get()->keyBy('id');
            foreach ($aliases as $legacy => $userId) {
                if (isset($owners[$userId])) {
                    $users[$legacy] = $owners[$userId];
                }
            }
        }

        return $users;
    }

    /** The currency a WHMCS client is billed in; one merged into another account keeps its own. */
    private function currencyOf(int $clientId, User $user): string
    {
        $own = $user->currency ?? $this->tax->currencyFor($user->country ?: 'IN');
        if ((int) $user->legacy_whmcs_client_id === $clientId) {
            return $own;
        }
        if (! array_key_exists($clientId, $this->mergedCurrency)) {
            $this->mergedCurrency[$clientId] = $this->currencies[(int) $this->source()->table('tblclients')->where('id', $clientId)->value('currency')] ?? null;
        }

        return $this->mergedCurrency[$clientId] ?? $own;
    }

    /** WHMCS stores text with HTML entities ("Shah &amp; Sons"). */
    private function text(mixed $value): string
    {
        return trim(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5));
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

    /**
     * Runs one source row in a savepoint: if it throws, only that row is rolled back; it is counted under "errors"
     * with the reason in the log, and the import goes on with the next row.
     */
    private function attempt(string $step, string $label, callable $row): void
    {
        try {
            DB::transaction(fn () => $row());
        } catch (Throwable $e) {
            $this->count($step, 'errors');
            $this->note('error', "{$label}: ".Str::limit(preg_replace('/\s*\((?:Connection|SQL): .*$/s', '', $e->getMessage()), 300));
        }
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
        $this->run && \App\Support\WhmcsSync::seen($this->run);
        if ($this->progress) {
            ($this->progress)($step, $done, $total);
        }
    }
}
