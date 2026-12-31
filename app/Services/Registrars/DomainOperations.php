<?php

namespace App\Services\Registrars;

use App\Mail\DomainPurchased;
use App\Models\Domain;
use App\Models\DomainTld;
use App\Models\Registrar;
use App\Services\Brand\BrandService;
use App\Services\Notify\DomainTeamAlerts;
use App\Support\Audit;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Domain lifecycle against the registrar chosen for each domain: the one it is already on, else the registrar picked for
 * its extension (Registrars > How each extension is bought, domain_tlds.registrar_id), else an active registrar whose TLD
 * list includes it, else the default registrar. Every method returns [bool ok, ?string message for the client].
 *
 * Policy (config/registrars.php):
 *  - Buying is MANUAL by default. A paid register / transfer / renew is not sent to a registrar API: the domain is
 *    flagged (pending_action + pending_years) and staff complete it at the registrar, then press "Mark active" /
 *    "Mark renewed" in /admin/domains (markActive() / markRenewed()).
 *  - Exception (owner rule 3): a TLD with domain_tlds.auto_purchase on is registered / renewed straight away through
 *    the registrar API (registration with our default nameservers). Transfers always stay manual. If the API call
 *    fails the domain falls back to the manual flow above (pending_action kept, staff task + sync_error, domain team
 *    alerted), so a paid order is never lost.
 *  - Nameservers, lock, DNS records, EPP code and the daily sync go through the registrar API automatically.
 *  - A manual module (BigRock) has no API: those changes are saved locally (our DB is the source of truth) and a staff
 *    task is raised on the domain (manual_task), listed at the top of /admin/domains with a "Done" button.
 *  - With no active registrar at all, actions are saved locally and handled by staff, as before.
 */
class DomainOperations
{
    public const PENDING_MESSAGES = [
        'register' => 'Payment received. Our domain team is registering it; usually within a few hours.',
        'transfer' => 'Payment received. Our domain team is starting the transfer; usually within a few hours, then the registry takes 5 to 7 days.',
        'renew' => 'Renewal paid. Our domain team is renewing it at the registry; the new expiry date shows here once done, usually within a few hours.',
    ];

    public function driver(Registrar $registrar): RegistrarDriver
    {
        $class = Registrar::modules()[$registrar->module]['class'] ?? null;
        if ($registrar->isManual() || ! $class || ! is_subclass_of($class, RegistrarDriver::class)) {
            throw new RegistrarException("Registrar module {$registrar->module} has no API driver.");
        }

        return new $class($registrar);
    }

    public function registrarFor(Domain $domain): ?Registrar
    {
        if ($domain->registrar_id) {
            return $domain->registrar?->is_active ? $domain->registrar : null;
        }
        $active = Registrar::where('is_active', true)->get();
        $picked = DomainTld::where('tld', $domain->tld ?: $domain->parts()[1])->value('registrar_id');
        if ($picked && ($registrar = $active->firstWhere('id', $picked))) {
            return $registrar;
        }

        return $active->first(fn (Registrar $r) => in_array($domain->tld, (array) $r->tlds, true))
            ?? $active->firstWhere('is_default', true);
    }

    /**
     * Owner rule 4: clients keep our default nameservers unless an admin allows changes (site setting
     * clients_can_change_nameservers at /{admin}/dns/providers, fallback config registrars.clients_can_change_nameservers).
     */
    public static function clientsCanChangeNameservers(): bool
    {
        $saved = app(BrandService::class)->saved()['clients_can_change_nameservers'] ?? null;

        return $saved !== null ? filter_var($saved, FILTER_VALIDATE_BOOLEAN) : (bool) config('registrars.clients_can_change_nameservers', false);
    }

    /**
     * Mapped (owner 2026-12-15): staff linked the domain to its registrar account at /{admin}/domains/mapping and the
     * registrar confirmed it. Still true only while that registrar is active with an API.
     */
    public function isMapped(Domain $domain): bool
    {
        return $domain->mapped_at !== null && $domain->registrar_id !== null && $this->hasApi($domain);
    }

    /** Clients change nameservers themselves when the admin allows it for everyone, or on a mapped, active domain. */
    public function clientCanChangeNameservers(Domain $domain): bool
    {
        return self::clientsCanChangeNameservers() || ($domain->status === 'active' && $this->isMapped($domain));
    }

    /** True when changes to this domain reach a registrar API (an active registrar that is not a manual module). */
    public function hasApi(Domain $domain): bool
    {
        $registrar = $this->registrarFor($domain);

        return $registrar !== null && ! $registrar->isManual();
    }

    /**
     * Called once a new domain order is paid: queues the domain for staff, or registers it through the API when its
     * TLD has auto-purchase on (transfers always wait for staff).
     */
    public function activate(Domain $domain, string $action, int $years): array
    {
        $action = $action === 'transfer' ? 'transfer' : 'register';
        if ($domain->status === 'active') {
            return [true, null];
        }
        $domain->forceFill([
            'status' => 'pending',
            'pending_action' => $domain->pending_action ?? $action,
            'pending_years' => $domain->pending_years ?? max(1, $years),
            'pending_since' => $domain->pending_since ?? now(),
        ])->save();
        Audit::log("domain.awaiting_{$action}", $domain, ['years' => $domain->pending_years]);

        // Never before staff accepted the order (owner 2026-12-30); Accept calls this again and then buys it.
        if ($domain->pending_action === 'register' && ! \App\Services\Orders\OrderGate::reason($domain) && ($registrar = $this->autoPurchaseRegistrar($domain, false))) {
            return $this->autoRegister($domain, $registrar);
        }

        return [true, self::PENDING_MESSAGES[$action]];
    }

    /** Called once a renewal is paid: queues the renewal for staff, or renews through the API (TLD auto-purchase on). */
    public function renew(Domain $domain, int $years): array
    {
        if ($domain->pending_action !== 'renew') {
            $domain->forceFill(['pending_action' => 'renew', 'pending_years' => max(1, $years), 'pending_since' => now()])->save();
        }
        Audit::log('domain.awaiting_renewal', $domain, ['years' => $domain->pending_years]);

        if ($registrar = $this->autoPurchaseRegistrar($domain, true)) {
            return \App\Services\Orders\OrderGate::allow(fn () => $this->autoRenew($domain, $registrar)); // the renewal is paid
        }

        return [true, self::PENDING_MESSAGES['renew']];
    }

    /** True when the domain's TLD has the auto-purchase switch on (/admin/pricing, Domain extensions). */
    public function autoPurchaseOn(Domain $domain): bool
    {
        return (bool) DomainTld::where('tld', $domain->tld ?: $domain->parts()[1])->value('auto_purchase');
    }

    /**
     * The API registrar an automatic purchase goes to, or null for the manual flow. A renewal only goes to the registrar
     * the domain is already on (registrar_id), never to a guess.
     */
    private function autoPurchaseRegistrar(Domain $domain, bool $renewal): ?Registrar
    {
        if (! $this->autoPurchaseOn($domain) || ($renewal && ! $domain->registrar_id)) {
            return null;
        }
        $registrar = $this->registrarFor($domain);
        if (! $registrar || $registrar->isManual()) {
            return null;
        }

        return $registrar;
    }

    /**
     * Staff pressed "Register / Renew now through the API" on a paid domain that waits for them (admin domain page).
     * Same path as auto-purchase, but works whatever the extension's switch says. Transfers stay manual.
     *
     * @return array{0: bool, 1: string}
     */
    public function purchaseNow(Domain $domain): array
    {
        if ($domain->status !== 'active' && ($blocked = \App\Services\Orders\OrderGate::reason($domain))) {
            return [false, $blocked];
        }
        $registrar = $this->apiRegistrarFor($domain);
        if (! $registrar || ! in_array($domain->pending_action, ['register', 'renew'], true)) {
            return [false, 'There is no paid registration or renewal here that a registrar API can place.'];
        }
        $domain->pending_action === 'renew'
            ? $this->autoRenew($domain, $registrar, alert: false)
            : $this->autoRegister($domain, $registrar, alert: false);
        $domain->refresh();

        return $domain->pending_action === null
            ? [true, ($domain->status === 'active' ? 'Done at '.$registrar->label().'. ' : '').'Expires '.$domain->expires_at?->format('j M Y').'.']
            : [false, blank($domain->sync_error) ? 'It is being placed at the registrar right now. Look again in a minute.' : 'The registrar refused: '.preg_replace('/^\S+ \S+ auto \w+: /', '', (string) $domain->sync_error)];
    }

    /** The API registrar a paid domain can be placed at from the admin (null = no API: staff do it by hand). */
    public function apiRegistrarFor(Domain $domain): ?Registrar
    {
        $registrar = $this->registrarFor($domain);

        return $registrar && ! $registrar->isManual() ? $registrar : null;
    }

    /**
     * One purchase at a time per domain: Accept, "Renew now" and the queue may ask at the same moment, and the registrar
     * would charge each order. Whoever waited looks again: done or refused meanwhile = not ordered a second time.
     *
     * @param  Closure(): array  $buy
     */
    private function buyOnce(Domain $domain, string $action, Closure $buy): array
    {
        $before = [$domain->pending_action, $domain->sync_error];
        try {
            return Cache::lock('buy-domain:'.$domain->id, 180)->block(45, function () use ($domain, $action, $buy, $before) {
                $domain->refresh();

                return [$domain->pending_action, $domain->sync_error] === $before ? $buy()
                    : [true, $domain->pending_action === null ? null : self::PENDING_MESSAGES[$action]];
            });
        } catch (LockTimeoutException) {
            return [true, self::PENDING_MESSAGES[$action]];
        }
    }

    private function autoRegister(Domain $domain, Registrar $registrar, bool $alert = true): array
    {
        return $this->buyOnce($domain, 'register', fn () => $this->registerNow($domain, $registrar, $alert));
    }

    private function registerNow(Domain $domain, Registrar $registrar, bool $alert): array
    {
        $years = max(1, (int) ($domain->pending_years ?: 1));
        $nameservers = $domain->expectedNameservers();
        $nsError = null;
        try {
            if (! $domain->user) {
                throw new RegistrarException('The domain has no client account to use as the registrant contact.');
            }
            $this->driver($registrar)->register($domain, $years, $nameservers, $domain->user);
            if ($registrar->module === 'cloudflare') { // always its own nameservers: keep the real ones, not ours
                $nameservers = rescue(fn () => $this->driver($registrar)->info($domain)['nameservers'] ?? null, null, false);
            }
        } catch (NameserversNotSet $e) {
            $nsError = $e->getMessage(); // bought: only the nameservers are left to do
        } catch (Throwable $e) {
            return $this->autoPurchaseFailed($domain, $registrar, 'registration', $e, $alert);
        }

        $domain->forceFill([
            'status' => 'active',
            'registrar_id' => $registrar->id,
            'registered_at' => $domain->registered_at ?? now(),
            'expires_at' => now()->addYears($years)->startOfDay(),
            'nameservers' => $nsError === null ? $nameservers : null,
            'pending_action' => null,
            'pending_years' => null,
            'pending_since' => null,
            'sync_error' => null,
        ])->save();
        if ($nsError !== null) {
            $this->raiseManualTask($domain, 'Registered at '.$registrar->label().', but the nameservers were not accepted: set '.implode(', ', $nameservers));
        }
        $this->purchaseMail($domain, 'register', $years);
        Audit::log('domain.auto_purchased', $domain, array_filter(['nameserver_error' => $nsError]) + ['registrar' => $registrar->module, 'years' => $years, 'nameservers' => $nameservers]);

        return [true, 'Your domain is registered and active.'];
    }

    private function autoRenew(Domain $domain, Registrar $registrar, bool $alert = true): array
    {
        return $this->buyOnce($domain, 'renew', fn () => $this->renewNow($domain, $registrar, $alert));
    }

    private function renewNow(Domain $domain, Registrar $registrar, bool $alert): array
    {
        $years = max(1, (int) ($domain->pending_years ?: 1));
        try {
            $this->driver($registrar)->renew($domain, $years);
        } catch (Throwable $e) {
            return $this->autoPurchaseFailed($domain, $registrar, 'renewal', $e, $alert);
        }

        $from = $domain->expires_at;
        $new = ($from ?? now())->copy()->addYears($years);
        $domain->forceFill([
            'status' => in_array($domain->status, ['expired', 'pending'], true) ? 'active' : $domain->status,
            'expires_at' => $new,
            'pending_action' => null,
            'pending_years' => null,
            'pending_since' => null,
            'sync_error' => null,
        ])->save();
        Audit::log('domain.auto_renewed', $domain, [
            'registrar' => $registrar->module, 'years' => $years, 'from' => $from?->toDateString(), 'expires_at' => $new->toDateString(),
        ]);

        return [true, 'Renewal done. The new expiry date is '.$new->format('j M Y').'.'];
    }

    /** API refused: keep the paid order in the manual flow and tell the domain team. */
    private function autoPurchaseFailed(Domain $domain, Registrar $registrar, string $what, Throwable $e, bool $alert = true): array
    {
        $error = mb_substr($e->getMessage(), 0, 500);
        $domain->forceFill(['sync_error' => now('Asia/Kolkata')->format('Y-m-d H:i')." auto {$what}: {$error}"])->save();
        $this->raiseManualTask($domain, "Automatic {$what} at {$registrar->label()} failed: complete it by hand");
        Audit::log('domain.auto_purchase_failed', $domain, ['action' => $what, 'registrar' => $registrar->module, 'error' => $error]);
        report($e);
        $alert && app(DomainTeamAlerts::class)->autoPurchaseFailed($domain, $what, $error);

        return [true, self::PENDING_MESSAGES[$what === 'renewal' ? 'renew' : 'register']];
    }

    /** Staff placed the registration / transfer at $registrar by hand. */
    public function markActive(Domain $domain, ?Registrar $registrar, CarbonInterface $expiresAt): void
    {
        $was = $domain->pending_action;
        $years = max(1, (int) ($domain->pending_years ?: 1));
        $domain->forceFill([
            'status' => 'active',
            'registrar_id' => $registrar?->id,
            'registered_at' => $domain->registered_at ?? now(),
            'expires_at' => $expiresAt,
            'pending_action' => null,
            'pending_years' => null,
            'pending_since' => null,
            'sync_error' => null,
        ])->save();
        if (in_array($was, ['register', 'transfer'], true)) {
            $this->purchaseMail($domain, $was, $years);
        }
        Audit::log('domain.marked_active', $domain, [
            'registrar' => $registrar?->module, 'expires_at' => $expiresAt->toDateString(), 'was' => $was,
        ]);
    }

    /** "Your domain purchase has been successful" to the client, once the paid domain is really active. Not for WHMCS rows. */
    private function purchaseMail(Domain $domain, string $action, int $years): void
    {
        if (! $domain->user?->email || $domain->legacy_whmcs_domain_id) {
            return;
        }
        try {
            Mail::to($domain->user->email)->queue(new DomainPurchased($domain, $action, $years));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Staff renewed at the registrar by hand: extends the expiry by the paid years (or sets the date staff confirmed). */
    public function markRenewed(Domain $domain, ?CarbonInterface $expiresAt = null): void
    {
        $years = max(1, (int) ($domain->pending_years ?: 1));
        $from = $domain->expires_at;
        $new = $expiresAt ?? ($from ?? now())->copy()->addYears($years);
        $domain->forceFill([
            'status' => in_array($domain->status, ['expired', 'pending'], true) ? 'active' : $domain->status,
            'expires_at' => $new,
            'pending_action' => null,
            'pending_years' => null,
            'pending_since' => null,
        ])->save();
        Audit::log('domain.marked_renewed', $domain, [
            'years' => $years, 'from' => $from?->toDateString(), 'expires_at' => $new->toDateString(),
        ]);
    }

    /** Records a change staff must apply by hand at the registrar. The same change asked again replaces its old line. */
    public function raiseManualTask(Domain $domain, string $what): void
    {
        $lines = array_filter(explode("\n", (string) $domain->manual_task), fn ($line) => $line !== '' && ! str_ends_with($line, ' '.$what));
        $lines[] = now('Asia/Kolkata')->format('Y-m-d H:i').' '.$what;
        $domain->forceFill(['manual_task' => implode("\n", array_slice($lines, -20)), 'manual_task_at' => now()])->save();
        Audit::log('domain.manual_task', $domain, ['task' => $what]);
    }

    public function clearManualTask(Domain $domain): void
    {
        $task = $domain->manual_task;
        $domain->forceFill(['manual_task' => null, 'manual_task_at' => null, 'ns_requested' => null, 'ns_requested_at' => null])->save();
        Audit::log('domain.manual_task_done', $domain, ['task' => $task]);
    }

    public function setNameservers(Domain $domain, array $nameservers): array
    {
        if (! $this->registrarFor($domain)) {
            $this->raiseManualTask($domain, 'No registrar account here: set nameservers to '.implode(', ', $nameservers));
        }

        return $this->run($domain, 'nameservers', fn (RegistrarDriver $d) => $d->setNameservers($domain, $nameservers),
            manualTask: 'Set nameservers to '.implode(', ', $nameservers));
    }

    /**
     * What to say after setNameservers() went well: only a registrar API changes them at once, everything else is saved
     * here with a task for staff (QA 2026-12-30). Every page and the MCP tool use this wording.
     *
     * @param  string[]  $nameservers
     * @return array{0: bool, 1: string} [changed at the registrar, message]
     */
    public function nameserverResult(Domain $domain, array $nameservers, bool $forClient = false): array
    {
        $changed = $this->hasApi($domain);
        if ($forClient) {
            return [$changed, ($changed ? 'Nameservers updated at the registry. ' : 'Nameservers saved. They reach the registry within a few hours; ').'DNS can take up to 24 hours to update worldwide.'];
        }
        $list = implode(', ', $nameservers);
        $registrar = $this->registrarFor($domain);

        return [$changed, $changed ? "Nameservers set to {$list}."
            : 'Not changed at the registrar yet: '.($registrar ? $registrar->label().' is done by hand' : 'no active registrar account is linked to this domain').". A task was added to this domain: set the nameservers to {$list}."];
    }

    /**
     * A client's nameserver change that cannot go to the registrar now (domain not mapped, or the API failed): kept as
     * a Pending request for the domain team (owner 2026-12-19), with a manual task so it shows in the admin.
     *
     * @param  string[]  $nameservers
     */
    public function requestNameservers(Domain $domain, array $nameservers): void
    {
        $domain->forceFill(['ns_requested' => array_values($nameservers), 'ns_requested_at' => now()])->save();
        $this->raiseManualTask($domain, 'Client asked: set nameservers to '.implode(', ', $nameservers));
        Audit::log('domain.nameservers_requested', $domain, ['nameservers' => $nameservers]);
    }

    /** The request is done (applied by staff or through the API, or seen live): forget it. */
    public function settleNameserverRequest(Domain $domain): void
    {
        if ($domain->ns_requested === null) {
            return;
        }
        $lines = array_filter(explode("\n", (string) $domain->manual_task), fn ($line) => $line !== '' && ! str_contains($line, 'Client asked: set nameservers to '));
        $domain->forceFill([
            'ns_requested' => null, 'ns_requested_at' => null,
            'manual_task' => $lines ? implode("\n", $lines) : null,
            'manual_task_at' => $lines ? $domain->manual_task_at : null,
        ])->save();
        Audit::log('domain.nameservers_request_done', $domain);
    }

    public function setLock(Domain $domain, bool $locked): array
    {
        return $this->run($domain, $locked ? 'lock' : 'unlock', fn (RegistrarDriver $d) => $d->setLock($domain, $locked),
            manualTask: 'Turn the registrar lock '.($locked ? 'on' : 'off'));
    }

    /**
     * Staff only (admin "Get EPP code from registrar"): clients never get the code from the API (owner rule 2, see
     * EppRequests).
     *
     * @return array{0: bool, 1: ?string, 2: ?string} [ok, message, code]
     */
    public function eppCode(Domain $domain): array
    {
        if (! $this->hasApi($domain)) {
            return [false, 'Our team will get the EPP code from the registrar for you.', null];
        }
        $code = null;
        [$ok, $message] = $this->run($domain, 'epp', function (RegistrarDriver $d) use ($domain, &$code) {
            $code = $d->eppCode($domain);
        }, failureIsClientFacing: true);

        return [$ok, $message, $code];
    }

    public function pushDns(Domain $domain): array
    {
        $registrar = $this->registrarFor($domain);
        if (! $registrar) {
            return [true, null];
        }
        $count = $domain->dnsRecords()->count();
        if ($registrar->isManual()) {
            $this->raiseManualTask($domain, "{$registrar->label()}: update the DNS records to match our zone editor ({$count} records)");

            return [true, null];
        }
        $driver = $this->driver($registrar);
        if (! $driver instanceof ManagesDns) {
            $this->raiseManualTask($domain, "{$registrar->label()} has no DNS API here: copy the DNS records from our zone editor ({$count} records)");

            return [true, null];
        }

        return $this->run($domain, 'dns', fn () => $driver->setDnsRecords($domain, $domain->dnsRecords()->get()));
    }

    /** Pulls expiry, lock and nameservers from the registrar (admin "Sync" and the daily sync). Skipped for manual modules. */
    public function sync(Domain $domain): array
    {
        return $this->run($domain, 'sync', function (RegistrarDriver $d) use ($domain) {
            $info = $d->info($domain);
            $domain->forceFill(array_filter([
                'expires_at' => $info['expires_at'] ?? null,
                'registrar_lock' => $info['locked'] ?? null,
                'nameservers' => $info['nameservers'] ?? null,
            ], fn ($v) => $v !== null))->save();
        });
    }

    private function run(Domain $domain, string $action, callable $call, ?callable $onFailure = null, bool $failureIsClientFacing = false, ?string $manualTask = null): array
    {
        $registrar = $this->registrarFor($domain);
        if (! $registrar) {
            return [true, null]; // no registrar connected: handled by staff
        }
        if ($registrar->isManual()) {
            // No API (BigRock): the change is already saved here; ask staff to apply it at the registrar.
            $manualTask && $this->raiseManualTask($domain, "{$registrar->label()}: {$manualTask}");

            return [true, null];
        }

        try {
            $call($this->driver($registrar), $registrar);
        } catch (RegistrarException $e) {
            $domain->forceFill(['sync_error' => now('Asia/Kolkata')->format('Y-m-d H:i')." {$action}: {$e->getMessage()}"])->save();
            Audit::log('domain.registrar_failed', $domain, ['action' => $action, 'registrar' => $registrar->module, 'error' => $e->getMessage()]);
            report($e);
            $onFailure && $onFailure();

            return [false, $failureIsClientFacing ? $e->getMessage() : 'The registry did not accept the change right now. Our team has been alerted and will retry.'];
        }

        if ($domain->sync_error) {
            $domain->forceFill(['sync_error' => null])->save();
        }
        Audit::log("domain.{$action}", $domain, ['registrar' => $registrar->module]);

        return [true, null];
    }
}
