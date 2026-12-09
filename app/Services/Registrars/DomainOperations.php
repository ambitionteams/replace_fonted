<?php

namespace App\Services\Registrars;

use App\Models\Domain;
use App\Models\Registrar;
use App\Support\Audit;
use Carbon\CarbonInterface;

/**
 * Domain lifecycle against the registrar chosen for each domain: the one it is already on, else an active registrar
 * whose TLD list includes it, else the default registrar. Every method returns [bool ok, ?string message for the client].
 *
 * Policy (config/registrars.php):
 *  - Buying is MANUAL. A paid register / transfer / renew is never sent to a registrar API: the domain is flagged
 *    (pending_action + pending_years) and staff complete it at the registrar, then press "Mark active" / "Mark renewed"
 *    in /admin/domains (markActive() / markRenewed()).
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

        return $active->first(fn (Registrar $r) => in_array($domain->tld, (array) $r->tlds, true))
            ?? $active->firstWhere('is_default', true);
    }

    /** True when changes to this domain reach a registrar API (an active registrar that is not a manual module). */
    public function hasApi(Domain $domain): bool
    {
        $registrar = $this->registrarFor($domain);

        return $registrar !== null && ! $registrar->isManual();
    }

    /** Called once a new domain order is paid: never calls the registrar, only queues the domain for staff. */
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

        return [true, self::PENDING_MESSAGES[$action]];
    }

    /** Called once a renewal is paid: never calls the registrar, only queues the renewal for staff. */
    public function renew(Domain $domain, int $years): array
    {
        if ($domain->pending_action !== 'renew') {
            $domain->forceFill(['pending_action' => 'renew', 'pending_years' => max(1, $years), 'pending_since' => now()])->save();
        }
        Audit::log('domain.awaiting_renewal', $domain, ['years' => $domain->pending_years]);

        return [true, self::PENDING_MESSAGES['renew']];
    }

    /** Staff placed the registration / transfer at $registrar by hand. */
    public function markActive(Domain $domain, ?Registrar $registrar, CarbonInterface $expiresAt): void
    {
        $was = $domain->pending_action;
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
        Audit::log('domain.marked_active', $domain, [
            'registrar' => $registrar?->module, 'expires_at' => $expiresAt->toDateString(), 'was' => $was,
        ]);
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
        $lines[] = now()->format('Y-m-d H:i').' '.$what;
        $domain->forceFill(['manual_task' => implode("\n", array_slice($lines, -20)), 'manual_task_at' => now()])->save();
        Audit::log('domain.manual_task', $domain, ['task' => $what]);
    }

    public function clearManualTask(Domain $domain): void
    {
        $task = $domain->manual_task;
        $domain->forceFill(['manual_task' => null, 'manual_task_at' => null])->save();
        Audit::log('domain.manual_task_done', $domain, ['task' => $task]);
    }

    public function setNameservers(Domain $domain, array $nameservers): array
    {
        return $this->run($domain, 'nameservers', fn (RegistrarDriver $d) => $d->setNameservers($domain, $nameservers),
            manualTask: 'Set nameservers to '.implode(', ', $nameservers));
    }

    public function setLock(Domain $domain, bool $locked): array
    {
        return $this->run($domain, $locked ? 'lock' : 'unlock', fn (RegistrarDriver $d) => $d->setLock($domain, $locked),
            manualTask: 'Turn the registrar lock '.($locked ? 'on' : 'off'));
    }

    /** @return array{0: bool, 1: ?string, 2: ?string} [ok, message, code] */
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
            $domain->forceFill(['sync_error' => now()->format('Y-m-d H:i')." {$action}: {$e->getMessage()}"])->save();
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
