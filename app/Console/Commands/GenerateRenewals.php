<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RecordsHeartbeat;
use App\Models\Domain;
use App\Models\Service;
use App\Services\Billing\BillingService;
use App\Services\Billing\RenewalReminders;
use App\Support\WhmcsSync;
use Illuminate\Console\Command;
use Throwable;

/**
 * Raises renewal invoices (proforma: no tax invoice number until paid) billing.renewal_invoice_days (10) before a
 * service's next due date or an auto-renewing domain's expiry, due ON that date, one invoice per item, never twice (an
 * open renewal invoice is reused), and emails the client: that email is the first reminder (RenewalReminders).
 */
class GenerateRenewals extends Command
{
    use RecordsHeartbeat;

    protected $signature = 'billing:generate-renewals {--dry-run : List what would be invoiced without creating anything}';

    protected $description = 'Raise renewal invoices for services and domains coming due';

    private RenewalReminders $reminders;

    public function handle(BillingService $billing, RenewalReminders $reminders): int
    {
        $this->reminders = $reminders;

        return $this->withHeartbeat(function () use ($billing) {
            // Whole days: anything due on or before that date (whatever the time of day).
            $horizon = today()->addDays((int) config('billing.renewal_invoice_days'))->endOfDay();
            $count = ['services' => 0, 'domains' => 0, 'failed' => 0];

            $services = Service::with('user')->whereIn('status', ['active', 'suspended'])
                ->whereNotNull('next_due_at')->where('next_due_at', '<=', $horizon);
            WhmcsSync::onlyOurs($services, 'legacy_whmcs_service_id'); // WHMCS still bills these while the live sync is on
            foreach ($services->lazyById(200) as $service) {
                if ($service->openInvoice('renew_service')) {
                    continue;
                }
                $this->raise(fn () => $billing->renewService($service), "service #{$service->id}", 'services', $count);
            }

            $domains = Domain::with('user')->where('status', 'active')->where('auto_renew', true)
                ->whereNotNull('expires_at')->where('expires_at', '<=', $horizon)->withoutPendingRenewal();
            WhmcsSync::onlyOurs($domains, 'legacy_whmcs_domain_id');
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
            $this->reminders->sendRaised($invoice->load('items', 'user'));
        } catch (Throwable $e) {
            $count['failed']++;
            report($e);
            $this->warn("Could not invoice {$label}: {$e->getMessage()}");
        }
    }
}
