<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RecordsHeartbeat;
use App\Mail\InvoiceReminder;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Service;
use App\Services\Billing\ExpiryReminders;
use App\Services\Notify\OverdueAlerts;
use App\Services\Provisioning\Provisioner;
use App\Support\Audit;
use App\Support\WhmcsSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Overdue automation, run daily (days counted after the invoice's due date, config billing.automation):
 *   - renewal invoices (raised by the client with Renew) with suspend_unpaid off, the default (owner 2026-12-28): one
 *     staff alert, nothing on the server, no invoice email (ExpiryReminders writes to the client);
 *   - with suspend_unpaid on, from suspend_after_days (0 = on the due date): services on it are suspended (the hosting
 *     account / VM too), the client gets one overdue notice and billing staff one alert (Telegram + email; the admin
 *     bell counts them live). An unpaid domain renewal only raises the client notice and the staff alert: domains are
 *     never suspended (manual domain policy), they expire as before;
 *   - other invoices (upgrades): one overdue notice the day after the due date;
 *   - terminate services (and cancel the invoice) after terminate_after_days;
 *   - cancel never-paid new orders after cancel_unpaid_new_after_days (overdue notice the day after the due date);
 *   - mark domains past their expiry date as expired.
 * Every notice and alert is claimed with an atomic update (invoices.overdue_notified_at / overdue_alerted_at), so running
 * the command twice never repeats them.
 */
class ProcessOverdue extends Command
{
    use RecordsHeartbeat;

    protected $signature = 'billing:process-overdue {--dry-run : Report actions without changing anything}';

    protected $description = 'Suspend, terminate and cancel for unpaid invoices; alert staff; expire lapsed domains';

    public function handle(Provisioner $provisioner, OverdueAlerts $alerts): int
    {
        return $this->withHeartbeat(function () use ($provisioner, $alerts) {
            $dry = (bool) $this->option('dry-run');
            $cfg = config('billing.automation');
            $automatic = (bool) ($cfg['suspend_unpaid'] ?? false);
            $suspendAfter = max(0, (int) $cfg['suspend_after_days']);
            $n = ['reminded' => 0, 'suspended' => 0, 'terminated' => 0, 'cancelled' => 0, 'expired' => 0, 'alerted' => 0];
            $staffAlert = [];

            $overdue = Invoice::billable()->with('items', 'user')->where('status', 'unpaid')->whereDate('due_at', '<=', today());
            WhmcsSync::onlyOurs($overdue, 'legacy_whmcs_invoice_id'); // WHMCS suspends its own clients while the live sync is on
            foreach ($overdue->lazyById(200) as $invoice) {
                $days = (int) $invoice->due_at->copy()->startOfDay()->diffInDays(today());

                // A new order nobody paid (a promo code adds a discount line). An imported invoice without lines is not one.
                if ($invoice->items->contains(fn ($i) => in_array($i->kind, ['new_service', 'new_domain'], true))
                    && $invoice->items->every(fn ($i) => in_array($i->kind, ['new_service', 'new_domain', 'discount'], true))) {
                    if ($days >= 1 && $this->notifyClient($invoice, false, $dry)) {
                        $n['reminded']++;
                    }
                    if ($days >= $cfg['cancel_unpaid_new_after_days'] && ! $invoice->legacy_whmcs_invoice_id) { // WHMCS never cancelled its own: staff do
                        if (! $dry && ! $this->cancelUnpaid($invoice)) {
                            continue; // paid while this command was running
                        }
                        $n['cancelled']++;
                        if (! $dry) {
                            Service::whereIn('id', $invoice->items->where('kind', 'new_service')->pluck('service_id'))->where('status', 'pending')->update(['status' => 'cancelled']);
                            Domain::whereIn('id', $invoice->items->where('kind', 'new_domain')->pluck('domain_id'))->where('status', 'pending')->update(['status' => 'cancelled']);
                            Order::closeIfDead($invoice->order_id);
                            Audit::log('invoice.cancelled_unpaid', $invoice);
                        }
                    }

                    continue;
                }

                if (! $invoice->isRenewal()) {
                    if ($days >= 1 && $this->notifyClient($invoice, false, $dry)) {
                        $n['reminded']++;
                    }

                    continue;
                }
                if ($days < $suspendAfter) {
                    continue; // grace period
                }

                $suspended = $failed = $waiting = [];
                foreach ($invoice->items->where('kind', 'renew_service') as $item) {
                    $service = Service::find($item->service_id);
                    if (! $service) {
                        continue;
                    }
                    if (! $automatic) {
                        $waiting[] = $this->label($service);
                    } elseif ($days >= $cfg['terminate_after_days'] && in_array($service->status, ['active', 'suspended'], true)) {
                        $n['terminated']++;
                        if (! $dry && $provisioner->terminate($service)) {
                            $this->cancelUnpaid($invoice);
                        }
                    } elseif ($service->status === 'active') {
                        $n['suspended']++;
                        if ($dry) {
                            continue;
                        }
                        if ($provisioner->suspend($service, Provisioner::OVERDUE_REASON)) {
                            $suspended[] = $this->label($service);
                        } else {
                            $failed[] = $this->label($service);
                        }
                    } elseif ($service->status === 'suspended') {
                        $suspended[] = $this->label($service);
                    }
                }
                if ($dry || $invoice->fresh()->status !== 'unpaid') {
                    continue;
                }

                if ($automatic && $this->notifyClient($invoice, $suspended !== [])) {
                    $n['reminded']++;
                }
                if (Invoice::whereKey($invoice->id)->whereNull('overdue_alerted_at')->update(['overdue_alerted_at' => now()])) {
                    $domains = Domain::whereIn('id', $invoice->items->where('kind', 'renew_domain')->pluck('domain_id'))->pluck('name')->all();
                    $staffAlert[] = ['invoice' => $invoice, 'suspended' => $suspended, 'failed' => $failed, 'waiting' => $waiting, 'domains' => $domains];
                    Audit::log('invoice.overdue_alerted', $invoice, ['days' => $days, 'suspended' => count($suspended), 'failed' => count($failed), 'domains' => count($domains)]);
                }
            }

            $n['alerted'] = count($staffAlert);
            $alerts->send($staffAlert);

            $lapsed = WhmcsSync::onlyOurs(Domain::where('status', 'active')->whereNotNull('expires_at')->whereDate('expires_at', '<', ExpiryReminders::today())->withoutPendingRenewal(), 'legacy_whmcs_domain_id');
            $n['expired'] = $lapsed->count();
            $dry || $lapsed->update(['status' => 'expired']);

            return ($dry ? 'Dry run: ' : '').collect($n)->map(fn ($v, $k) => "{$v} {$k}")->implode(', ').'.';
        });
    }

    /** Cancels the invoice unless it was paid a moment ago (the list was read before). */
    private function cancelUnpaid(Invoice $invoice): bool
    {
        return DB::transaction(function () use ($invoice) {
            $fresh = Invoice::lockForUpdate()->find($invoice->id);
            if ($fresh?->status !== 'unpaid') {
                return false;
            }
            $fresh->update(['status' => 'cancelled']);

            return true;
        });
    }

    /** The client's overdue notice, once per invoice. */
    private function notifyClient(Invoice $invoice, bool $suspended, bool $dry = false): bool
    {
        if ($dry) {
            return $invoice->overdue_notified_at === null;
        }
        if (! Invoice::whereKey($invoice->id)->whereNull('overdue_notified_at')->update(['overdue_notified_at' => now()])) {
            return false;
        }
        try {
            Mail::to($invoice->user->email)->queue(new InvoiceReminder($invoice, 'overdue', 0, $suspended));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function label(Service $service): string
    {
        return $service->name().($service->domain ? ' ('.$service->domain.')' : '');
    }
}
