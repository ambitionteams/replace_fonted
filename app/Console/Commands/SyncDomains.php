<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RecordsHeartbeat;
use App\Models\Domain;
use App\Services\Registrars\DomainOperations;
use Illuminate\Console\Command;

/** Pulls expiry date, lock and nameservers from the registrar for every live domain on a connected registrar. */
class SyncDomains extends Command
{
    use RecordsHeartbeat;

    protected $signature = 'domains:sync {--limit=500 : Domains per run (oldest-synced first)}';

    protected $description = 'Sync domain expiry, lock and nameservers from the registrars';

    public function handle(DomainOperations $ops): int
    {
        return $this->withHeartbeat(function () use ($ops) {
            $ok = $failed = 0;
            $domains = Domain::whereIn('status', ['active', 'pending_transfer'])->whereNotNull('registrar_id')
                ->orderBy('updated_at')->limit((int) $this->option('limit'))->get();
            foreach ($domains as $domain) {
                [$success] = $ops->sync($domain);
                $success ? $ok++ : $failed++;
            }

            return "Synced {$ok} domains".($failed ? ", {$failed} failed (see domain sync errors)" : '').'.';
        });
    }
}
