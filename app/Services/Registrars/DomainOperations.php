<?php

namespace App\Services\Registrars;

use App\Models\Domain;
use App\Models\Registrar;
use App\Services\Registrars\Drivers\ConnectResellerDriver;
use App\Services\Registrars\Drivers\CosmotownDriver;
use App\Services\Registrars\Drivers\NamecheapDriver;
use App\Support\Audit;

/**
 * Domain lifecycle against the registrar chosen for each domain: the one it is already on, else an active registrar
 * whose TLD list includes it, else the default registrar. With no active registrar every action is recorded locally
 * (staff complete it by hand) and reported as such. Every method returns [bool ok, ?string message for the client].
 */
class DomainOperations
{
    public function driver(Registrar $registrar): RegistrarDriver
    {
        return match ($registrar->module) {
            'connectreseller' => new ConnectResellerDriver($registrar),
            'cosmotown' => new CosmotownDriver($registrar),
            'namecheap' => new NamecheapDriver($registrar),
            default => throw new RegistrarException("Unknown registrar module {$registrar->module}."),
        };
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

    /** Called once the order is paid: registers, or starts the transfer with the stored EPP code. */
    public function activate(Domain $domain, string $action, int $years): array
    {
        return $this->run($domain, $action, function (RegistrarDriver $driver, Registrar $registrar) use ($domain, $action, $years) {
            if ($action === 'transfer') {
                $driver->transfer($domain, (string) $domain->epp_code, $years, $domain->user);
            } else {
                $driver->register($domain, $years, $domain->nameservers ?: config('billing.nameservers'), $domain->user);
            }
            $domain->forceFill(['registrar_id' => $registrar->id])->save();
        }, onFailure: fn () => $domain->forceFill(['status' => 'pending'])->save());
    }

    public function renew(Domain $domain, int $years): array
    {
        return $this->run($domain, 'renew', fn (RegistrarDriver $d) => $d->renew($domain, $years));
    }

    public function setNameservers(Domain $domain, array $nameservers): array
    {
        return $this->run($domain, 'nameservers', fn (RegistrarDriver $d) => $d->setNameservers($domain, $nameservers));
    }

    public function setLock(Domain $domain, bool $locked): array
    {
        return $this->run($domain, $locked ? 'lock' : 'unlock', fn (RegistrarDriver $d) => $d->setLock($domain, $locked));
    }

    /** @return array{0: bool, 1: ?string, 2: ?string} [ok, message, code] */
    public function eppCode(Domain $domain): array
    {
        $code = null;
        [$ok, $message] = $this->run($domain, 'epp', function (RegistrarDriver $d) use ($domain, &$code) {
            $code = $d->eppCode($domain);
        }, failureIsClientFacing: true);

        return [$ok, $message, $code];
    }

    public function pushDns(Domain $domain): array
    {
        $registrar = $this->registrarFor($domain);
        if (! $registrar || ! ($driver = $this->driver($registrar)) instanceof ManagesDns) {
            return [true, null];
        }

        return $this->run($domain, 'dns', fn () => $driver->setDnsRecords($domain, $domain->dnsRecords()->get()));
    }

    /** Pulls expiry, lock and nameservers from the registrar (admin "Sync" and the daily sync). */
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

    private function run(Domain $domain, string $action, callable $call, ?callable $onFailure = null, bool $failureIsClientFacing = false): array
    {
        $registrar = $this->registrarFor($domain);
        if (! $registrar) {
            return [true, null]; // no registrar connected: handled by staff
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
