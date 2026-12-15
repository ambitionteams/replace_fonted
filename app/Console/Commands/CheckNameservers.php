<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RecordsHeartbeat;
use App\Models\Domain;
use App\Services\Domains\NameserverCheck;
use Illuminate\Console\Command;

/** Looks up the live nameservers of client domains, oldest check first, a batch per run (scheduler: every 30 minutes). */
class CheckNameservers extends Command
{
    use RecordsHeartbeat;

    protected $signature = 'domains:check-ns {--limit=300 : Domains per run} {--domain= : Check one domain by name}';

    protected $description = 'Read the live nameservers of client domains from public DNS (ours / other / saved but not live / none)';

    public function handle(NameserverCheck $check): int
    {
        return $this->withHeartbeat(function () use ($check) {
            $query = Domain::query()
                ->whereIn('status', ['active', 'pending_transfer', 'pending'])
                ->when($this->option('domain'), fn ($q, $name) => $q->where('name', strtolower(trim($name))))
                ->orderByRaw('case when ns_checked_at is null then 0 else 1 end')
                ->orderBy('ns_checked_at')
                ->orderBy('id')
                ->limit(max(1, (int) $this->option('limit')));

            $counts = [];
            foreach ($query->get() as $domain) {
                $status = $check->check($domain);
                $counts[$status] = ($counts[$status] ?? 0) + 1;
                if ($this->option('domain')) {
                    $this->line("{$domain->name}: ".NameserverCheck::LABELS[$status][0].' ('.(implode(', ', $domain->ns_live) ?: 'no answer').')');
                }
            }
            return 'Checked '.array_sum($counts).' domains'.($counts ? ': '.collect($counts)->map(fn ($n, $s) => "{$n} ".strtolower(NameserverCheck::LABELS[$s][0]))->implode(', ') : '').'.';
        });
    }
}
