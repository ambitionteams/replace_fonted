<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RecordsHeartbeat;
use App\Mail\InvoiceRaised;
use App\Models\Domain;
use App\Models\Service;
use App\Services\Billing\BillingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Raises renewal invoices billing.renewal_notice_days before a service's next due date or an auto-renewing domain's
 * expiry, one invoice per item, never twice (an open renewal invoice is reused), and emails the client.
 */
class GenerateRenewals extends Command
{
    use RecordsHeartbeat;

    protected $signature = 'billing:generate-renewals {--dry-run : List what would be invoiced without creating anything}';

    protected $description = 'Raise renewal invoices for services and domains coming due';

    public function handle(BillingService $billing): int
    {
        return $this->withHeartbeat(function () use ($billing) {
            $horizon = now()->addDays((int) config('billing.renewal_notice_days'));
            $count = ['services' => 0, 'domains' => 0, 'failed' => 0];

            $services = Service::with('user')->whereIn('status', ['active', 'suspended'])
                ->whereNotNull('next_due_at')->where('next_due_at', '<=', $horizon);
            foreach ($services->lazyById(200) as $service) {
                if ($service->openInvoice('renew_service')) {
                    continue;
                }
                $this->raise(fn () => $billing->renewService($service), "service #{$service->id}", 'services', $count);
            }

            $domains = Domain::with('user')->where('status', 'active')->where('auto_renew', true)
                ->whereNotNull('expires_at')->where('expires_at', '<=', $horizon)->withoutPendingRenewal();
            foreach ($domains->lazyById(200) as $domain) {
                if ($domain->openInvoice()) {
                    continue;
                }
                $this->raise(fn () => $billing->renewDomain($domain, 1), $domain->name, 'domains', $count);
            }

            return ($this->option('dry-run') ? 'Dry run: would invoice ' : 'Invoiced ')
                ."{$count['services']} services and {$count['domains']} domains".($count['failed'] ? ", {$count['failed']} failed" : '').'.';
        });
    }

    private function raise(callable $create, string $label, string $bucket, array &$count): void
    {
        if ($this->option('dry-run')) {
            $this->line("Would invoice {$label}");
            $count[$bucket]++;

            return;
        }
        try {
            $invoice = $create();
            $count[$bucket]++;
            Mail::to($invoice->user->email)->send(new InvoiceRaised($invoice->load('items', 'user')));
        } catch (Throwable $e) {
            $count['failed']++;
            report($e);
            $this->warn("Could not invoice {$label}: {$e->getMessage()}");
        }
    }
}
