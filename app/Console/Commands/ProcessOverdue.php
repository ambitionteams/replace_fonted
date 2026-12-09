<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RecordsHeartbeat;
use App\Mail\InvoiceRaised;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use App\Services\Provisioning\Provisioner;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Overdue automation, run daily:
 *   - reminder email the day after an invoice falls due;
 *   - suspend services on an unpaid renewal billing.automation.suspend_after_days after the due date;
 *   - terminate them (and cancel the invoice) after terminate_after_days;
 *   - cancel never-paid new orders after cancel_unpaid_new_after_days;
 *   - mark domains past their expiry date as expired.
 */
class ProcessOverdue extends Command
{
    use RecordsHeartbeat;

    protected $signature = 'billing:process-overdue {--dry-run : Report actions without changing anything}';

    protected $description = 'Suspend, terminate and cancel for unpaid invoices; expire lapsed domains';

    public function handle(Provisioner $provisioner): int
    {
        return $this->withHeartbeat(function () use ($provisioner) {
            $dry = (bool) $this->option('dry-run');
            $cfg = config('billing.automation');
            $n = ['reminded' => 0, 'suspended' => 0, 'terminated' => 0, 'cancelled' => 0, 'expired' => 0];

            $overdue = Invoice::billable()->with('items', 'user')->where('status', 'unpaid')->whereDate('due_at', '<', today());
            foreach ($overdue->lazyById(200) as $invoice) {
                $days = (int) $invoice->due_at->copy()->startOfDay()->diffInDays(today());

                if ($days === 1 && ! $dry) {
                    $this->safely(fn () => Mail::to($invoice->user->email)->send(new InvoiceRaised($invoice, reminder: true)));
                    $n['reminded']++;
                }

                $newServices = $invoice->items->where('kind', 'new_service');
                if ($invoice->items->every(fn ($i) => in_array($i->kind, ['new_service', 'new_domain'], true)) && $days >= $cfg['cancel_unpaid_new_after_days']) {
                    $n['cancelled']++;
                    if (! $dry) {
                        $invoice->update(['status' => 'cancelled']);
                        Service::whereIn('id', $newServices->pluck('service_id'))->where('status', 'pending')->update(['status' => 'cancelled']);
                        Domain::whereIn('id', $invoice->items->where('kind', 'new_domain')->pluck('domain_id'))->where('status', 'pending')->update(['status' => 'cancelled']);
                        Audit::log('invoice.cancelled_unpaid', $invoice);
                    }

                    continue;
                }

                foreach ($invoice->items->where('kind', 'renew_service') as $item) {
                    $service = Service::find($item->service_id);
                    if (! $service) {
                        continue;
                    }
                    if ($days >= $cfg['terminate_after_days'] && in_array($service->status, ['active', 'suspended'], true)) {
                        $n['terminated']++;
                        if (! $dry && $provisioner->terminate($service)) {
                            $invoice->update(['status' => 'cancelled']);
                        }
                    } elseif ($days >= $cfg['suspend_after_days'] && $service->status === 'active') {
                        $n['suspended']++;
                        $dry || $provisioner->suspend($service, Provisioner::OVERDUE_REASON);
                    }
                }
            }

            $lapsed = Domain::where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<', now())->withoutPendingRenewal();
            $n['expired'] = $lapsed->count();
            $dry || $lapsed->update(['status' => 'expired']);

            return ($dry ? 'Dry run: ' : '').collect($n)->map(fn ($v, $k) => "{$v} {$k}")->implode(', ').'.';
        });
    }

    private function safely(callable $call): void
    {
        try {
            $call();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
